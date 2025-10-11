<?php

namespace App\Imports;

use App\Models\Category;
use App\Models\Product;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Concerns\WithUpserts;

class ProductsImport implements ToModel, WithStartRow, WithChunkReading, WithBatchInserts, WithUpserts
{
    private int $importedCount = 0;
    private int $skippedCount = 0;

    /**
     * @return string|array
     */
    public function uniqueBy()
    {
        return 'sku';
    }

    public function model(array $row): ?Product
    {
        $categoryName = $row[2] ?? 'Uncategorized';
        $sku = $row[5];

        // Skip if SKU is empty
        if (empty($sku)) {
            $this->skippedCount++;
            return null;
        }

        $category = Category::firstOrCreate(['name' => $categoryName]);

        $this->importedCount++;

        return new Product([
            'category_id'  => $category->id,
            'brand'        => $row[3] ?? '',
            'name'         => $row[4] ?? '',
            'sku'          => $sku,
            'description'  => $row[6] ?? '',
            'price'        => (float)($row[7] ?? 0),
            'warranty'     => $row[8] ?? '',
            'availability' => $row[9] ?? '',
        ]);
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function startRow(): int
    {
        return 2; // Skip the header row
    }

    public function chunkSize(): int
    {
        return 1000; // Process 1000 rows at a time
    }

    public function batchSize(): int
    {
        return 1000; // Insert 1000 records in a single query
    }
}
