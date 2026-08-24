# PDF to Word (cPanel / PHP)

Upload this `web` folder to cPanel `public_html`. This is the website version. Do **not** upload `PDFtoWord.Desktop.exe` to cPanel.

## What to upload

Upload these files into `public_html` (or a subfolder such as `public_html/pdf-to-word/`):

- `index.php`
- `convert.php`
- `.htaccess`
- `.env` (create this on the server; do not skip it)

Do not upload:

- `PDFtoWord.Desktop.exe`
- `desktop/`
- `portable-windows/`
- `bin/` or `obj/`

## Create `.env` on the server

In the same folder as `convert.php`:

```env
CONV2PDF_API_KEY=cpdf_live_your_key_here
```

`.htaccess` blocks public access to `.env`. The API key stays on the server and is not sent to the browser.

## PHP settings

In cPanel, raise upload limits if needed (20 MB PDFs):

```ini
upload_max_filesize = 20M
post_max_size = 22M
max_execution_time = 180
```

PHP needs the `curl` extension (enabled on most cPanel hosts).

## Open the site

If files are in `public_html/`:

```text
https://your-domain.com/
```

If files are in `public_html/pdf-to-word/`:

```text
https://your-domain.com/pdf-to-word/
```
