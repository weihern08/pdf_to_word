<?php

declare(strict_types=1);

/**
 * MySQL connection for conversion records and download tokens.
 */

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Access denied.');
}

function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    if (!extension_loaded('pdo_mysql')) {
        throw new RuntimeException('The PDO MySQL extension is not enabled.');
    }

    $config = appConfig();
    $host = (string) $config['db_host'];
    $port = (string) $config['db_port'];
    $name = (string) $config['db_name'];
    $user = (string) $config['db_user'];
    $pass = (string) $config['db_pass'];

    if ($name === '' || $user === '') {
        throw new RuntimeException('Database settings are missing.');
    }

    $dsn = 'mysql:host=' . $host . ';port=' . $port . ';dbname=' . $name . ';charset=utf8mb4';

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);

    ensureConversionTable($pdo);

    return $pdo;
}

function requireDatabase(bool $asJson = true): void
{
    try {
        db();
    } catch (Throwable $exception) {
        if ($asJson) {
            jsonError('The database is not available. Please try again later.', 500);
        }

        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'The database is not available. Please try again later.';
        exit;
    }
}

function ensureConversionTable(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS conversions (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            token CHAR(32) NULL UNIQUE,
            original_filename VARCHAR(255) NOT NULL,
            download_filename VARCHAR(255) NULL,
            stored_filename VARCHAR(64) NULL,
            size_bytes INT UNSIGNED NOT NULL DEFAULT 0,
            status ENUM(\'success\', \'downloaded\', \'expired\', \'failed\') NOT NULL DEFAULT \'success\',
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            downloaded_at TIMESTAMP NULL DEFAULT NULL,
            expires_at TIMESTAMP NULL DEFAULT NULL,
            INDEX idx_status_expires (status, expires_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}
