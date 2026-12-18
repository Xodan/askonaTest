<?php

use App\Autoloader;

if (PHP_SAPI !== 'cli') {
    exit("CLI only\n");
}

require __DIR__ . '/src/Autoloader.php';
(new Autoloader(__DIR__ . '/src'))->register();

$config = require __DIR__ . '/config.php';
$dbName = $config['name'];

$pdo = new PDO(
    "mysql:host={$config['host']};port={$config['port']};charset={$config['charset']}",
    $config['user'],
    $config['password'],
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

try {
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$dbName` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
} catch (PDOException $e) {
    // A restricted DB user may lack CREATE DATABASE; the database is expected to exist then.
    echo "Database creation skipped: {$e->getMessage()}\n";
}
$pdo->exec("USE `$dbName`");

$pdo->exec(
    'CREATE TABLE IF NOT EXISTS migrations (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        filename VARCHAR(255) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        UNIQUE KEY uniq_migrations_filename (filename)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$applied = array_flip($pdo->query('SELECT filename FROM migrations')->fetchAll(PDO::FETCH_COLUMN));

$files = glob(__DIR__ . '/migrations/*.sql') ?: [];
sort($files);

$count = 0;
foreach ($files as $file) {
    $name = basename($file);

    if (isset($applied[$name])) {
        echo "[skip] $name\n";
        continue;
    }

    $sql = implode("\n", array_filter(
        preg_split('/\R/', file_get_contents($file)),
        function ($line) {
            return !str_starts_with(ltrim($line), '--');
        }
    ));

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
        $pdo->exec($statement);
    }

    $pdo->prepare('INSERT INTO migrations (filename) VALUES (?)')->execute([$name]);
    $count++;
    echo "[apply] $name\n";
}

echo $count ? "Applied $count migration(s).\n" : "Database `$dbName` is up to date.\n";
