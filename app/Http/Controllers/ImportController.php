<?php

namespace App\Http\Controllers;

use App\Http\Requests\ImportRequest;
use App\Jobs\ProcessCatalogImport;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ImportController extends Controller
{
    /**
     * Show the file upload form.
     */
    public function showForm(): View
    {
        return view('import');
    }

    /**
     * Handle the file upload and dispatch the import job.
     */
    public function handleUpload(ImportRequest $request): JsonResponse
    {
        try {
            $path = $request->file('catalog_file')->store('imports');
            $importId = (string) Str::uuid();

            ProcessCatalogImport::dispatch($path, $importId);

            return response()->json(['jobId' => $importId]);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => $e->errors(),
            ], 422);
        }
    }

    /**
     * Check the status of an import job.
     */
    public function checkStatus(string $jobId): JsonResponse
    {
        $statusData = Cache::get('import_job_' . $jobId, [
            'status' => 'pending',
            'progress' => 0,
            'imported' => 0,
            'skipped' => 0,
        ]);

        return response()->json($statusData);
    }
}
