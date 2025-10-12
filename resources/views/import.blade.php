<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Import Catalog</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
    <div class="container mt-5">
        <div class="card">
            <div class="card-header">
                <h2>Upload Catalog File</h2>
            </div>
            <div class="card-body">
                <form id="import-form" enctype="multipart/form-data">
                    @csrf
                    <div class="mb-3">
                        <label for="catalog_file" class="form-label">Select .xlsx file</label>
                        <input class="form-control" type="file" id="catalog_file" name="catalog_file" accept=".xlsx">
                    </div>
                    <button type="submit" class="btn btn-primary">Upload and Import</button>
                </form>

                <div id="progress-section" class="mt-4" style="display: none;">
                    <h3>Import Status</h3>
                    <div id="status" class="alert alert-info">Awaiting status...</div>
                    <div class="progress">
                        <div id="progress-bar" class="progress-bar" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">0%</div>
                    </div>
                    <div id="result" class="mt-3"></div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.getElementById('import-form').addEventListener('submit', function (e) {
            e.preventDefault();

            const form = e.target;
            const formData = new FormData(form);
            const statusDiv = document.getElementById('status');
            const progressBar = document.getElementById('progress-bar');
            const progressSection = document.getElementById('progress-section');
            const resultDiv = document.getElementById('result');

            progressSection.style.display = 'block';
            statusDiv.className = 'alert alert-info';
            statusDiv.textContent = 'Uploading file...';
            progressBar.style.width = '0%';
            progressBar.textContent = '0%';
            resultDiv.innerHTML = '';

            fetch('{{ route("import.handle") }}', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('input[name="_token"]').value,
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            })
            .then(response => {
                if (!response.ok) {
                    return response.json().then(err => { throw err; });
                }
                return response.json();
            })
            .then(data => {
                statusDiv.textContent = 'File uploaded. Job is queued. Waiting for processing to start...';
                pollStatus(data.jobId);
            })
            .catch(error => {
                console.log('Error caught in frontend:', error); // Added for debugging
                statusDiv.className = 'alert alert-danger';
                let errorMessage = 'An error occurred.';
                if (error.errors && error.errors.catalog_file) {
                    errorMessage = error.errors.catalog_file.join(', ');
                } else if (error.message) {
                    errorMessage = error.message;
                }
                statusDiv.textContent = `Error: ${errorMessage}`;
            });
        });

        function pollStatus(jobId) {
            const statusDiv = document.getElementById('status');
            const progressBar = document.getElementById('progress-bar');
            const resultDiv = document.getElementById('result');

            const interval = setInterval(function () {
                fetch(`/import-status/${jobId}`)
                    .then(response => response.json())
                    .then(data => {
                        let progress = data.progress || 0;
                        progressBar.style.width = progress + '%';
                        progressBar.textContent = progress + '%';
                        statusDiv.textContent = `Status: ${data.status}`;

                        if (data.status === 'completed' || data.status === 'failed') {
                            clearInterval(interval);

                            if (data.status === 'completed') {
                                statusDiv.className = 'alert alert-success';
                                statusDiv.textContent = 'Import Complete!';
                                let resultHTML = `
                                    <p>New rows imported: ${data.imported} rows.</p>
                                    <p>Skipped (duplicate): ${data.duplicates || 0} rows.</p>
                                    <p>Skipped (error): ${data.skipped} rows.</p>
                                `;

                                if (data.skipped_rows && data.skipped_rows.length > 0) {
                                    resultHTML += `<h6>Skipped row numbers (errors):</h6><div class="alert alert-warning" style="max-height: 200px; overflow-y: auto;"><small>${data.skipped_rows.join(', ')}</small></div>`;
                                }

                                resultDiv.innerHTML = resultHTML;
                            } else {
                                statusDiv.className = 'alert alert-danger';
                                statusDiv.textContent = 'Import Failed!';
                                resultDiv.innerHTML = `<p>Error: ${data.message || 'An unknown error occurred.'}</p>`;
                            }
                        }
                    })
                    .catch(error => {
                        clearInterval(interval);
                        statusDiv.className = 'alert alert-danger';
                        statusDiv.textContent = 'Error checking status.';
                        console.error('Error:', error);
                    });
            }, 2000); // Poll every 2 seconds
        }
    </script>
</body>
</html>
