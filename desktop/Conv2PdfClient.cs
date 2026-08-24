using System.Net;
using System.Net.Http.Headers;
using System.Security.Authentication;
using System.Text.Json;
using System.Text.Json.Serialization;

namespace PDFtoWord.Desktop;

internal sealed class Conv2PdfClient : IDisposable
{
    private const string BaseUrl = "https://api.conv2pdf.com";
    private const int MaxDownloadAttempts = 3;
    private static readonly TimeSpan RetryDelay = TimeSpan.FromSeconds(2);

    private readonly HttpClient _httpClient;
    private readonly string _apiKey;

    public Conv2PdfClient(string apiKey)
    {
        _apiKey = apiKey;
        _httpClient = new HttpClient
        {
            BaseAddress = new Uri(BaseUrl),
            Timeout = TimeSpan.FromMinutes(5)
        };
    }

    public async Task<ConversionResult> ConvertPdfToWordAsync(string pdfPath, CancellationToken cancellationToken)
    {
        await using var fileStream = File.OpenRead(pdfPath);
        using var content = new MultipartFormDataContent();
        using var fileContent = new StreamContent(fileStream);
        fileContent.Headers.ContentType = new MediaTypeHeaderValue("application/pdf");
        content.Add(fileContent, "file", Path.GetFileName(pdfPath));

        using var request = new HttpRequestMessage(HttpMethod.Post, "/v1/convert/pdf-to-word")
        {
            Content = content
        };
        request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", _apiKey);

        HttpResponseMessage response;
        try
        {
            response = await _httpClient.SendAsync(request, cancellationToken);
        }
        catch (HttpRequestException ex) when (IsSslFailure(ex))
        {
            throw new Conv2PdfException("SSL connection failed. Check your network, firewall, or system date/time.", ex);
        }
        catch (HttpRequestException ex)
        {
            throw new Conv2PdfException("Network failure. Check your internet connection and try again.", ex);
        }
        catch (TaskCanceledException ex) when (!cancellationToken.IsCancellationRequested)
        {
            throw new Conv2PdfException("The request timed out. Try again with a smaller PDF or a faster connection.", ex);
        }

        using (response)
        {
            var body = await response.Content.ReadAsStringAsync(cancellationToken);
            if (response.IsSuccessStatusCode)
            {
                var convertResponse = JsonSerializer.Deserialize<ConvertResponse>(body, JsonOptions);
                if (convertResponse?.JobId is null or { Length: 0 })
                {
                    throw new Conv2PdfException("The API returned an unexpected response. Please try again.");
                }

                return new ConversionResult(convertResponse.JobId);
            }

            throw MapConvertError(response.StatusCode, body);
        }
    }

    public async Task<byte[]> DownloadDocxAsync(string jobId, CancellationToken cancellationToken)
    {
        var downloadPath = $"/v1/download/{jobId}";

        for (var attempt = 1; attempt <= MaxDownloadAttempts; attempt++)
        {
            using var request = new HttpRequestMessage(HttpMethod.Get, downloadPath);
            request.Headers.Authorization = new AuthenticationHeaderValue("Bearer", _apiKey);

            HttpResponseMessage response;
            try
            {
                response = await _httpClient.SendAsync(request, cancellationToken);
            }
            catch (HttpRequestException ex) when (IsSslFailure(ex))
            {
                throw new Conv2PdfException("SSL connection failed while downloading the DOCX.", ex);
            }
            catch (HttpRequestException ex)
            {
                throw new Conv2PdfException("Network failure while downloading the DOCX.", ex);
            }
            catch (TaskCanceledException ex) when (!cancellationToken.IsCancellationRequested)
            {
                throw new Conv2PdfException("The download timed out. Please try again.", ex);
            }

            using (response)
            {
                if (response.IsSuccessStatusCode)
                {
                    return await response.Content.ReadAsByteArrayAsync(cancellationToken);
                }

                var body = await response.Content.ReadAsStringAsync(cancellationToken);
                if ((response.StatusCode == HttpStatusCode.Conflict ||
                     response.StatusCode == HttpStatusCode.ServiceUnavailable) &&
                    attempt < MaxDownloadAttempts)
                {
                    await Task.Delay(RetryDelay, cancellationToken);
                    continue;
                }

                throw MapDownloadError(response.StatusCode, body);
            }
        }

        throw new Conv2PdfException("The converted file is not ready yet. Please try again.");
    }

    public void Dispose()
    {
        _httpClient.Dispose();
    }

