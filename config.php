<?php

$env = function ($name, $default) {
    $value = getenv($name);

    return $value === false ? $default : $value;
};

return [
    'host' => $env('DB_HOST', 'db'),
    'port' => (int) $env('DB_PORT', 3306),
    'name' => $env('DB_NAME', 'askona_test'),
    'user' => $env('DB_USER', 'askona'),
    'password' => $env('DB_PASSWORD', 'askona_secret'),
    'charset' => 'utf8mb4',
];
