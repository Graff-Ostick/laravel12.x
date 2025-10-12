<?php

namespace App\Imports;

use App\Models\Category;
use App\Models\Product;
use Maatwebsite\Excel\Concerns\ToModel;
use Maatwebsite\Excel\Concerns\WithBatchInserts;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use Maatwebsite\Excel\Concerns\WithUpserts;
use Illuminate\Support\Facades\Log;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Events\BeforeImport;

class ProductsImport implements ToModel, WithHeadingRow, WithChunkReading, WithBatchInserts, WithUpserts, WithEvents
{
    private int $importedCount = 0;
    private int $skippedCount = 0;
    private int $updatedCount = 0;
    private $existingSkus;

    public function registerEvents(): array
    {
        return [
            BeforeImport::class => function(BeforeImport $event) {
                $this->existingSkus = Product::pluck('sku')->flip();
            }
        ];
    }

    /**
     * @return string|array
     */
    public function uniqueBy()
    {
        return 'sku';
    }

    // --- Data Profile / Validator Methods ---

    private function looksLikeSku($value): bool
    {
        if (!is_string($value) && !is_numeric($value)) return false;
        $value = (string) $value;
        // SKU is alphanumeric, hyphens, slashes, no spaces, between 5 and 25 chars.
        // It should contain at least one digit, or be a mix of letters and numbers.
        // Purely alphabetic strings are less likely to be SKUs and more likely brand names.
        $isAlphanumeric = preg_match('/^[a-zA-Z0-9\/-]+$/', $value);
        $hasDigit = preg_match('/\d/', $value);
        $hasLetter = preg_match('/[a-zA-Z]/', $value);

        $isValidLength = strlen($value) >= 5 && strlen($value) <= 25;

        // Require alphanumeric, and either has a digit, or has both letters and numbers.
        // This helps exclude purely alphabetic brand names.
        return $isAlphanumeric && $isValidLength && ($hasDigit || ($hasLetter && $hasDigit));
    }

    private function looksLikePrice($value): bool
    {
        if (!is_string($value) && !is_numeric($value)) return false;
        $value = (string) $value;
        // Clean price string: remove spaces, replace comma with dot
        $cleanedValue = str_replace([' ', ','], ['', '.'], $value);
        // Price is numeric, can be float, and likely greater than 0.
        return is_numeric($cleanedValue) && (float)$cleanedValue > 0;
    }

    private function looksLikeBrand($value): bool
    {
        if (!is_string($value) || empty(trim($value))) {
            return false;
        }

        // Rule 1: Word count must be low
        if (str_word_count($value) > 3) {
            return false;
        }

        // Rule 2: Should not contain digits
        if (preg_match('/\d/', $value)) {
            return false;
        }

        // Rule 3: It should have at least one letter.
        if (!preg_match('/[a-zA-Zа-яА-Я]/u', $value)) {
            return false;
        }

        return true;
    }

    private function findDataByProfile(array $rowValues, callable $profile, array &$usedIndices): ?array // Returns [value, index]
    {
        foreach ($rowValues as $index => $value) {
            if (in_array($index, $usedIndices)) continue;
            if ($profile($value)) {
                return [(string) $value, $index];
            }
        }
        return null;
    }

