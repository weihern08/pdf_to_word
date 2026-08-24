<?php

declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';

startApp();

header('Content-Type: application/json; charset=utf-8');

$config = appConfig();
$checks = [
    'env_file' => is_file(__DIR__ . DIRECTORY_SEPARATOR . '.env'),
    'api_key_set' => ((string) $config['api_key']) !== '' && str_starts_with((string) $config['api_key'], 'cpdf_live_'),
    'api_base_url' => (string) $config['api_base_url'],
    'using_proxy' => !str_contains((string) $config['api_base_url'], 'api.conv2pdf.com'),
    'curl_enabled' => function_exists('curl_init'),
    'pdo_mysql_enabled' => extension_loaded('pdo_mysql'),
    'uploads_writable' => is_writable((string) $config['uploads_dir']),
    'converted_writable' => is_writable((string) $config['converted_dir']),
    'database' => 'unknown',
    'conv2pdf_api' => 'unknown',
];

try {
    db();
    $checks['database'] = 'ok';
} catch (Throwable $exception) {
    $checks['database'] = 'failed';
}

$apiKey = (string) $config['api_key'];
if ($apiKey !== '' && function_exists('curl_init')) {
    $ch = curl_init((string) $config['api_base_url'] . '/tools');
    if ($ch !== false) {
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => [
                'Authorization: Bearer ' . $apiKey,
                'Accept: application/json',
            ],
        ]);
        applyCurlDefaults($ch, 20);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $error = curl_error($ch);
        unset($ch);

        if ($body !== false && $status >= 200 && $status < 300) {
            $checks['conv2pdf_api'] = 'ok';
        } elseif ($error !== '') {
            $checks['conv2pdf_api'] = 'failed: ' . $error;
        } else {
            $checks['conv2pdf_api'] = 'failed: HTTP ' . $status;
        }
    }
}

$healthy = $checks['env_file']
    && $checks['api_key_set']
    && $checks['curl_enabled']
    && $checks['uploads_writable']
    && $checks['converted_writable']
    && $checks['database'] === 'ok'
    && $checks['conv2pdf_api'] === 'ok';

echo json_encode([
    'healthy' => $healthy,
    'checks' => $checks,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
