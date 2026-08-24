<?php

declare(strict_types=1);

/**
 * Shared helpers for the PDF to Word converter.
 */

if (realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')) === realpath(__FILE__)) {
    http_response_code(403);
    exit('Access denied.');
}

require_once __DIR__ . DIRECTORY_SEPARATOR . 'db.php';

/**
 * @return array<string, mixed>
 */
function appConfig(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . DIRECTORY_SEPARATOR . 'config.php';
    }
    return $config;
}

function startApp(): void
{
    ini_set('display_errors', '0');
    ini_set('display_startup_errors', '0');
    error_reporting(E_ALL);
    ini_set('max_execution_time', '180');

    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    cleanupExpiredFiles();
}

function csrfToken(): string
{
    return (string) ($_SESSION['csrf_token'] ?? '');
}

function requirePost(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
        jsonError('Please use the converter form to upload a PDF.', 405);
    }
}

function requireCsrf(): void
{
    $token = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $sessionToken = csrfToken();

    if ($sessionToken === '' || $token === '' || !hash_equals($sessionToken, $token)) {
        jsonError('Your session expired. Please refresh the page and try again.', 403);
    }
}

function jsonError(string $message, int $status = 400): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => false, 'error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * @param array<string, mixed> $data
 */
function jsonSuccess(array $data): never
{
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['success' => true] + $data, JSON_UNESCAPED_UNICODE);
    exit;
}

function formatBytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1024 * 1024) {
        return number_format($bytes / 1024, 1) . ' KB';
    }
    return number_format($bytes / (1024 * 1024), 1) . ' MB';
}

/**
 * @param array<string, mixed> $file
 */
function validateUploadedPdf(array $file, int $maxFileSize): string
{
    $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($error === UPLOAD_ERR_NO_FILE || empty($file['tmp_name'])) {
        jsonError('Please select a PDF file first.');
    }

    if ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE) {
        jsonError('The file is too large. Maximum size is ' . formatBytes($maxFileSize) . '.');
    }

    if ($error === UPLOAD_ERR_PARTIAL) {
        jsonError('The upload failed. Please try again.');
    }

    if ($error !== UPLOAD_ERR_OK) {
        jsonError('The upload failed. Please try again.');
    }

    $tmpPath = (string) $file['tmp_name'];
    if (!is_uploaded_file($tmpPath) || !is_file($tmpPath)) {
        jsonError('The upload failed. Please try again.');
    }

    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0) {
        jsonError('The uploaded PDF is empty.');
    }
    if ($size > $maxFileSize) {
        jsonError('The file is too large. Maximum size is ' . formatBytes($maxFileSize) . '.');
    }

    $originalName = (string) ($file['name'] ?? '');
    $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    if ($extension !== 'pdf') {
        jsonError('Only PDF files are allowed.');
    }

    if (!isPdfContent($tmpPath)) {
        jsonError('The uploaded file is not a valid PDF.');
    }

    $mime = detectMimeType($tmpPath);
    $allowed = appConfig()['allowed_mime_types'];
    if ($mime !== '' && !in_array($mime, $allowed, true)) {
        jsonError('The uploaded file is not a valid PDF.');
    }

    return $originalName;
}

function isPdfContent(string $path): bool
{
    $handle = fopen($path, 'rb');
    if ($handle === false) {
        return false;
    }

    $header = fread($handle, 1024);
    fclose($handle);

    if (!is_string($header) || $header === '') {
        return false;
    }

    return str_contains($header, '%PDF');
}

function detectMimeType(string $path): string
{
    if (!function_exists('finfo_open')) {
        return '';
    }

    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    if ($finfo === false) {
        return '';
    }

    $mime = finfo_file($finfo, $path);
    finfo_close($finfo);

    return is_string($mime) ? strtolower($mime) : '';
}

function safeDownloadName(string $originalName): string
{
    $base = pathinfo($originalName, PATHINFO_FILENAME);
    $base = preg_replace('/[^\p{L}\p{N}._-]+/u', '_', $base) ?? 'document';
    $base = trim($base, '._');
    if ($base === '') {
        $base = 'document';
    }
    if (strlen($base) > 80) {
        $base = substr($base, 0, 80);
    }

    return $base . '.docx';
}

