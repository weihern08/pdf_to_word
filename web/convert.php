<?php
declare(strict_types=1);

const MAX_PDF_BYTES = 20 * 1024 * 1024;
const API_BASE = 'https://api.conv2pdf.com';
const CONVERT_PATH = '/v1/convert/pdf-to-word';

header('X-Content-Type-Options: nosniff');

function json_error(int $status, string $message): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

function load_api_key(): ?string
{
    $envPath = __DIR__ . DIRECTORY_SEPARATOR . '.env';
    if (!is_readable($envPath)) {
        return null;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES);
    if ($lines === false) {
        return null;
    }

    foreach ($lines as $rawLine) {
        $line = trim($rawLine);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $separator = strpos($line, '=');
        if ($separator === false || $separator === 0) {
            continue;
        }
        $key = trim(substr($line, 0, $separator));
        if (strcasecmp($key, 'CONV2PDF_API_KEY') !== 0) {
            continue;
        }
        $value = trim(substr($line, $separator + 1));
        $len = strlen($value);
        if ($len >= 2 && (
            ($value[0] === '"' && $value[$len - 1] === '"') ||
            ($value[0] === "'" && $value[$len - 1] === "'")
        )) {
            $value = substr($value, 1, -1);
        }
        return $value === '' ? null : $value;
    }

    return null;
}

function extract_api_message(string $body): ?string
{
    $decoded = json_decode($body, true);
    if (!is_array($decoded)) {
        return null;
    }
    if (isset($decoded['message']) && is_string($decoded['message'])) {
        return $decoded['message'];
    }
    if (isset($decoded['error'])) {
        if (is_string($decoded['error'])) {
            return $decoded['error'];
        }
        if (is_array($decoded['error']) && isset($decoded['error']['message']) && is_string($decoded['error']['message'])) {
            return $decoded['error']['message'];
        }
    }
    return null;
}

function map_convert_error(int $httpCode, string $body): string
{
    $apiMessage = extract_api_message($body);
    $combined = strtolower(($apiMessage ?? '') . ' ' . $body);

    if ($httpCode === 401) {
        return 'Invalid API key. Check CONV2PDF_API_KEY in the .env file on the server.';
    }
    if ($httpCode === 429) {
        return 'API quota exceeded. Wait for your quota to reset or use a different API key.';
    }
    if ($httpCode === 404) {
        return 'Conversion job not found. Start a new conversion.';
    }
    if ($httpCode === 400 && (str_contains($combined, 'password') || str_contains($combined, 'encrypted') || str_contains($combined, 'protected'))) {
        return 'This PDF is password-protected. Remove the password and try again.';
    }
    if ($httpCode === 400 && (str_contains($combined, 'ocr') || str_contains($combined, 'scanned') || str_contains($combined, 'image-only') || str_contains($combined, 'image only'))) {
        return 'This PDF appears to be scanned and requires OCR, which this tool does not support.';
    }
    if ($httpCode === 400) {
        return $apiMessage ?: 'The PDF could not be converted. Check that it is a valid, unprotected PDF.';
    }

    return $apiMessage ?: 'Conversion failed due to an API error. Please try again.';
}

function map_download_error(int $httpCode, string $body): string
{
    $apiMessage = extract_api_message($body);
    if ($httpCode === 401) {
        return 'Invalid API key while downloading the converted file.';
    }
    if ($httpCode === 404) {
        return 'Conversion job not found. The job may have expired.';
    }
    if ($httpCode === 409 || $httpCode === 503) {
        return 'The converted file is not ready yet. Please try again in a few seconds.';
    }
    if ($httpCode === 429) {
        return 'API quota exceeded while downloading the converted file.';
    }
    return $apiMessage ?: 'Failed to download the converted DOCX.';
}

