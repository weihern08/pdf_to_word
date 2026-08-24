namespace PDFtoWord.Desktop;

internal sealed class MainForm : Form
{
    private const long MaxPdfSizeBytes = 20L * 1024L * 1024L;

    private readonly Label _titleLabel;
    private readonly Button _choosePdfButton;
    private readonly Label _selectedFileLabel;
    private readonly Button _convertButton;
    private readonly Label _statusLabel;

    private string? _selectedPdfPath;
    private CancellationTokenSource? _conversionCts;

    public MainForm()
    {
        Text = "PDF to Word Converter";
        MinimumSize = new Size(560, 320);
        Size = new Size(620, 360);
        StartPosition = FormStartPosition.CenterScreen;
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = false;
        Font = new Font("Segoe UI", 10F, FontStyle.Regular, GraphicsUnit.Point);

        _titleLabel = new Label
        {
            AutoSize = false,
            Dock = DockStyle.Top,
            Height = 56,
            Text = "PDF to Word Converter",
            TextAlign = ContentAlignment.MiddleCenter,
            Font = new Font("Segoe UI Semibold", 16F, FontStyle.Bold, GraphicsUnit.Point),
            Padding = new Padding(0, 12, 0, 0)
        };

        var contentPanel = new TableLayoutPanel
        {
            Dock = DockStyle.Fill,
            ColumnCount = 1,
            RowCount = 5,
            Padding = new Padding(24)
        };
        contentPanel.RowStyles.Add(new RowStyle(SizeType.AutoSize));
        contentPanel.RowStyles.Add(new RowStyle(SizeType.AutoSize));
        contentPanel.RowStyles.Add(new RowStyle(SizeType.AutoSize));
        contentPanel.RowStyles.Add(new RowStyle(SizeType.Percent, 100F));
        contentPanel.RowStyles.Add(new RowStyle(SizeType.AutoSize));

        _choosePdfButton = new Button
        {
            Text = "Choose PDF...",
            AutoSize = true,
            Padding = new Padding(12, 6, 12, 6),
            Anchor = AnchorStyles.Left
        };
        _choosePdfButton.Click += ChoosePdfButton_Click;

        _selectedFileLabel = new Label
        {
            AutoSize = true,
            Text = "No PDF selected.",
            Margin = new Padding(0, 12, 0, 12),
            MaximumSize = new Size(540, 0)
        };

        _convertButton = new Button
        {
            Text = "Convert to Word",
            AutoSize = true,
            Enabled = false,
            Padding = new Padding(12, 6, 12, 6),
            Anchor = AnchorStyles.Left
        };
        _convertButton.Click += ConvertButton_Click;

        _statusLabel = new Label
        {
            AutoSize = true,
            Dock = DockStyle.Bottom,
            ForeColor = Color.FromArgb(64, 64, 64),
            Text = "Select a PDF file to begin.",
            MaximumSize = new Size(540, 0),
            Padding = new Padding(0, 8, 0, 0)
        };

        contentPanel.Controls.Add(_choosePdfButton, 0, 0);
        contentPanel.Controls.Add(_selectedFileLabel, 0, 1);
        contentPanel.Controls.Add(_convertButton, 0, 2);
        contentPanel.Controls.Add(new Panel { Dock = DockStyle.Fill }, 0, 3);
        contentPanel.Controls.Add(_statusLabel, 0, 4);

        Controls.Add(contentPanel);
        Controls.Add(_titleLabel);

        FormClosing += MainForm_FormClosing;
    }

    private void ChoosePdfButton_Click(object? sender, EventArgs e)
    {
        using var dialog = new OpenFileDialog
        {
            Title = "Select a PDF file",
            Filter = "PDF files (*.pdf)|*.pdf",
            CheckFileExists = true,
            Multiselect = false
        };

        if (dialog.ShowDialog(this) != DialogResult.OK)
        {
            return;
        }

        if (!TryValidatePdf(dialog.FileName, out var validationMessage))
        {
            _selectedPdfPath = null;
            _selectedFileLabel.Text = "No PDF selected.";
            _convertButton.Enabled = false;
            SetStatus(validationMessage, isError: true);
            return;
        }

        _selectedPdfPath = dialog.FileName;
        var fileInfo = new FileInfo(dialog.FileName);
        _selectedFileLabel.Text = $"{fileInfo.Name} ({FormatFileSize(fileInfo.Length)})";
        _convertButton.Enabled = true;
        SetStatus("PDF selected. Click Convert to Word to continue.");
    }