function applyCurlDefaults($ch, int $timeout = 90): void
{
    curl_setopt_array($ch, [
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
        CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
    ]);
}

function storeDownload(string $path, string $filename, int $sizeBytes = 0, string $originalName = ''): string
{
    $token = bin2hex(random_bytes(16));
    $storedFilename = basename($path);
    $ttl = max(60, (int) appConfig()['file_ttl']);

    try {
        $statement = db()->prepare(
            'INSERT INTO conversions (
                token, original_filename, download_filename, stored_filename, size_bytes, status, expires_at
            ) VALUES (
                :token, :original_filename, :download_filename, :stored_filename, :size_bytes, :status,
                DATE_ADD(NOW(), INTERVAL ' . $ttl . ' SECOND)
            )'
        );
        $statement->execute([
            ':token' => $token,
            ':original_filename' => $originalName !== '' ? $originalName : $filename,
            ':download_filename' => $filename,
            ':stored_filename' => $storedFilename,
            ':size_bytes' => $sizeBytes,
            ':status' => 'success',
        ]);
    } catch (Throwable $exception) {
        if (!isset($_SESSION['downloads']) || !is_array($_SESSION['downloads'])) {
            $_SESSION['downloads'] = [];
        }

        $_SESSION['downloads'][$token] = [
            'path' => $path,
            'filename' => $filename,
            'created' => time(),
        ];
    }

    return $token;
}

function logConversionFailure(string $originalName): void
{
    try {
        $statement = db()->prepare(
            'INSERT INTO conversions (original_filename, status) VALUES (:original_filename, :status)'
        );
        $statement->execute([
            ':original_filename' => $originalName,
            ':status' => 'failed',
        ]);
    } catch (Throwable $exception) {
        // Do not block the user if logging fails.
    }
}

/**
 * @return array{path: string, filename: string}|null
 */
function getDownload(string $token): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        return null;
    }

    try {
        $statement = db()->prepare(
            'SELECT download_filename, stored_filename
             FROM conversions
             WHERE token = :token
               AND status = :status
               AND (expires_at IS NULL OR expires_at > NOW())
             LIMIT 1'
        );
        $statement->execute([
            ':token' => $token,
            ':status' => 'success',
        ]);
        $row = $statement->fetch();
    } catch (Throwable $exception) {
        $row = false;
    }

    if (is_array($row)) {
        $storedFilename = basename((string) ($row['stored_filename'] ?? ''));
        if ($storedFilename === '' || str_contains($storedFilename, '..')) {
            return null;
        }

        $path = (string) appConfig()['converted_dir'] . DIRECTORY_SEPARATOR . $storedFilename;
        $filename = (string) ($row['download_filename'] ?? 'document.docx');

        if (!isSafeConvertedPath($path) || !is_file($path)) {
            return null;
        }

        return [
            'path' => $path,
            'filename' => $filename,
        ];
    }

    $entry = $_SESSION['downloads'][$token] ?? null;
    if (!is_array($entry)) {
        return null;
    }

    $created = (int) ($entry['created'] ?? 0);
    $ttl = (int) appConfig()['file_ttl'];
    if ($created < time() - $ttl) {
        unset($_SESSION['downloads'][$token]);
        return null;
    }

    $path = (string) ($entry['path'] ?? '');
    $filename = (string) ($entry['filename'] ?? 'document.docx');

    if ($path === '' || !isSafeConvertedPath($path) || !is_file($path)) {
        unset($_SESSION['downloads'][$token]);
        return null;
    }

    return [
        'path' => $path,
        'filename' => $filename,
    ];
}

function releaseDownload(string $token): void
{
    try {
        $statement = db()->prepare(
            'UPDATE conversions
             SET status = :status, downloaded_at = NOW()
             WHERE token = :token AND status = :current_status'
        );
        $statement->execute([
            ':status' => 'downloaded',
            ':token' => $token,
            ':current_status' => 'success',
        ]);
    } catch (Throwable $exception) {
        // Ignore database update failures.
    }

    unset($_SESSION['downloads'][$token]);
}