function curl_request(string $url, string $method, string $apiKey, array $options = []): array
{
    $ch = curl_init($url);
    if ($ch === false) {
        json_error(500, 'Network failure. Check your internet connection and try again.');
    }

    $headers = ['Authorization: Bearer ' . $apiKey];
    if (!empty($options['headers']) && is_array($options['headers'])) {
        $headers = array_merge($headers, $options['headers']);
    }

    $curlOptions = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 180,
        CURLOPT_CONNECTTIMEOUT => 20,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ];

    if (isset($options['postfields'])) {
        $curlOptions[CURLOPT_POSTFIELDS] = $options['postfields'];
    }

    curl_setopt_array($ch, $curlOptions);
    $body = curl_exec($ch);
    $errno = curl_errno($ch);
    $error = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($body === false) {
        $lower = strtolower($error);
        if (str_contains($lower, 'ssl') || str_contains($lower, 'certificate')) {
            json_error(502, 'SSL connection failed. Check your network, firewall, or system date/time.');
        }
        json_error(502, 'Network failure. Check your internet connection and try again.');
    }

    return ['code' => $httpCode, 'body' => $body, 'errno' => $errno];
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_error(405, 'Use POST to convert a PDF.');
}

$apiKey = load_api_key();
if ($apiKey === null) {
    json_error(500, 'Missing API key. Create a .env file beside convert.php with CONV2PDF_API_KEY=your_key.');
}

if (!isset($_FILES['file']) || !is_array($_FILES['file'])) {
    json_error(400, 'No PDF selected. Choose a PDF file first.');
}

$file = $_FILES['file'];
$errorCode = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);
if ($errorCode === UPLOAD_ERR_INI_SIZE || $errorCode === UPLOAD_ERR_FORM_SIZE) {
    json_error(400, 'The PDF is too large. Maximum allowed size is 20 MB.');
}
if ($errorCode !== UPLOAD_ERR_OK) {
    json_error(400, 'The selected PDF file could not be uploaded.');
}

$tmpName = (string) ($file['tmp_name'] ?? '');
$originalName = (string) ($file['name'] ?? 'document.pdf');
$size = (int) ($file['size'] ?? 0);

if ($tmpName === '' || !is_uploaded_file($tmpName) || !file_exists($tmpName)) {
    json_error(400, 'The selected PDF file does not exist.');
}
if ($size === 0 || filesize($tmpName) === 0) {
    json_error(400, 'The selected PDF file is empty.');
}
if ($size > MAX_PDF_BYTES) {
    json_error(400, 'The PDF is too large. Maximum allowed size is 20 MB.');
}

$extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if ($extension !== 'pdf') {
    json_error(400, 'Only .pdf files are supported.');
}

$curlFile = new CURLFile($tmpName, 'application/pdf', $originalName);
$convert = curl_request(API_BASE . CONVERT_PATH, 'POST', $apiKey, [
    'postfields' => ['file' => $curlFile],
]);

if ($convert['code'] < 200 || $convert['code'] >= 300) {
    json_error(502, map_convert_error($convert['code'], $convert['body']));
}

$payload = json_decode($convert['body'], true);
$jobId = is_array($payload) && isset($payload['job_id']) && is_string($payload['job_id']) ? $payload['job_id'] : '';
if ($jobId === '') {
    json_error(502, 'The API returned an unexpected response. Please try again.');
}

$downloadUrl = API_BASE . '/v1/download/' . rawurlencode($jobId);
$docx = null;
$lastError = 'The converted file is not ready yet. Please try again.';

for ($attempt = 1; $attempt <= 3; $attempt++) {
    $download = curl_request($downloadUrl, 'GET', $apiKey);
    $code = $download['code'];
    if ($code >= 200 && $code < 300) {
        $docx = $download['body'];
        break;
    }
    if (($code === 409 || $code === 503) && $attempt < 3) {
        usleep(2000000);
        continue;
    }
    $lastError = map_download_error($code, $download['body']);
    json_error(502, $lastError);
}

if ($docx === null || $docx === '') {
    json_error(502, $lastError);
}

$downloadName = pathinfo($originalName, PATHINFO_FILENAME);
if ($downloadName === '') {
    $downloadName = 'converted';
}

header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $downloadName . '.docx"');
header('Content-Length: ' . strlen($docx));
echo $docx;
exit;