    /**
     * @return string|array
     */
    public function model(array $row): ?Product
    {
        // --- Data Extraction from Headers ---
        $expectedSku = $row['kod_modeli_artikul_proizvoditela'] ?? null;
        $expectedPrice = $row['cena_rozn_grn'] ?? null;
        $expectedName = $row['naimenovanie_tovara'] ?? null;
        $expectedBrand = $row['proizvoditel'] ?? null;
        $categoryName = $row['kategoriia_tovara'] ?? 'Uncategorized';
        $warranty = $row['garantiia'] ?? '';
        $availability = $row['nalicie'] ?? '';

        // --- "Trust, but Verify" using Headers ---
        $isStructureValid = $this->looksLikeSku($expectedSku) && $this->looksLikePrice($expectedPrice);

        $sku = null;
        $price = null;
        $name = null;
        $brand = null;
        $description = $row['opisanie_tovara'] ?? ''; // Keep original description if possible

        if ($isStructureValid) {
            // --- Fast Path (Structure is as expected) ---
            $sku = $expectedSku;
            $price = $expectedPrice;
            $name = $expectedName;
            $brand = $expectedBrand;
        } else {
            // --- Slow Path (Anomaly Detected - Use Heuristics) ---
            Log::info('Header mismatch, running heuristic analysis for row: ' . json_encode($row));
            $rowValues = array_values($row);
            $usedIndices = [];

            // 1. Find SKU (most reliable)
            $foundSku = $this->findDataByProfile($rowValues, [$this, 'looksLikeSku'], $usedIndices);
            if ($foundSku) {
                $sku = $foundSku[0];
                $usedIndices[] = $foundSku[1];
            }

            // 2. Find Price (very reliable)
            $foundPrice = $this->findDataByProfile($rowValues, [$this, 'looksLikePrice'], $usedIndices);
            if ($foundPrice) {
                $price = $foundPrice[0];
                $usedIndices[] = $foundPrice[1];
            }

            // 3. Find Description (longest remaining string)
            $longestString = '';
            $longestStringIndex = -1;
            foreach ($rowValues as $index => $value) {
                if (!in_array($index, $usedIndices) && is_string($value) && strlen($value) > strlen($longestString)) {
                    $longestString = $value;
                    $longestStringIndex = $index;
                }
            }
            if ($longestStringIndex !== -1) {
                $description = $longestString;
                $usedIndices[] = $longestStringIndex;
            }

            // 4. Find Name/Brand pair
            $remaining_values = [];
            foreach ($rowValues as $index => $value) {
                if (!in_array($index, $usedIndices) && is_string($value) && !empty(trim($value))) {
                    $remaining_values[$index] = $value;
                }
            }

            $found_pair = false;
            if (count($remaining_values) >= 2) {
                foreach ($remaining_values as $name_index => $potential_name) {
                    foreach ($remaining_values as $brand_index => $potential_brand) {
                        if ($name_index === $brand_index) continue;

                        // Use the new profiler to validate the potential brand
                        if ($this->looksLikeBrand($potential_brand) && strpos($potential_name, $potential_brand) !== false) {
                            $name = $potential_name;
                            $brand = $potential_brand;
                            $usedIndices[] = $name_index;
                            $usedIndices[] = $brand_index;
                            $found_pair = true;
                            break 2; // Exit both loops
                        }
                    }
                }
            }

            // Fallback if pair not found
            if (!$found_pair && count($remaining_values) > 0) {
                // Sort by string length descending
                uasort($remaining_values, fn($a, $b) => strlen($b) <=> strlen($a));

                $name = array_shift($remaining_values); // Longest is name

                // The "best candidate" is the next longest string.
                if (!empty($remaining_values)) {
                    $brand = array_shift($remaining_values);
                } else {
                    // If no second string is available, duplicate the name to the brand
                    // to prevent a null error.
                    $brand = $name;
                }
            }
        }

        // --- Final Validation & Model Creation ---
        if (empty($sku) || empty($price)) {
            Log::warning('Skipped row due to missing SKU or Price: ' . json_encode($row));
            $this->skippedCount++;
            return null;
        }

        if (isset($this->existingSkus[$sku])) {
            $this->updatedCount++;
        } else {
            $this->importedCount++;
            $this->existingSkus[$sku] = true; // Add to set to handle duplicates within the file
        }

        try {
            $category = Category::firstOrCreate(['name' => $categoryName]);

            return new Product([
                'category_id'  => $category->id,
                'brand'        => $brand,
                'name'         => $name,
                'sku'          => $sku,
                'description'  => $description,
                'price'        => (float)str_replace([' ', ','], ['.', '.'], (string)$price),
                'warranty'     => $warranty,
                'availability' => $availability,
            ]);
        } catch (\Throwable $e) {
            Log::error('Error processing row: ' . json_encode($row) . ' - ' . $e->getMessage());
            $this->skippedCount++;
            return null;
        }
    }

    public function getImportedCount(): int
    {
        return $this->importedCount;
    }

    public function getSkippedCount(): int
    {
        return $this->skippedCount;
    }

    public function getUpdatedCount(): int
    {
        return $this->updatedCount;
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
