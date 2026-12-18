<?php

namespace App;

use PDO;

/**
 * Thin PDO wrapper: every query in the app is a prepared statement.
 */
class Database
{
    private $pdo;

    public function __construct($config)
    {
        $dsn = "mysql:host={$config['host']};port={$config['port']};dbname={$config['name']};charset=" . ($config['charset'] ?? 'utf8mb4');

        $this->pdo = new PDO($dsn, $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET time_zone = '+00:00'",
        ]);
    }

    public function pdo()
    {
        return $this->pdo;
    }

    public function run($sql, $params = [])
    {
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    public function one($sql, $params = [])
    {
        return $this->run($sql, $params)->fetch() ?: null;
    }

    public function column($sql, $params = [])
    {
        return $this->run($sql, $params)->fetchColumn();
    }
}
