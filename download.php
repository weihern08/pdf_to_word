<?php

declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';

startApp();

$token = (string) ($_GET['token'] ?? '');
$download = getDownload($token);

if ($download === null) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The converted file is no longer available. Please convert the PDF again.';
    exit;
}

$path = $download['path'];
$filename = $download['filename'];

if (!str_ends_with(strtolower($filename), '.docx')) {
    $filename .= '.docx';
}

$safeFilename = str_replace(['"', "\r", "\n", '/', '\\'], '', $filename);
$asciiFilename = preg_replace('/[^\x20-\x7E]/', '_', $safeFilename) ?: 'document.docx';
$utfFilename = rawurlencode($safeFilename);

header('Content-Type: application/vnd.openxmlformats-officedocument.wordprocessingml.document');
header('Content-Disposition: attachment; filename="' . $asciiFilename . '"; filename*=UTF-8\'\'' . $utfFilename);
header('Content-Length: ' . (string) filesize($path));
header('Cache-Control: no-store, no-cache, must-revalidate');
header('Pragma: no-cache');
header('X-Content-Type-Options: nosniff');

$sent = readfile($path);

if ($sent === false) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'The converted file could not be downloaded. Please try again.';
    exit;
}

deleteQuietly($path);
releaseDownload($token);
