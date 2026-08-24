<?php

declare(strict_types=1);

require __DIR__ . DIRECTORY_SEPARATOR . 'helpers.php';

startApp();

$config = appConfig();
$maxFileSize = (int) $config['max_file_size'];
$maxFileSizeLabel = formatBytes($maxFileSize);
$csrf = htmlspecialchars(csrfToken(), ENT_QUOTES, 'UTF-8');
$apiConfigured = ((string) $config['api_key']) !== '' && str_starts_with((string) $config['api_key'], 'cpdf_live_');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Convert PDF files into editable Microsoft Word documents. Upload a PDF, convert it to .docx, and keep editing in Word.">
    <title>PDF to Word Converter</title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'%3E%3Crect width='32' height='32' rx='8' fill='%231d4ed8'/%3E%3Ctext x='16' y='21' text-anchor='middle' font-size='12' font-family='Arial' fill='white'%3EW%3C/text%3E%3C/svg%3E">
    <link rel="stylesheet" href="css/style.css">
</head>
<body>
    <div class="page">
        <header class="hero">
            <p class="eyebrow">Document conversion</p>
            <h1>PDF to Word Converter</h1>
            <p class="subtitle">Turn a PDF into an editable Word file</p>
            <p class="lede">Upload a PDF and download a Microsoft Word <code>.docx</code> document. Conversion runs on the server through the Conv2PDF API, so you can keep editing the text, tables, and layout in Word.</p>
        </header>

        <section class="intro" aria-label="About this tool">
            <article class="intro-card">
                <h2>What it is for</h2>
                <p>Use this when you have a PDF but need to change the content. The converted Word file can be edited, copied, and reformatted. It works well for contracts, reports, resumes, course materials, and everyday office documents.</p>
            </article>
            <article class="intro-card">
                <h2>How to use it</h2>
                <ol class="steps">
                    <li><strong>Upload a PDF</strong>Click the upload area, or drag a file into it.</li>
                    <li><strong>Convert the file</strong>Check the filename and size, then click Convert to Word.</li>
                    <li><strong>Download Word</strong>When conversion finishes, download the <code>.docx</code> file and open it in Word.</li>
                </ol>
            </article>
        </section>

        <main class="card" data-max-size="<?= (int) $maxFileSize ?>">
            <?php if (!$apiConfigured): ?>
                <div class="banner banner-warning" role="status">
                    The Conv2PDF API key is missing. Add it to the <code>.env</code> file, then refresh this page.
                </div>
            <?php endif; ?>

            <div id="server-warning" class="banner banner-warning" role="status" hidden>
                This server cannot reach the Conv2PDF API (<code>api.conv2pdf.com</code>). PDF conversion will fail until your hosting provider allows outbound HTTPS on port 443, or you use the free Cloudflare Worker proxy in <code>cloudflare-worker.js</code>. Check <a href="status.php">status.php</a> for details.
            </div>

            <form id="convert-form" action="convert.php" method="post" enctype="multipart/form-data" novalidate>
                <input type="hidden" name="csrf_token" value="<?= $csrf ?>">

                <div id="dropzone" class="dropzone" tabindex="0" role="button" aria-label="Choose a PDF file or drop it here">
                    <input id="file-input" class="file-input" type="file" name="file" accept="application/pdf,.pdf">
                    <div class="dropzone-art" aria-hidden="true">
                        <span class="badge badge-pdf">PDF</span>
                        <span class="arrow">→</span>
                        <span class="badge badge-word">DOCX</span>
                    </div>
                    <p class="dropzone-title">Drop a PDF here, or click to browse</p>
                    <p class="dropzone-hint">PDF files only · Maximum <?= htmlspecialchars($maxFileSizeLabel, ENT_QUOTES, 'UTF-8') ?></p>
                </div>

                <div id="file-info" class="file-info" hidden>
                    <div>
                        <p id="file-name" class="file-name"></p>
                        <p id="file-size" class="file-size"></p>
                    </div>
                    <button type="button" id="remove-file" class="link-button">Remove</button>
                </div>

                <button type="submit" id="convert-button" class="primary-button" disabled>
                    Convert to Word
                </button>
            </form>

            <div id="status" class="status" hidden>
                <div class="spinner" aria-hidden="true"></div>
                <p>Converting your PDF… this may take a moment.</p>
            </div>

            <div id="success" class="result result-success" hidden>
                <p class="result-title">Conversion complete</p>
                <p id="success-filename" class="result-file"></p>
                <a id="download-link" class="primary-button" href="#">Download Word File</a>
                <button type="button" id="convert-another" class="secondary-button">Convert another file</button>
            </div>

            <div id="error" class="result result-error" hidden>
                <p class="result-title">Conversion could not finish</p>
                <p id="error-message" class="result-message"></p>
            </div>
        </main>

        <section class="notes" aria-label="Usage notes">
            <h2>Usage notes</h2>
            <ul>
                <li>PDF files only. Maximum size is <?= htmlspecialchars($maxFileSizeLabel, ENT_QUOTES, 'UTF-8') ?>.</li>
                <li>PDFs with selectable text convert best. Scanned image-only PDFs cannot be converted to Word yet.</li>
                <li>If the PDF is password-protected, remove the password before uploading.</li>
                <li>Files are used only for this conversion. Temporary PDF and Word files are deleted from the server afterward.</li>
            </ul>
        </section>

        <footer class="foot">
            <p>Conversion is powered by Conv2PDF. Uploaded files are not kept on this server.</p>
        </footer>
    </div>
    <script src="js/script.js"></script>
</body>
</html>
