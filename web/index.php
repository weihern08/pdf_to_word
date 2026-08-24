<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDF to Word Converter</title>
    <style>
        :root {
            color-scheme: light;
            --bg: #f4f6f8;
            --card: #ffffff;
            --text: #1f2933;
            --muted: #52606d;
            --accent: #1d4ed8;
            --error: #b91c1c;
            --ok: #047857;
            --border: #d9e2ec;
        }
        * { box-sizing: border-box; }
        body {
            margin: 0;
            font-family: "Segoe UI", Arial, sans-serif;
            background: var(--bg);
            color: var(--text);
        }
        .wrap {
            max-width: 640px;
            margin: 48px auto;
            padding: 0 16px;
        }
        .card {
            background: var(--card);
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 28px;
            box-shadow: 0 8px 24px rgba(15, 23, 42, 0.06);
        }
        h1 {
            margin: 0 0 8px;
            font-size: 1.6rem;
        }
        p.lead {
            margin: 0 0 24px;
            color: var(--muted);
        }
        label {
            display: block;
            font-weight: 600;
            margin-bottom: 8px;
        }
        input[type="file"] {
            width: 100%;
            margin-bottom: 16px;
        }
        button {
            background: var(--accent);
            color: #fff;
            border: 0;
            border-radius: 8px;
            padding: 10px 16px;
            font-size: 1rem;
            cursor: pointer;
        }
        button:disabled {
            opacity: 0.6;
            cursor: not-allowed;
        }
        .status {
            margin-top: 16px;
            min-height: 1.4em;
            color: var(--muted);
        }
        .status.error { color: var(--error); }
        .status.ok { color: var(--ok); }
        .hint { font-size: 0.9rem; color: var(--muted); }
    </style>
</head>
<body>
    <div class="wrap">
        <div class="card">
            <h1>PDF to Word Converter</h1>
            <p class="lead">Select a PDF (max 20 MB). Conversion runs on the server and returns a DOCX file.</p>
            <form id="convert-form">
                <label for="pdf">Choose PDF</label>
                <input id="pdf" name="file" type="file" accept=".pdf,application/pdf" required>
                <p class="hint" id="file-info">No PDF selected.</p>
                <button type="submit" id="convert-btn">Convert to Word</button>
            </form>
            <p class="status" id="status">Select a PDF file to begin.</p>
        </div>
    </div>
    <script>
        const form = document.getElementById("convert-form");
        const input = document.getElementById("pdf");
        const info = document.getElementById("file-info");
        const status = document.getElementById("status");
        const button = document.getElementById("convert-btn");
        const maxBytes = 20 * 1024 * 1024;

        function setStatus(message, kind) {
            status.textContent = message;
            status.className = "status" + (kind ? " " + kind : "");
        }

        function formatSize(bytes) {
            if (bytes < 1024) return bytes + " B";
            if (bytes < 1024 * 1024) return (bytes / 1024).toFixed(2) + " KB";
            return (bytes / (1024 * 1024)).toFixed(2) + " MB";
        }

        input.addEventListener("change", () => {
            const file = input.files[0];
            if (!file) {
                info.textContent = "No PDF selected.";
                return;
            }
            info.textContent = file.name + " (" + formatSize(file.size) + ")";
        });

        form.addEventListener("submit", async (event) => {
            event.preventDefault();
            const file = input.files[0];
            if (!file) {
                setStatus("No PDF selected. Choose a PDF file first.", "error");
                return;
            }
            if (!file.name.toLowerCase().endsWith(".pdf")) {
                setStatus("Only .pdf files are supported.", "error");
                return;
            }
            if (file.size === 0) {
                setStatus("The selected PDF file is empty.", "error");
                return;
            }
            if (file.size > maxBytes) {
                setStatus("The PDF is too large. Maximum allowed size is 20 MB.", "error");
                return;
            }

            const data = new FormData();
            data.append("file", file);

            button.disabled = true;
            setStatus("Uploading PDF and converting...");

            try {
                const response = await fetch("convert.php", {
                    method: "POST",
                    body: data
                });

                const contentType = response.headers.get("content-type") || "";
                if (contentType.includes("application/json")) {
                    const payload = await response.json();
                    setStatus(payload.message || "Conversion failed.", "error");
                    return;
                }

                if (!response.ok) {
                    setStatus("Conversion failed due to an API error. Please try again.", "error");
                    return;
                }

                const blob = await response.blob();
                const downloadName = (file.name.replace(/\.pdf$/i, "") || "converted") + ".docx";
                const url = URL.createObjectURL(blob);
                const link = document.createElement("a");
                link.href = url;
                link.download = downloadName;
                document.body.appendChild(link);
                link.click();
                link.remove();
                URL.revokeObjectURL(url);
                setStatus("Saved: " + downloadName, "ok");
            } catch (error) {
                setStatus("Network failure. Check your internet connection and try again.", "error");
            } finally {
                button.disabled = false;
            }
        });
    </script>
</body>
</html>
