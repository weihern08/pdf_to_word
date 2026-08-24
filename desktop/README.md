# PDF to Word Desktop (Windows)

Native Windows desktop application that converts PDF files to Word (DOCX) using the [Conv2PDF](https://api.conv2pdf.com) API.

## Requirements (development computer only)

Install the [.NET 8 SDK](https://dotnet.microsoft.com/download/dotnet/8.0) on the machine used to build the app.

Verify installation:

```powershell
dotnet --version
```

You should see `8.x.x`.

## Build

From the `desktop` folder:

```powershell
dotnet build
```

## Publish portable executable

From the `desktop` folder, run:

```powershell
.\publish-windows.bat
```

Or publish manually:

```powershell
dotnet publish PDFtoWord.Desktop.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -p:IncludeNativeLibrariesForSelfExtract=true -o ..\portable-windows
copy .env.example ..\portable-windows\.env.example
```

The published executable is created at:

```text
..\portable-windows\PDFtoWord.Desktop.exe
```

## Configure API key

1. Copy `.env.example` to `.env` in the same folder as `PDFtoWord.Desktop.exe`.
2. Edit `.env` and set your Conv2PDF API key:

```env
CONV2PDF_API_KEY=cpdf_live_your_key_here
```

The application reads `.env` from the folder containing the executable.

## Run the portable application

1. Place `PDFtoWord.Desktop.exe` and `.env` in the same folder (for example `portable-windows\`).
2. Double-click `PDFtoWord.Desktop.exe`, or run it from PowerShell:

```powershell
.\PDFtoWord.Desktop.exe
```

3. Click **Choose PDF...**, select a PDF (max 20 MB), then click **Convert to Word**.
4. Choose where to save the generated DOCX file.

## Target computer requirements

The computer that runs the published `.exe` does **not** need:

- PHP
- XAMPP
- Apache
- Node.js
- The .NET runtime (the app is self-contained)

## Security note

This desktop app loads the Conv2PDF API key from a local `.env` file beside the executable. Anyone who receives the application can inspect that file or network traffic and recover the key. The key cannot be completely hidden in a client-only app.

If you share this tool with students or other users:

- Use a **restricted API key** with an appropriate quota and usage limits.
- Rotate or revoke the key if it is exposed.
- Do not embed a production or unlimited key in a widely distributed executable.

## Project files

| File | Purpose |
|------|---------|
| `PDFtoWord.Desktop.csproj` | .NET 8 WinForms project |
| `Program.cs` | Application entry point |
| `MainForm.cs` | WinForms UI |
| `Conv2PdfClient.cs` | Conv2PDF HTTP client |
| `EnvConfig.cs` | Loads `CONV2PDF_API_KEY` from `.env` |
| `publish-windows.bat` | Builds the portable Windows x64 executable |
