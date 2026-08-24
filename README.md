# PDF to Word Converter

A simple PHP web app that converts PDF files into editable Microsoft Word `.docx` files using the [Conv2PDF API](https://conv2pdf.com/api/documentation/).

**Live demo:** [https://weihern.kolejsynergy.com/pdf_to_word/](https://weihern.kolejsynergy.com/pdf_to_word/)

Users upload a PDF in the browser. The PHP backend sends that file to Conv2PDF, waits for the conversion, saves the Word file on the server, and lets the user download it.

## Screenshots

### 1. Homepage

Upload a PDF and convert it to an editable Word document.

![Homepage](docs/screenshots/01-homepage.png)

### 2. Upload PDF

Drag and drop a PDF, or click to browse. The app shows the filename and file size.

![Upload PDF](docs/screenshots/02-upload-pdf.png)

### 3. Converting

Click **Convert to Word** and wait while the server sends the PDF to Conv2PDF.

![Converting](docs/screenshots/03-converting.png)

### 4. Download DOCX

When conversion finishes, download the `.docx` file and open it in Microsoft Word.

![Download DOCX](docs/screenshots/04-download-docx.png)

## Features

- Click-to-browse and drag-and-drop PDF upload
- Selected filename and file size
- Client-side and server-side PDF validation
- Configurable maximum upload size (default 20 MB)
- PDF to Word conversion through `POST /v1/convert/pdf-to-word`
- Download of a `.docx` file
- Loading, success, and error messages
- Responsive layout for desktop, tablet, and mobile
- API key kept on the server only
- Conversion records stored in MySQL

## Requirements

- PHP 8.0 or newer
- PHP extensions: `curl`, `fileinfo`, `session`, `pdo_mysql`
- MySQL 5.7+ / MariaDB
- Apache (XAMPP is fine) with `mod_rewrite` optional
- A Conv2PDF API key (`cpdf_live_...`) from [conv2pdf.com/api](https://conv2pdf.com/api/)
- PHP upload limits large enough for your PDFs (`upload_max_filesize` and `post_max_size`)

## Installation

1. Copy this project into your web root, for example:

   `C:\xampp1\htdocs\pdf_to_word`

2. Make sure these folders exist and are writable by PHP:

   - `uploads/`
   - `converted/`

3. Copy the example environment file and add your API key:

   ```text
   copy .env.example .env
   ```

4. Edit `.env` and set your key:

   ```text
   CONV2PDF_API_KEY=cpdf_live_your_key_here
   ```

5. If needed, raise PHP upload limits in `php.ini` (XAMPP: `C:\xampp1\php\php.ini`):

   ```ini
   upload_max_filesize = 20M
   post_max_size = 22M
   max_execution_time = 180
   ```

   Then restart Apache.

## How to configure the Conv2PDF API key

The key must stay on the server. Do not put it in HTML or JavaScript.

1. Create a key in the Conv2PDF dashboard.
2. Put it in `.env`:

   ```text
   CONV2PDF_API_KEY=cpdf_live_your_key_here
   CONV2PDF_API_BASE_URL=https://api.conv2pdf.com/v1
   MAX_FILE_SIZE=20971520
   ```

3. `.env` is listed in `.gitignore` so it is not committed to GitHub.

You can also set `CONV2PDF_API_KEY` as a real environment variable. Existing environment variables are not overwritten by `.env`.

## How to configure the MySQL database

Conversion records and download tokens are stored in MySQL.

1. Create the database and user in cPanel or phpMyAdmin, or use these local values in `.env`:

   ```text
   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=synergy1_weihern_pdf_to_word
   DB_USER=synergy1_shaoxi
   DB_PASS=your_database_password
   ```

2. The `conversions` table is created automatically on first successful connection. You can also import `schema.sql` in phpMyAdmin.

3. If PHP runs on the same server as MySQL, keep `DB_HOST=localhost`.

## How to run the project

1. Start Apache in XAMPP.
2. Open:

   [http://localhost/pdf_to_word/](http://localhost/pdf_to_word/)

If the project is in another folder, use that path instead.

## How to use the converter

1. Open the app in a browser.
2. Click the upload area or drop a PDF file onto it.
3. Check the filename and size.
4. Click **Convert to Word**.
5. Wait until conversion finishes.
6. Click **Download Word File** to save the `.docx`.

Notes from the Conv2PDF API:

- Scanned PDFs with no text layer return an error (`pdf_scanned_needs_ocr`).
- Password-protected PDFs must be unlocked first.
- PDF to Word is limited to 500 pages.

## Project structure

```text
pdf_to_word/
├── index.php          Front page
├── convert.php        Upload + Conv2PDF conversion
├── download.php       Secure .docx download
├── config.php         Loads .env settings
├── db.php             MySQL connection
├── helpers.php        Shared validation and API helpers
├── schema.sql         Database table
├── .env               Secret API key and database password (not committed)
├── .env.example       Example environment file
├── .htaccess          Hides secrets and sets upload limits
├── css/style.css
├── js/script.js
├── uploads/           Temporary PDFs
└── converted/         Temporary Word files
```

## API used

Official Conv2PDF REST API:

- Documentation: https://conv2pdf.com/api/documentation/
- OpenAPI: https://conv2pdf.com/openapi.json
- Base URL: `https://api.conv2pdf.com/v1`
- Auth: `Authorization: Bearer cpdf_live_...`
- Convert: `POST /convert/pdf-to-word` with `multipart/form-data` field `file`
- Download: `GET /download/{jobId}`
- Cleanup: `DELETE /job/{jobId}`

The PHP backend uses cURL only. It does not use the official Composer SDK.

## Security notes

- The API key never leaves the server.
- Uploads are checked by extension, MIME type, and PDF content (`%PDF`).
- Temporary files use random names.
- `uploads/` and `converted/` cannot execute PHP and are not served directly.
- Converted files are downloaded through `download.php` with a one-time database token.
- Temporary PDF, Word, and Conv2PDF job files are deleted after use.
- Files older than one hour are cleaned up automatically.
- PHP errors, API keys, and raw API responses are not shown to users.

If this API key was ever pasted into chat, email, or a public repo, rotate it in the Conv2PDF dashboard.

## Troubleshooting

**The page says the API key is missing**  
Create `.env` from `.env.example` and set `CONV2PDF_API_KEY`.

**The file is too large**  
Raise `MAX_FILE_SIZE` in `.env` and match `upload_max_filesize` / `post_max_size` in `php.ini`. Restart Apache.

**Upload fails immediately**  
Confirm Apache is running, the `uploads` folder is writable, and the file is a real PDF.

**Conversion fails for a scanned PDF**  
Conv2PDF cannot convert image-only PDFs until OCR is available. Use a PDF with selectable text.

**Download says the file is no longer available**  
Convert the PDF again. Download tokens expire after one hour and after a successful download.

**Could not reach the conversion service**  
Your hosting provider may block outbound HTTPS to `api.conv2pdf.com`. Check [status.php](status.php), contact your host, or use the free proxy in `cloudflare-worker.js`.

**The database is not available**  
Confirm MySQL is running and `DB_HOST`, `DB_NAME`, `DB_USER`, and `DB_PASS` in `.env` are correct. The PHP `pdo_mysql` extension must be enabled.

## License

This project is licensed under the [MIT License](LICENSE).