    private async void ConvertButton_Click(object? sender, EventArgs e)
    {
        if (string.IsNullOrWhiteSpace(_selectedPdfPath))
        {
            SetStatus("No PDF selected. Choose a PDF file first.", isError: true);
            return;
        }

        if (!TryValidatePdf(_selectedPdfPath, out var validationMessage))
        {
            SetStatus(validationMessage, isError: true);
            return;
        }

        var apiKey = EnvConfig.LoadApiKey();
        if (string.IsNullOrWhiteSpace(apiKey))
        {
            SetStatus(
                "Missing API key. Create a .env file beside PDFtoWord.Desktop.exe with CONV2PDF_API_KEY=your_key.",
                isError: true);
            return;
        }

        _conversionCts?.Cancel();
        _conversionCts = new CancellationTokenSource();
        var cancellationToken = _conversionCts.Token;

        SetUiBusy(true);
        SetStatus("Uploading PDF and starting conversion...");

        byte[] docxBytes;
        try
        {
            using var client = new Conv2PdfClient(apiKey);
            var result = await client.ConvertPdfToWordAsync(_selectedPdfPath, cancellationToken);
            SetStatus($"Conversion started (job {result.JobId}). Downloading DOCX...");
            docxBytes = await client.DownloadDocxAsync(result.JobId, cancellationToken);
        }
        catch (Conv2PdfException ex)
        {
            SetStatus(ex.Message, isError: true);
            SetUiBusy(false);
            return;
        }
        catch (OperationCanceledException)
        {
            SetStatus("Conversion cancelled.", isError: true);
            SetUiBusy(false);
            return;
        }
        catch (Exception ex)
        {
            SetStatus($"An unexpected error occurred: {ex.Message}", isError: true);
            SetUiBusy(false);
            return;
        }

        var defaultFileName = Path.ChangeExtension(Path.GetFileName(_selectedPdfPath), ".docx");
        using var saveDialog = new SaveFileDialog
        {
            Title = "Save Word document",
            Filter = "Word document (*.docx)|*.docx",
            FileName = defaultFileName,
            AddExtension = true,
            DefaultExt = "docx",
            OverwritePrompt = true
        };

        if (saveDialog.ShowDialog(this) == DialogResult.OK)
        {
            try
            {
                await File.WriteAllBytesAsync(saveDialog.FileName, docxBytes, cancellationToken);
                SetStatus($"Saved: {saveDialog.FileName}");
            }
            catch (Exception ex)
            {
                SetStatus($"Could not save the DOCX file: {ex.Message}", isError: true);
            }
        }
        else
        {
            SetStatus("Conversion completed, but the DOCX was not saved.");
        }

        SetUiBusy(false);
    }

    private void MainForm_FormClosing(object? sender, FormClosingEventArgs e)
    {
        _conversionCts?.Cancel();
    }

    private bool TryValidatePdf(string path, out string message)
    {
        if (!File.Exists(path))
        {
            message = "The selected PDF file does not exist.";
            return false;
        }

        if (!string.Equals(Path.GetExtension(path), ".pdf", StringComparison.OrdinalIgnoreCase))
        {
            message = "Only .pdf files are supported.";
            return false;
        }

        var fileInfo = new FileInfo(path);
        if (fileInfo.Length == 0)
        {
            message = "The selected PDF file is empty.";
            return false;
        }

        if (fileInfo.Length > MaxPdfSizeBytes)
        {
            message = "The PDF is too large. Maximum allowed size is 20 MB.";
            return false;
        }

        message = "OK";
        return true;
    }

    private void SetUiBusy(bool busy)
    {
        _choosePdfButton.Enabled = !busy;
        _convertButton.Enabled = !busy && !string.IsNullOrWhiteSpace(_selectedPdfPath);
        UseWaitCursor = busy;
    }

    private void SetStatus(string message, bool isError = false)
    {
        _statusLabel.ForeColor = isError
            ? Color.FromArgb(180, 40, 40)
            : Color.FromArgb(64, 64, 64);
        _statusLabel.Text = message;
    }

    private static string FormatFileSize(long bytes)
    {
        if (bytes < 1024)
        {
            return $"{bytes} B";
        }

        if (bytes < 1024 * 1024)
        {
            return $"{bytes / 1024.0:0.##} KB";
        }

        return $"{bytes / (1024.0 * 1024.0):0.##} MB";
    }
}
