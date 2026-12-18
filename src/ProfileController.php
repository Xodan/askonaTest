<?php

namespace App;

use PDOException;

class ProfileController
{
    private $db;

    public function __construct(Database $db)
    {
        $this->db = $db;
    }

    public function show(Request $request)
    {
        return Response::json([
            'data' => ['user' => $request->user],
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user;
        $data = $request->json();

        $fields = [];
        if (array_key_exists('name', $data)) {
            $fields['name'] = trim((string) $data['name']);
        }
        if (array_key_exists('email', $data)) {
            $fields['email'] = mb_strtolower(trim((string) $data['email']));
        }
        if (array_key_exists('phone', $data)) {
            $fields['phone'] = trim((string) $data['phone']) ?: null;
        }
        if (array_key_exists('bio', $data)) {
            $fields['bio'] = trim((string) $data['bio']) ?: null;
        }

        if ($fields === []) {
            throw new HttpException(422, 'validation_failed', 'Нет полей для обновления', [
                'form' => 'Доступные поля: name, email, phone, bio',
            ]);
        }

        $errors = [];
        if (array_key_exists('name', $fields) && ($fields['name'] === '' || mb_strlen($fields['name']) > 100)) {
            $errors['name'] = 'Укажите имя (не более 100 символов)';
        }
        if (array_key_exists('email', $fields) && !filter_var($fields['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Некорректный email';
        }
        if (isset($fields['phone']) && mb_strlen($fields['phone']) > 32) {
            $errors['phone'] = 'Слишком длинный номер телефона';
        }
        if (isset($fields['bio']) && mb_strlen($fields['bio']) > 1000) {
            $errors['bio'] = 'Максимум 1000 символов';
        }
        if ($errors !== []) {
            throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', $errors);
        }

        // Column names come from the fixed whitelist above; values are bound.
        $set = implode(', ', array_map(function ($column) {
            return "$column = ?";
        }, array_keys($fields)));

        try {
            $this->db->run(
                "UPDATE users SET $set, updated_at = UTC_TIMESTAMP() WHERE id = ?",
                array_merge(array_values($fields), [$user['id']])
            );
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new HttpException(422, 'validation_failed', 'Проверьте правильность заполнения полей', [
                    'email' => 'Этот email уже используется другим пользователем',
                ]);
            }
            throw $e;
        }

        $fresh = $this->db->one(
            'SELECT id, name, email, phone, bio, created_at, updated_at FROM users WHERE id = ?',
            [$user['id']]
        );

        return Response::json([
            'data' => ['user' => $fresh],
        ]);
    }
}
