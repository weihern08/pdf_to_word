# PDF to Word

Convert PDF files to editable Word (DOCX) documents using the Conv2PDF API.

## Screenshots

| Homepage | PDF selected |
|----------|--------------|
| ![Homepage](docs/screenshots/01-homepage.png) | ![PDF selected](docs/screenshots/02-upload-pdf.png) |

This repository includes:

- **Web application** (`web/`) — PHP site for cPanel / Apache hosting.
- **Windows desktop application** (`desktop/`) — native .NET 8 WinForms app, publishable as a portable `.exe` with no PHP or web server required.

## Windows desktop application (recommended for end users)

The portable Windows app lives in the `desktop/` folder. See [desktop/README.md](desktop/README.md) for full details.

### Install .NET 8 SDK (development computer only)

Download and install the SDK from:

https://dotnet.microsoft.com/download/dotnet/8.0

Verify:

```powershell
dotnet --version
```

### Build

```powershell
cd desktop
dotnet build
```

### Publish portable executable

```powershell
cd desktop
.\publish-windows.bat
```

Output location:

```text
portable-windows\PDFtoWord.Desktop.exe
```

### Create `.env`

In the same folder as `PDFtoWord.Desktop.exe`:

1. Copy `portable-windows\.env.example` to `portable-windows\.env`
2. Set your API key:

```env
CONV2PDF_API_KEY=cpdf_live_your_key_here
```

### Run the portable application

```powershell
cd portable-windows
.\PDFtoWord.Desktop.exe
```

Choose a PDF (max 20 MB), click **Convert to Word**, then save the DOCX.

### End-user requirements

Computers running the published `.exe` do **not** need PHP, XAMPP, Apache, Node.js, or the .NET runtime.

### Security limitation

The desktop app must store or load the Conv2PDF API key locally (in `.env` beside the executable). That key is **not** secret from someone who has the app — they can read the file or capture API traffic. For shared or classroom use, issue a **restricted API key** with a suitable quota rather than a production key with unlimited access.

## cPanel website (PHP)

If you want a website (not the Windows `.exe`), upload the files in `web/` to cPanel `public_html`. See [web/README.md](web/README.md).

Do **not** upload `portable-windows\PDFtoWord.Desktop.exe` to cPanel. That file only runs on Windows computers.
