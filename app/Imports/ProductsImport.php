<?php

declare(strict_types=1);

namespace App\Imports;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\RemembersRowNumber;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeImport;

class ProductsImport implements ToModel, WithChunkReading, WithBatchInserts, WithEvents
{
    use RemembersRowNumber;

    private int $importedCount = 0;
    private int $skippedCount = 0;
    private int $duplicateCount = 0;
    private array $skippedRowNumbers = [];
    private ?Collection $existingSkus = null;

    // --- Stateful properties for dynamic column mapping ---
    private ?array $columnMap = null;
    private ?int $referenceColumnIndex = null; // This will hold the index for the SKU column

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function (BeforeImport $event) {
                $this->existingSkus = Product::pluck('sku')->flip();
            }
        ];
    }

    public function model(array $row): ?Product
    {
        $rowValues = array_values($row);

        if ($this->columnMap === null) {
            $this->initializeColumnMap($rowValues);
            if ($this->columnMap === null) {
                $this->skipRow($row, 'Could not initialize column map.');
                return null;
            }
        }

        $currentMap = $this->handleShiftDetection($rowValues);
        if ($currentMap === null) {
            $this->skipRow($row, 'Shift detection failed and could not recover.');
            return null;
        }

        $productData = $this->extractDataFromRow($rowValues, $currentMap);

        if (empty($productData->sku) || empty($productData->price) || empty($productData->name)) {
            $this->skipRow((array)$productData, 'Missing required fields (SKU, Price, or Name).');
            return null;
        }

        if ($this->existingSkus->has($productData->sku)) {
            $this->duplicateCount++;
            Log::info('Skipped row #' . $this->getRowNumber() . ' due to duplicate SKU: ' . $productData->sku);
            return null;
        }

        try {
            $this->importedCount++;
            $this->existingSkus->put($productData->sku, true);

            return $this->createProductFromData($productData);
        } catch (\Throwable $e) {
            $this->skipRow((array)$productData, 'Error during product creation: ' . $e->getMessage());
            return null;
        }
    }

    // --- Data Profile / Validator Methods ---

    private function createProductFromData(object $data): Product
    {
        $category = Category::firstOrCreate(['name' => trim((string)$data->categoryName)]);

        return new Product([
            'category_id' => $category->id,
            'brand' => trim((string)$data->brand),
            'name' => trim((string)$data->name),
            'sku' => $data->sku,
            'description' => trim((string)$data->description),
            'price' => (float)str_replace([' ', ','], ['.', '.'], (string)$data->price),
            'warranty' => '',
            'availability' => '',
        ]);
    }

    private function looksLikeSku(mixed $value): bool
    {
        if (!is_string($value) && !is_numeric($value)) {
            return false;
        }

        $cleanedValue = preg_replace('/^[-_\s]+/', '', trim((string)$value));

        $isAlphanumeric = (bool)preg_match('/^[a-zA-Z0-9\/-]+$/', $cleanedValue);
        $hasDigit = (bool)preg_match('/\d/', $cleanedValue);
        $hasLetter = (bool)preg_match('/[a-zA-Z]/', $cleanedValue);
        $isValidLength = mb_strlen($cleanedValue) >= 5 && mb_strlen($cleanedValue) <= 25;

        return $isAlphanumeric && $isValidLength && ($hasDigit || ($hasLetter && $hasDigit));
    }

    private function looksLikePrice(mixed $value): bool
    {
        if (!is_string($value) && !is_numeric($value)) {
            return false;
        }
        $cleanedValue = str_replace([' ', ','], ['', '.'], (string)$value);
        return is_numeric($cleanedValue) && (float)$cleanedValue > 0;
    }

    private function looksLikeBrand(mixed $value): bool
    {
        if (!is_string($value) || empty(trim((string)$value))) {
            return false;
        }
        if (str_word_count($value) > 3) {
            return false;
        }
        if (preg_match('/\d/', $value)) {
            return false;
        }
        if (!preg_match('/[a-zA-Z]/', $value)) {
            return false;
        }
        if (preg_match('/[а-яА-Я]/u', $value)) {
            return false;
        }
        return true;
    }

    // --- Initialization & Shift Detection ---

    private function initializeColumnMap(array $rowValues): void
    {
        $usedIndices = [];
        $map = [];

        // 1. Find SKU and Price (strong patterns).
        $foundSku = $this->findDataByProfile($rowValues, [$this, 'looksLikeSku'], $usedIndices);
        if ($foundSku === null) {
            $this->columnMap = null;
            return;
        }
        $map['sku'] = $foundSku[1];
        $usedIndices[] = $foundSku[1];
        $this->referenceColumnIndex = $foundSku[1];

        $foundPrice = $this->findDataByProfile($rowValues, [$this, 'looksLikePrice'], $usedIndices);
        if ($foundPrice !== null) {
            $map['price'] = $foundPrice[1];
            $usedIndices[] = $foundPrice[1];
        }

        // 2. Find Description (longest string).
        $longestString = '';
        $longestStringIndex = -1;
        foreach ($rowValues as $index => $value) {
            if (!in_array($index, $usedIndices) && is_string($value) && mb_strlen($value) > mb_strlen($longestString)) {
                $longestString = $value;
                $longestStringIndex = $index;
            }
        }
        if ($longestStringIndex !== -1 && str_word_count($longestString) > 5) {
            $map['description'] = $longestStringIndex;
            $usedIndices[] = $longestStringIndex;
        }

        // 3. Score and find Brand and Name.
        $candidates = array_filter(
            $rowValues,
            fn ($index) => !in_array($index, $usedIndices) && is_string($rowValues[$index]) && !empty(trim((string)$rowValues[$index])),
            ARRAY_FILTER_USE_KEY
        );

        $brandCandidates = $this->findBrandCandidates($candidates);
        $bestBrand = $this->getBestBrandCandidate($brandCandidates);

        if ($bestBrand !== null) {
            $map['brand'] = $bestBrand['index'];
            unset($candidates[$map['brand']]);

            $nameIndex = $this->findNameCandidate($candidates, $bestBrand['value']);
            if ($nameIndex !== null) {
                $map['name'] = $nameIndex;
                unset($candidates[$nameIndex]);
            }
        }

        // 4. Find Category and a fallback for Name.
        uasort($candidates, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));

        if (!empty($candidates)) {
            $map['category'] = key($candidates);
        }

        if (!isset($map['name']) && !empty($candidates)) {
            $map['name'] = key($candidates);
            array_shift($candidates);
            if (!isset($map['brand']) && !empty($candidates)) {
                $map['brand'] = key($candidates);
            }
        }

        $this->columnMap = $map;
    }

    private function handleShiftDetection(array $rowValues): ?array
    {
        if ($this->looksLikeSku($rowValues[$this->referenceColumnIndex] ?? null)) {
            return $this->columnMap; // No shift
        }

        Log::info('Shift detected, attempting to correct.', ['row' => $this->getRowNumber()]);

        $potentialSku = $rowValues[$this->referenceColumnIndex + 1] ?? null;
        $firstValue = $rowValues[0] ?? null;

        if (($firstValue === null || trim((string)$firstValue) === '') && $this->looksLikeSku($potentialSku)) {
            Log::info('Confirmed right shift. Adjusting map for subsequent rows.', ['row' => $this->getRowNumber()]);
            $this->adjustColumnMapForShift();
            return $this->columnMap;
        }

        Log::warning('Unexpected shift pattern. Re-calibrating.', ['row' => $this->getRowNumber()]);
        $this->initializeColumnMap($rowValues);
        return $this->columnMap;
    }

    private function adjustColumnMapForShift(): void
    {
        foreach ($this->columnMap as &$index) {
            $index++;
        }
        $this->referenceColumnIndex++;
    }

    // --- Data Extraction ---

    private function extractDataFromRow(array $rowValues, array $map): object
    {
        return (object)[
            'sku' => isset($map['sku']) ? preg_replace('/^[-_\s]+/', '', trim((string)$rowValues[$map['sku']])) : null,
            'price' => isset($map['price']) ? $rowValues[$map['price']] : null,
            'name' => isset($map['name']) ? $rowValues[$map['name']] : null,
            'brand' => isset($map['brand']) ? $rowValues[$map['brand']] : null,
            'categoryName' => isset($map['category']) ? $rowValues[$map['category']] : 'Uncategorized',
            'description' => isset($map['description']) ? $rowValues[$map['description']] : '',
        ];
    }

    private function skipRow(array $rowData, string $reason): void
    {
        $this->skippedCount++;
        $this->skippedRowNumbers[] = $this->getRowNumber();
        Log::warning('Skipped row #' . $this->getRowNumber() . ': ' . $reason, $rowData);
    }

    // --- Candidate Finders for Initialization ---

    private function findDataByProfile(array $rowValues, callable $profile, array &$usedIndices): ?array
    {
        foreach ($rowValues as $index => $value) {
            if (in_array($index, $usedIndices)) {
                continue;
            }
            if ($profile($value)) {
                return [(string)$value, $index];
            }
        }
        return null;
    }

    private function findBrandCandidates(array $candidates): array
    {
        $brandCandidates = [];
        foreach ($candidates as $index => $value) {
            if ($this->looksLikeBrand($value)) {
                $score = 0;
                foreach ($candidates as $otherValue) {
                    if ($value !== $otherValue && stripos($otherValue, $value) !== false) {
                        $score++;
                    }
                }
                if ($score > 0) {
                    $brandCandidates[$index] = ['score' => $score, 'len' => mb_strlen($value), 'value' => $value];
                }
            }
        }
        return $brandCandidates;
    }

    private function getBestBrandCandidate(array $brandCandidates): ?array
    {
        if (empty($brandCandidates)) {
            return null;
        }
        uasort($brandCandidates, function ($a, $b) {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score']; // Higher score first
            }
            return $a['len'] <=> $b['len']; // Then shorter length first
        });
        $bestIndex = key($brandCandidates);
        return ['index' => $bestIndex, 'value' => $brandCandidates[$bestIndex]['value']];
    }

    private function findNameCandidate(array $candidates, string $brandValue): ?int
    {
        $nameIndex = null;
        $maxLength = -1;
        foreach ($candidates as $index => $value) {
            if (stripos($value, $brandValue) !== false) {
                if (mb_strlen($value) > $maxLength) {
                    $maxLength = mb_strlen($value);
                    $nameIndex = $index;
                }
            }
        }
        return $nameIndex;
    }

    // --- Getters for Stats ---

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getDuplicateCount(): int
    {
        return $this->duplicateCount;
    }

    public function getSkippedRowNumbers(): array
    {
        return $this->skippedRowNumbers;
    }

    public function chunkSize(): int
    {
        return 1000;
    }

    public function batchSize(): int
    {
        return 1000;
    }
}
