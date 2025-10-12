<?php

namespace App\Jobs;

use App\Imports\ProductsImport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ProcessCatalogImport implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected string $path;
    protected string $importId;

    /**
     * Create a new job instance.
     */
    public function __construct(string $path, string $importId)
    {
        $this->path = $path;
        $this->importId = $importId;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        Cache::put('import_job_' . $this->importId, ['status' => 'processing', 'progress' => 0, 'imported' => 0, 'skipped' => 0], now()->addHour());

        try {
            $import = new ProductsImport();
            Excel::import($import, $this->path);

            $importedCount = $import->getImportedCount();
            $skippedCount = $import->getSkippedCount();
            $duplicateCount = $import->getDuplicateCount();
            $skippedRowNumbers = $import->getSkippedRowNumbers();

            Log::info("Catalog import [{$this->importId}] successful. Imported: {$importedCount}, Skipped (Error): {$skippedCount}, Skipped (Duplicate): {$duplicateCount}");

            Cache::put('import_job_' . $this->importId, [
                'status' => 'completed',
                'progress' => 100,
                'imported' => $importedCount,
                'skipped' => $skippedCount,
                'duplicates' => $duplicateCount,
                'skipped_rows' => $skippedRowNumbers,
            ], now()->addHour());

        } catch (\Throwable $e) {
            $errorMessage = $e->getMessage();
            $sqlPosition = strpos($errorMessage, 'SQL:');

            if ($sqlPosition !== false) {
                // Truncate the SQL part of the message to 500 chars for readability
                $truncatedSql = mb_substr($errorMessage, $sqlPosition, 800);
                $errorMessage = mb_substr($errorMessage, 0, $sqlPosition) . $truncatedSql . '... [SQL Truncated]';
            }

            Log::error("Catalog import [{$this->importId}] failed: " . $errorMessage);

            Cache::put('import_job_' . $this->importId, [
                'status' => 'failed',
                'message' => $errorMessage,
            ], now()->addHour());

            $this->fail($e);
        } finally {
            Storage::delete($this->path);
        }
    }
}