function isSafeConvertedPath(string $path): bool
{
    $convertedDir = realpath((string) appConfig()['converted_dir']);
    $realPath = realpath($path);

    if ($convertedDir === false || $realPath === false) {
        return false;
    }

    $prefix = $convertedDir . DIRECTORY_SEPARATOR;
    return str_starts_with($realPath, $prefix) && str_ends_with(strtolower($realPath), '.docx');
}

function deleteQuietly(?string $path): void
{
    if ($path === null || $path === '' || !is_file($path)) {
        return;
    }

    for ($attempt = 0; $attempt < 6; $attempt++) {
        if (@unlink($path) || !is_file($path)) {
            return;
        }
        usleep(50000);
    }
}

function cleanupExpiredFiles(): void
{
    $ttl = (int) appConfig()['file_ttl'];
    $cutoff = time() - $ttl;

    foreach (['uploads_dir', 'converted_dir'] as $key) {
        $dir = (string) appConfig()[$key];
        if (!is_dir($dir)) {
            continue;
        }

        $files = glob($dir . DIRECTORY_SEPARATOR . '*');
        if ($files === false) {
            continue;
        }

        foreach ($files as $file) {
            $name = basename($file);
            if ($name === '.gitkeep' || $name === '.htaccess' || $name === 'index.php') {
                continue;
            }
            if (is_file($file) && filemtime($file) !== false && filemtime($file) < $cutoff) {
                @unlink($file);
            }
        }
    }

    try {
        $expired = db()->query(
            "SELECT stored_filename FROM conversions
             WHERE status = 'success'
               AND expires_at IS NOT NULL
               AND expires_at < NOW()"
        );
        if ($expired !== false) {
            $convertedDir = (string) appConfig()['converted_dir'];
            foreach ($expired as $row) {
                $name = basename((string) ($row['stored_filename'] ?? ''));
                if ($name !== '') {
                    deleteQuietly($convertedDir . DIRECTORY_SEPARATOR . $name);
                }
            }
        }

        db()->exec(
            "UPDATE conversions
             SET status = 'expired'
             WHERE status = 'success'
               AND expires_at IS NOT NULL
               AND expires_at < NOW()"
        );
    } catch (Throwable $exception) {
        // File cleanup should still run if the database is briefly unavailable.
    }
}

/**
 * Official Conv2PDF API: POST /convert/pdf-to-word
 * Docs: https://conv2pdf.com/api/documentation/
 * OpenAPI: https://conv2pdf.com/openapi.json
 *
 * @return array{job_id: string, download_url: string, size_bytes?: int}
 */
function conv2pdfConvertPdfToWord(string $pdfPath, string $originalName): array
{
    $config = appConfig();
    $apiKey = (string) $config['api_key'];
    $baseUrl = (string) $config['api_base_url'];
    $timeout = (int) $config['api_timeout'];

    if ($apiKey === '' || !str_starts_with($apiKey, 'cpdf_live_')) {
        jsonError('The conversion service is not configured. Please contact the administrator.', 500);
    }

    $ch = curl_init($baseUrl . '/convert/pdf-to-word');
    if ($ch === false) {
        jsonError('Could not start the conversion. Please try again.', 500);
    }

    $postFields = [
        'file' => new CURLFile($pdfPath, 'application/pdf', $originalName),
    ];

    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS => $postFields,
    ]);
    applyCurlDefaults($ch, $timeout);

    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($ch);
    unset($postFields, $ch);
    gc_collect_cycles();

    if ($body === false) {
        if (stripos($curlError, 'timed out') !== false || stripos($curlError, 'timeout') !== false) {
            jsonError('The conversion service is unreachable from this server. Your hosting provider may be blocking outbound HTTPS to api.conv2pdf.com. Please contact support to allow access to api.conv2pdf.com on port 443.');
        }
        jsonError('Could not reach the conversion service. Please try again later.');
    }

    $data = json_decode((string) $body, true);
    if ($status < 200 || $status >= 300) {
        $code = is_array($data) ? ($data['error'] ?? null) : null;
        jsonError(userFriendlyApiError(is_string($code) ? $code : null, $status));
    }

    if (!is_array($data) || ($data['status'] ?? '') !== 'success' || empty($data['job_id'])) {
        jsonError('The conversion failed. Please try again.');
    }

    return [
        'job_id' => (string) $data['job_id'],
        'download_url' => (string) ($data['download_url'] ?? ''),
        'size_bytes' => (int) ($data['size_bytes'] ?? 0),
    ];
}

