<?php

namespace App;

use PDOException;

class AuthController
{
    const MAX_FAILURES = 5;
    const LOCK_WINDOW = 900;

    // Argon2id hash of a random string: verifying against it keeps login timing uniform.
    const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$dnRiREowcWk2R3V2c2VWbw$D7ah8IkKVQa+F7PWdpbCBxaDUz5QNWzO44vni6vlbFE';

    private $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function register(Request $request)
    {
        $data = $request->json();

        // Honeypot: humans never see or fill this hidden field, bots usually do.
        if (!empty($data['website'])) {
            throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', [
                'website' => 'Регистрация отклонена как спам',
            ]);
        }

        $name = trim((string) ($data['name'] ?? ''));
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        $errors = [];
        if ($name === '' || mb_strlen($name) > 100) {
            $errors['name'] = 'Укажите имя (не более 100 символов)';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Некорректный email';
        }
        if ($error = Security::passwordError($password)) {
            $errors['password'] = $error;
        }
        if ($password !== (string) ($data['password_confirmation'] ?? '')) {
            $errors['password_confirmation'] = 'Пароли не совпадают';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', $errors);
        }

        try {
            $this->db->run(
                'INSERT INTO users (name, email, password_hash) VALUES (?, ?, ?)',
                [$name, $email, password_hash($password, PASSWORD_ARGON2ID)]
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', [
                    'email' => 'Пользователь с таким email уже зарегистрирован',
                ]);
            }
            throw $e;
        }

        $user = $this->db->one(
            'SELECT id, name, email, phone, bio, created_at, updated_at FROM users WHERE id = ?',
            [$this->db->pdo()->lastInsertId()]
        );

        Security::login($user['id']);

        return Response::json([
            'data' => [
                'user' => $user,
                'csrf_token' => Security::rotateCsrf(),
            ],
        ], 201);
    }

    public function login(Request $request)
    {
        $data = $request->json();
        $email = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $password = (string) ($data['password'] ?? '');

        $errors = [];
        if ($email === '') {
            $errors['email'] = 'Укажите email';
        }
        if ($password === '') {
            $errors['password'] = 'Укажите пароль';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', $errors);
        }

        $ip = $request->ip();

        $stats = $this->db->one(
            'SELECT COUNT(*) AS failures, UNIX_TIMESTAMP(MAX(attempted_at)) AS last_ts
             FROM login_attempts
             WHERE email = ? AND ip = ? AND attempted_at >= FROM_UNIXTIME(?)',
            [$email, $ip, time() - self::LOCK_WINDOW]
        );

        if ($stats['failures'] >= self::MAX_FAILURES) {
            $retry = max(1, self::LOCK_WINDOW - (time() - (int) $stats['last_ts']));
            throw new HttpException(429, 'too_many_requests', 'Слишком много неудачных попыток входа. Попробуйте позже.', [
                'retry_after' => $retry,
            ], [
                'Retry-After' => $retry,
            ]);
        }

        $user = $this->db->one(
            'SELECT id, name, email, phone, bio, password_hash, created_at, updated_at FROM users WHERE email = ?',
            [$email]
        );

        if (!$user || !password_verify($password, $user['password_hash'])) {
            if (!$user) {
                password_verify($password, self::DUMMY_HASH);
            }
            $this->db->run('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [$email, $ip]);

            throw new HttpException(401, 'invalid_credentials', 'Неверный email или пароль');
        }

        $this->db->run('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$email, $ip]);
        unset($user['password_hash']);

        Security::login($user['id']);

        return Response::json([
            'data' => [
                'user' => $user,
                'csrf_token' => Security::rotateCsrf(),
            ],
        ]);
    }

    public function logout(Request $request)
    {
        Security::logout();

        return Response::json([
            'data' => ['message' => 'Вы вышли из системы'],
        ]);
    }

    public function changePassword(Request $request)
    {
        $user = $request->user;
        $data = $request->json();

        $current = (string) ($data['current_password'] ?? '');
        $new = (string) ($data['new_password'] ?? '');
        $hash = $this->db->column('SELECT password_hash FROM users WHERE id = ?', [$user['id']]);

        $errors = [];
        if (!password_verify($current, $hash)) {
            $errors['current_password'] = 'Неверный текущий пароль';
        }
        if ($error = Security::passwordError($new)) {
            $errors['new_password'] = $error;
        }
        if ($new !== (string) ($data['new_password_confirmation'] ?? '')) {
            $errors['new_password_confirmation'] = 'Пароли не совпадают';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', $errors);
        }

        $this->db->run(
            'UPDATE users SET password_hash = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?',
            [password_hash($new, PASSWORD_ARGON2ID), $user['id']]
        );

        session_regenerate_id(true);

        return Response::json([
            'data' => [
                'message' => 'Пароль успешно изменён',
                'csrf_token' => Security::rotateCsrf(),
            ],
        ]);
    }
}
