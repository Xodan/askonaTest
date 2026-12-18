#!/bin/sh
set -e

echo "Waiting for database..."
until php -r '
$host = getenv("DB_HOST") ?: "db";
$port = getenv("DB_PORT") ?: "3306";
try {
    new PDO("mysql:host={$host};port={$port}", getenv("DB_USER") ?: "askona", getenv("DB_PASSWORD") ?: "askona_secret");
    exit(0);
} catch (Throwable $e) {
    exit(1);
}
'; do
    sleep 2
done

echo "Running migrations..."
php /var/www/html/migrate.php

exec apache2-foreground