    private static bool IsSslFailure(Exception ex)
    {
        for (var current = ex; current is not null; current = current.InnerException)
        {
            if (current is AuthenticationException ||
                current.Message.Contains("SSL", StringComparison.OrdinalIgnoreCase) ||
                current.Message.Contains("certificate", StringComparison.OrdinalIgnoreCase))
            {
                return true;
            }
        }

        return false;
    }

    private static Conv2PdfException MapConvertError(HttpStatusCode statusCode, string body)
    {
        var apiMessage = ExtractApiMessage(body);
        var combined = $"{apiMessage} {body}".ToLowerInvariant();

        return statusCode switch
        {
            HttpStatusCode.Unauthorized =>
                new Conv2PdfException("Invalid API key. Check CONV2PDF_API_KEY in the .env file beside the executable."),
            HttpStatusCode.TooManyRequests =>
                new Conv2PdfException("API quota exceeded. Wait for your quota to reset or use a different API key."),
            HttpStatusCode.BadRequest when ContainsAny(combined, "password", "encrypted", "protected") =>
                new Conv2PdfException("This PDF is password-protected. Remove the password and try again."),
            HttpStatusCode.BadRequest when ContainsAny(combined, "ocr", "scanned", "image-only", "image only") =>
                new Conv2PdfException("This PDF appears to be scanned and requires OCR, which this tool does not support."),
            HttpStatusCode.BadRequest =>
                new Conv2PdfException(string.IsNullOrWhiteSpace(apiMessage)
                    ? "The PDF could not be converted. Check that it is a valid, unprotected PDF."
                    : apiMessage),
            HttpStatusCode.NotFound =>
                new Conv2PdfException("Conversion job not found. Start a new conversion."),
            _ => new Conv2PdfException(string.IsNullOrWhiteSpace(apiMessage)
                ? "Conversion failed due to an API error. Please try again."
                : apiMessage)
        };
    }

    private static Conv2PdfException MapDownloadError(HttpStatusCode statusCode, string body)
    {
        var apiMessage = ExtractApiMessage(body);

        return statusCode switch
        {
            HttpStatusCode.Unauthorized =>
                new Conv2PdfException("Invalid API key while downloading the converted file."),
            HttpStatusCode.NotFound =>
                new Conv2PdfException("Conversion job not found. The job may have expired."),
            HttpStatusCode.Conflict or HttpStatusCode.ServiceUnavailable =>
                new Conv2PdfException("The converted file is not ready yet. Please try again in a few seconds."),
            HttpStatusCode.TooManyRequests =>
                new Conv2PdfException("API quota exceeded while downloading the converted file."),
            _ => new Conv2PdfException(string.IsNullOrWhiteSpace(apiMessage)
                ? "Failed to download the converted DOCX."
                : apiMessage)
        };
    }

    private static string? ExtractApiMessage(string body)
    {
        if (string.IsNullOrWhiteSpace(body))
        {
            return null;
        }

        try
        {
            using var document = JsonDocument.Parse(body);
            if (document.RootElement.TryGetProperty("message", out var messageElement) &&
                messageElement.ValueKind == JsonValueKind.String)
            {
                return messageElement.GetString();
            }

            if (document.RootElement.TryGetProperty("error", out var errorElement))
            {
                return errorElement.ValueKind switch
                {
                    JsonValueKind.String => errorElement.GetString(),
                    JsonValueKind.Object when errorElement.TryGetProperty("message", out var nestedMessage) &&
                                               nestedMessage.ValueKind == JsonValueKind.String =>
                        nestedMessage.GetString(),
                    _ => null
                };
            }
        }
        catch (JsonException)
        {
            return null;
        }

        return null;
    }

    private static bool ContainsAny(string value, params string[] terms)
    {
        foreach (var term in terms)
        {
            if (value.Contains(term, StringComparison.OrdinalIgnoreCase))
            {
                return true;
            }
        }

        return false;
    }

    private static readonly JsonSerializerOptions JsonOptions = new()
    {
        PropertyNameCaseInsensitive = true
    };

    private sealed class ConvertResponse
    {
        [JsonPropertyName("job_id")]
        public string? JobId { get; set; }

        [JsonPropertyName("status")]
        public string? Status { get; set; }

        [JsonPropertyName("download_url")]
        public string? DownloadUrl { get; set; }
    }
}

internal sealed record ConversionResult(string JobId);

internal sealed class Conv2PdfException : Exception
{
    public Conv2PdfException(string message) : base(message)
    {
    }

    public Conv2PdfException(string message, Exception innerException) : base(message, innerException)
    {
    }
}
