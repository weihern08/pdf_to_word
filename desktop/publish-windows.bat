@echo off
setlocal

cd /d "%~dp0"

echo Publishing PDFtoWord.Desktop for Windows x64...
dotnet publish PDFtoWord.Desktop.csproj -c Release -r win-x64 --self-contained true -p:PublishSingleFile=true -p:IncludeNativeLibrariesForSelfExtract=true -o ..\portable-windows
if errorlevel 1 (
    echo Publish failed.
    exit /b 1
)

copy /Y ".env.example" "..\portable-windows\.env.example" >nul
echo Copied .env.example to ..\portable-windows

echo.
echo Done. Portable executable:
echo   ..\portable-windows\PDFtoWord.Desktop.exe
echo.
echo Copy .env.example to .env and set CONV2PDF_API_KEY before running.

endlocal