function conv2pdfDownloadResult(string $jobId, string $downloadUrl, string $destPath): void
{
    $config = appConfig();
    $apiKey = (string) $config['api_key'];
    $timeout = (int) $config['api_timeout'];
    $url = resolveConv2pdfDownloadUrl($jobId, $downloadUrl);

    $handle = fopen($destPath, 'wb');
    if ($handle === false) {
        jsonError('The converted file could not be saved. Please try again.', 500);
    }

    $ch = curl_init($url);
    if ($ch === false) {
        fclose($handle);
        deleteQuietly($destPath);
        jsonError('The converted file could not be downloaded. Please try again.', 500);
    }

    curl_setopt_array($ch, [
        CURLOPT_FILE => $handle,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
        ],
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    applyCurlDefaults($ch, $timeout);

    $ok = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    unset($ch);
    fclose($handle);

    if ($ok === false) {
        deleteQuietly($destPath);
        jsonError('The converted file could not be downloaded. Please try again.');
    }

    if ($status < 200 || $status >= 300) {
        deleteQuietly($destPath);
        jsonError('The converted file could not be downloaded. Please try again.');
    }

    if (!is_file($destPath) || filesize($destPath) === 0) {
        deleteQuietly($destPath);
        jsonError('The converted file could not be downloaded. Please try again.');
    }
}

function resolveConv2pdfDownloadUrl(string $jobId, string $downloadUrl): string
{
    $baseUrl = (string) appConfig()['api_base_url'];

    if ($downloadUrl !== '' && str_contains($downloadUrl, '://')) {
        return $downloadUrl;
    }

    if ($downloadUrl !== '' && str_starts_with($downloadUrl, '/')) {
        $parts = parse_url($baseUrl);
        $origin = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? 'api.conv2pdf.com');
        if (!empty($parts['port'])) {
            $origin .= ':' . $parts['port'];
        }
        return $origin . $downloadUrl;
    }

    return $baseUrl . '/download/' . rawurlencode($jobId);
}

function conv2pdfDeleteJob(string $jobId): void
{
    $config = appConfig();
    $apiKey = (string) $config['api_key'];
    $baseUrl = (string) $config['api_base_url'];

    $ch = curl_init($baseUrl . '/job/' . rawurlencode($jobId));
    if ($ch === false) {
        return;
    }

    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST => 'DELETE',
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Authorization: Bearer ' . $apiKey,
            'Accept: application/json',
        ],
    ]);
    applyCurlDefaults($ch, 15);
    curl_exec($ch);
    unset($ch);
}

function userFriendlyApiError(?string $code, int $status): string
{
    return match ($code) {
        'invalid_api_key', 'missing_bearer_token' => 'The conversion service is currently unavailable. Please try again later.',
        'file_too_large' => 'The PDF is too large for the conversion service.',
        'unsupported_content' => 'The file does not appear to be a valid PDF.',
        'empty_file' => 'The uploaded PDF is empty.',
        'password_protected' => 'This PDF is password-protected. Remove the password and try again.',
        'pdf_scanned_needs_ocr' => 'This PDF looks like a scanned image with no selectable text, so it cannot be converted to Word.',
        'pdf_too_many_pages', 'too_many_pages' => 'This PDF has too many pages to convert.',
        'quota_exceeded' => 'The conversion limit has been reached. Please try again later.',
        'server_busy' => 'The conversion service is busy. Please try again in a few seconds.',
        'output_too_large' => 'The converted file is too large to download.',
        'failed' => 'The conversion failed. Please try a different PDF.',
        default => $status === 413
            ? 'The PDF is too large for the conversion service.'
            : 'The conversion failed. Please try again.',
    };
}
