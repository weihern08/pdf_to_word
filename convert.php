<?php

declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';

startApp();
requirePost();
requireCsrf();

if (!function_exists('curl_init')) {
    jsonError('The server is missing the PHP cURL extension.', 500);
}

$config = appConfig();
$maxFileSize = (int) $config['max_file_size'];
$uploadsDir = (string) $config['uploads_dir'];
$convertedDir = (string) $config['converted_dir'];

if (!is_dir($uploadsDir) && !mkdir($uploadsDir, 0755, true) && !is_dir($uploadsDir)) {
    jsonError('The server could not prepare the upload folder.', 500);
}
if (!is_dir($convertedDir) && !mkdir($convertedDir, 0755, true) && !is_dir($convertedDir)) {
    jsonError('The server could not prepare the conversion folder.', 500);
}

$file = $_FILES['file'] ?? [];
if (!is_array($file)) {
    jsonError('Please select a PDF file first.');
}

$originalName = validateUploadedPdf($file, $maxFileSize);
$tmpPath = (string) $file['tmp_name'];

$uploadPath = $uploadsDir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . '.pdf';
$convertedPath = $convertedDir . DIRECTORY_SEPARATOR . bin2hex(random_bytes(16)) . '.docx';
$jobId = '';

if (!move_uploaded_file($tmpPath, $uploadPath)) {
    jsonError('The upload failed. Please try again.');
}

try {
    $job = conv2pdfConvertPdfToWord($uploadPath, $originalName);
    $jobId = $job['job_id'];
    deleteQuietly($uploadPath);

    conv2pdfDownloadResult($jobId, $job['download_url'], $convertedPath);

    if ($jobId !== '') {
        conv2pdfDeleteJob($jobId);
        $jobId = '';
    }

    $downloadName = safeDownloadName($originalName);
    $sizeBytes = (int) (filesize($convertedPath) ?: 0);
    $token = storeDownload($convertedPath, $downloadName, $sizeBytes, $originalName);

    jsonSuccess([
        'filename' => $downloadName,
        'download_token' => $token,
        'size_bytes' => $sizeBytes,
    ]);
} catch (Throwable $exception) {
    deleteQuietly($convertedPath);
    logConversionFailure($originalName);
    jsonError('The conversion failed. Please try again.');
} finally {
    deleteQuietly($uploadPath);
    if ($jobId !== '') {
        conv2pdfDeleteJob($jobId);
    }
}
