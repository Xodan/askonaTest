<?php

namespace App;

/**
 * Security helpers: CSRF token, session lifecycle, password policy, rate limiting.
 */
class Security
{
    public static function csrfToken()
    {
        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public static function rotateCsrf()
    {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

        return $_SESSION['csrf_token'];
    }

    public static function checkCsrf($token)
    {
        return is_string($token)
            && !empty($_SESSION['csrf_token'])
            && hash_equals($_SESSION['csrf_token'], $token);
    }

    public static function passwordError($password)
    {
        $missing = [];
        if (mb_strlen($password) < 8) {
            $missing[] = 'минимум 8 символов';
        }
        if (!preg_match('/\p{Lu}/u', $password)) {
            $missing[] = 'заглавную букву';
        }
        if (!preg_match('/\p{Ll}/u', $password)) {
            $missing[] = 'строчную букву';
        }
        if (!preg_match('/\d/', $password)) {
            $missing[] = 'цифру';
        }
        if (!preg_match('/[^\p{L}\d]/u', $password)) {
            $missing[] = 'спецсимвол';
        }

        return $missing ? 'Пароль должен содержать: ' . implode(', ', $missing) : null;
    }

    public static function login($userId)
    {
        session_regenerate_id(true);
        $_SESSION = [];
        $_SESSION['user_id'] = (int) $userId;
        $_SESSION['auth_time'] = time();
        $_SESSION['last_seen'] = time();
    }

    public static function logout()
    {
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }

    /**
     * Fixed-window rate limit. Returns null when the request is allowed,
     * or the number of seconds to wait when the bucket is exhausted.
     */
    public static function rateLimit(Database $db, $key, $limit, $window)
    {
        $reset = time() + $window;

        $db->run(
            'INSERT INTO rate_limits (bucket_key, hits, reset_at) VALUES (?, 1, FROM_UNIXTIME(?))
             ON DUPLICATE KEY UPDATE
                hits = IF(reset_at <= NOW(), 1, hits + 1),
                reset_at = IF(reset_at <= NOW(), FROM_UNIXTIME(?), reset_at)',
            [$key, $reset, $reset]
        );

        $row = $db->one(
            'SELECT hits, UNIX_TIMESTAMP(reset_at) AS reset_ts FROM rate_limits WHERE bucket_key = ?',
            [$key]
        );

        if ($row['hits'] <= $limit) {
            return null;
        }

        return max(1, (int) $row['reset_ts'] - time());
    }
}
