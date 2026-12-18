<?php

use App\AuthController;
use App\Database;
use App\HttpException;
use App\ProfileController;
use App\Request;
use App\Response;
use App\Router;
use App\Security;

$config = require dirname(__DIR__) . '/config.php';
$db = new Database($config);

$router = new Router();

// Hardened cookie session.
$router->use(function (Request $request, $next) {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.gc_maxlifetime', '43200');
        session_name('ASKONA_SID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $request->isHttps(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    return $next($request);
});

// Origin, Content-Type and CSRF checks for state-changing requests.
$router->use(function (Request $request, $next) {
    if ($request->isSafe()) {
        return $next($request);
    }

    $origin = $request->header('Origin') ?: $request->header('Referer');
    if ($origin) {
        $parts = parse_url($origin);
        $port = $parts['port'] ?? null;
        $originHost = strtolower(($parts['host'] ?? '') . ($port && !in_array($port, [80, 443]) ? ':' . $port : ''));
        $requestHost = preg_replace('/:(80|443)$/', '', $request->host());

        if ($originHost === '' || $originHost !== $requestHost) {
            throw new HttpException(403, 'invalid_origin', 'Запрос отклонён: недопустимый источник запроса');
        }
    }

    if (stripos((string) $request->header('Content-Type'), 'application/json') !== 0) {
        throw new HttpException(415, 'unsupported_media_type', 'Требуется заголовок Content-Type: application/json');
    }

    if (!Security::checkCsrf($request->header('X-CSRF-Token'))) {
        throw new HttpException(403, 'csrf_token_mismatch', 'Недействительный или отсутствующий CSRF-токен');
    }

    return $next($request);
});

// Requires an authenticated session; puts the user row into $request->user.
$authorize = function (Request $request, $next) use ($db) {
    if (empty($_SESSION['user_id'])) {
        throw new HttpException(401, 'unauthorized', 'Требуется аутентификация');
    }

    $now = time();
    if ($now - ($_SESSION['last_seen'] ?? 0) > 1800 || $now - ($_SESSION['auth_time'] ?? 0) > 43200) {
        Security::logout();
        throw new HttpException(401, 'session_expired', 'Сессия истекла. Войдите снова.');
    }

    $user = $db->one(
        'SELECT id, name, email, phone, bio, created_at, updated_at FROM users WHERE id = ?',
        [$_SESSION['user_id']]
    );

    if (!$user) {
        Security::logout();
        throw new HttpException(401, 'unauthorized', 'Требуется аутентификация');
    }

    $_SESSION['last_seen'] = $now;
    $request->user = $user;

    return $next($request);
};

// Fixed-window rate limit middleware: per IP by default, per user for sensitive actions.
$limit = function ($name, $max, $window, $perUser = false) use ($db) {
    return function (Request $request, $next) use ($db, $name, $max, $window, $perUser) {
        $key = $name . ':' . ($perUser ? $request->user['id'] : $request->ip());

        if ($wait = Security::rateLimit($db, $key, $max, $window)) {
            throw new HttpException(429, 'too_many_requests', 'Слишком много запросов. Попробуйте позже.', [
                'retry_after' => $wait,
            ], [
                'Retry-After' => $wait,
            ]);
        }

        return $next($request);
    };
};

$auth = new AuthController($db);
$profile = new ProfileController($db);

$router->get('/', function () {
    return Response::html(file_get_contents(dirname(__DIR__) . '/templates/app.html'));
});

$router->get('/api/health', function () {
    return Response::json(['data' => ['status' => 'ok']]);
});

$router->get('/api/csrf', function () {
    return Response::json(['data' => ['csrf_token' => Security::csrfToken()]]);
});

$router->post('/api/register', [$auth, 'register'], [$limit('register', 5, 3600)]);
$router->post('/api/login', [$auth, 'login'], [$limit('login', 30, 900)]);
$router->post('/api/logout', [$auth, 'logout'], [$authorize]);

$router->get('/api/me', [$profile, 'show'], [$authorize]);
$router->patch('/api/me', [$profile, 'update'], [$authorize, $limit('sensitive', 10, 900, true)]);
$router->patch('/api/me/password', [$auth, 'changePassword'], [$authorize, $limit('sensitive', 10, 900, true)]);

return $router;
