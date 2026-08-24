(function () {
    "use strict";

    var form = document.getElementById("convert-form");
    var dropzone = document.getElementById("dropzone");
    var fileInput = document.getElementById("file-input");
    var fileInfo = document.getElementById("file-info");
    var fileName = document.getElementById("file-name");
    var fileSize = document.getElementById("file-size");
    var removeFile = document.getElementById("remove-file");
    var convertButton = document.getElementById("convert-button");
    var statusBox = document.getElementById("status");
    var successBox = document.getElementById("success");
    var successFilename = document.getElementById("success-filename");
    var downloadLink = document.getElementById("download-link");
    var convertAnother = document.getElementById("convert-another");
    var errorBox = document.getElementById("error");
    var errorMessage = document.getElementById("error-message");
    var card = document.querySelector(".card");
    var serverWarning = document.getElementById("server-warning");

    var maxSize = Number(card && card.getAttribute("data-max-size")) || 20 * 1024 * 1024;
    var selectedFile = null;

    function formatBytes(bytes) {
        if (bytes < 1024) {
            return bytes + " B";
        }
        if (bytes < 1024 * 1024) {
            return (bytes / 1024).toFixed(1) + " KB";
        }
        return (bytes / (1024 * 1024)).toFixed(1) + " MB";
    }

    function hide(element) {
        element.hidden = true;
    }

    function show(element) {
        element.hidden = false;
    }

    function showError(message) {
        hide(statusBox);
        hide(successBox);
        errorMessage.textContent = message;
        show(errorBox);
        convertButton.disabled = !selectedFile;
    }

    function clearMessages() {
        hide(statusBox);
        hide(successBox);
        hide(errorBox);
        errorMessage.textContent = "";
    }

    function isPdfFile(file) {
        var name = (file.name || "").toLowerCase();
        var type = (file.type || "").toLowerCase();
        return name.endsWith(".pdf") || type === "application/pdf";
    }

    function setSelectedFile(file) {
        clearMessages();

        if (!file) {
            selectedFile = null;
            fileInput.value = "";
            hide(fileInfo);
            dropzone.classList.remove("has-file");
            convertButton.disabled = true;
            return;
        }

        if (!isPdfFile(file)) {
            setSelectedFile(null);
            showError("Only PDF files are allowed.");
            return;
        }

        if (file.size <= 0) {
            setSelectedFile(null);
            showError("The uploaded PDF is empty.");
            return;
        }

        if (file.size > maxSize) {
            setSelectedFile(null);
            showError("The file is too large. Maximum size is " + formatBytes(maxSize) + ".");
            return;
        }

        selectedFile = file;
        fileName.textContent = file.name;
        fileSize.textContent = formatBytes(file.size);
        show(fileInfo);
        dropzone.classList.add("has-file");
        convertButton.disabled = false;
    }

    dropzone.addEventListener("click", function (event) {
        if (event.target !== fileInput) {
            fileInput.click();
        }
    });

    dropzone.addEventListener("keydown", function (event) {
        if (event.key === "Enter" || event.key === " ") {
            event.preventDefault();
            fileInput.click();
        }
    });

    fileInput.addEventListener("change", function () {
        var file = fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
        setSelectedFile(file);
    });

    ["dragenter", "dragover"].forEach(function (eventName) {
        dropzone.addEventListener(eventName, function (event) {
            event.preventDefault();
            event.stopPropagation();
            dropzone.classList.add("is-dragover");
        });
    });

    ["dragleave", "drop"].forEach(function (eventName) {
        dropzone.addEventListener(eventName, function (event) {
            event.preventDefault();
            event.stopPropagation();
            dropzone.classList.remove("is-dragover");
        });
    });

    dropzone.addEventListener("drop", function (event) {
        var files = event.dataTransfer && event.dataTransfer.files;
        if (files && files[0]) {
            setSelectedFile(files[0]);
        }
    });

    document.addEventListener("dragover", function (event) {
        event.preventDefault();
    });

    document.addEventListener("drop", function (event) {
        event.preventDefault();
    });

    removeFile.addEventListener("click", function () {
        setSelectedFile(null);
        clearMessages();
    });

    convertAnother.addEventListener("click", function () {
        setSelectedFile(null);
        clearMessages();
        convertButton.disabled = true;
    });

    form.addEventListener("submit", function (event) {
        event.preventDefault();
        clearMessages();

        if (!selectedFile) {
            showError("Please select a PDF file first.");
            return;
        }

        var formData = new FormData();
        formData.append("file", selectedFile, selectedFile.name);
        formData.append("csrf_token", form.querySelector('[name="csrf_token"]').value);

        convertButton.disabled = true;
        show(statusBox);

        var controller = new AbortController();
        var timeoutId = window.setTimeout(function () {
            controller.abort();
        }, 100000);

        fetch("convert.php", {
            method: "POST",
            body: formData,
            credentials: "same-origin",
            signal: controller.signal
        })
            .then(function (response) {
                return response.text().then(function (text) {
                    var data = null;
                    try {
                        data = text ? JSON.parse(text) : null;
                    } catch (error) {
                        data = null;
                    }
                    return { ok: response.ok, data: data };
                });
            })
            .then(function (result) {
                hide(statusBox);

                if (!result.data) {
                    showError("The conversion failed. Please try again.");
                    return;
                }

                if (!result.data.success) {
                    showError(result.data.error || "The conversion failed. Please try again.");
                    return;
                }

                if (!result.data.download_token || !result.data.filename) {
                    showError("The converted file could not be downloaded. Please try again.");
                    return;
                }

                successFilename.textContent = result.data.filename;
                downloadLink.href = "download.php?token=" + encodeURIComponent(result.data.download_token);
                downloadLink.setAttribute("download", result.data.filename);
                show(successBox);
            })
            .catch(function (error) {
                hide(statusBox);
                if (error && error.name === "AbortError") {
                    showError("Conversion timed out. The server could not reach the conversion service. Please try again later.");
                    return;
                }
                showError("The upload failed. Please try again.");
            })
            .finally(function () {
                window.clearTimeout(timeoutId);
                convertButton.disabled = !selectedFile;
            });
    });

    if (serverWarning) {
        var statusController = new AbortController();
        var statusTimeoutId = window.setTimeout(function () {
            statusController.abort();
        }, 25000);

        fetch("status.php", {
            credentials: "same-origin",
            signal: statusController.signal
        })
            .then(function (response) {
                return response.json();
            })
            .then(function (data) {
                if (data && data.checks && data.checks.conv2pdf_api !== "ok") {
                    serverWarning.hidden = false;
                }
            })
            .catch(function () {
                // Ignore status check failures on page load.
            })
            .finally(function () {
                window.clearTimeout(statusTimeoutId);
            });
    }
})();
