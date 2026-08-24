<?php

declare(strict_types=1);

/**
 * Application configuration.
 *
 * Secrets come from the .env file or from real environment variables.
 * This file must not be requested from the browser (blocked in .htaccess).
 */

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Access denied.');
}

loadDotEnv(__DIR__ . DIRECTORY_SEPARATOR . '.env');

$maxFileSize = (int) env('MAX_FILE_SIZE', (string) (20 * 1024 * 1024));
if ($maxFileSize < 1024) {
    $maxFileSize = 20 * 1024 * 1024;
}

return [
    'api_key' => env('CONV2PDF_API_KEY'),
    'api_base_url' => rtrim(env('CONV2PDF_API_BASE_URL', 'https://api.conv2pdf.com/v1'), '/'),
    'max_file_size' => $maxFileSize,
    'api_timeout' => 180,
    'file_ttl' => 3600,
    'uploads_dir' => __DIR__ . DIRECTORY_SEPARATOR . 'uploads',
    'converted_dir' => __DIR__ . DIRECTORY_SEPARATOR . 'converted',
    'db_host' => env('DB_HOST', 'localhost'),
    'db_port' => env('DB_PORT', '3306'),
    'db_name' => env('DB_NAME'),
    'db_user' => env('DB_USER'),
    'db_pass' => env('DB_PASS'),
    'allowed_mime_types' => [
        'application/pdf',
        'application/x-pdf',
        'application/acrobat',
        'application/vnd.pdf',
        'application/octet-stream',
    ],
];

/**
 * Read KEY=VALUE pairs from a .env file without overriding existing env vars.
 */
function loadDotEnv(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $index => $line) {
        $line = trim($line);
        if ($index === 0) {
            $line = ltrim($line, "\xEF\xBB\xBF");
        }
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        if (!str_contains($line, '=')) {
            continue;
        }

        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim($value);
        $value = trim($value, "\"'");

        if ($key === '' || env($key) !== '') {
            continue;
        }

        $_ENV[$key] = $value;
        putenv($key . '=' . $value);
    }
}

function env(string $key, string $default = ''): string
{
    if (array_key_exists($key, $_ENV) && (string) $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }

    $value = getenv($key);
    if ($value !== false && $value !== '') {
        return $value;
    }

    return $default;
}
