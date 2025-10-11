<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class MaxUploadSizeRule implements ValidationRule
{
    /**
     * Run the validation rule.
     *
     * @param  \Closure(string): \Illuminate\Translation\PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$value instanceof UploadedFile) {
            return;
        }

        $maxSize = $this->getPostMaxSize();

        if ($value->getSize() > $maxSize) {
            $fail('The :attribute exceeds the maximum server upload size of ' . $this->formatBytes($maxSize) . '.');
        }
    }

    /**
     * Get the server's post_max_size in bytes.
     *
     * @return int
     */
    protected function getPostMaxSize(): int
    {
        $postMaxSize = ini_get('post_max_size');
        $uploadMaxFilesize = ini_get('upload_max_filesize');

        $postMaxSizeBytes = $this->convertToBytes($postMaxSize);
        $uploadMaxFilesizeBytes = $this->convertToBytes($uploadMaxFilesize);

        return min($postMaxSizeBytes, $uploadMaxFilesizeBytes);
    }

    /**
     * Convert shorthand byte value to bytes.
     *
     * @param  string  $from
     * @return int
     */
    protected function convertToBytes(string $from): int
    {
        $number = substr($from, 0, -1);
        switch (strtoupper(substr($from, -1))) {
            case 'K':
                return $number * 1024;
            case 'M':
                return $number * 1048576;
            case 'G':
                return $number * 1073741824;
            default:
                return (int) $from;
        }
    }

    /**
     * Format bytes to a human-readable string.
     *
     * @param int $bytes
     * @return string
     */
    protected function formatBytes(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < 4) {
            $bytes /= 1024;
            $i++;
        }
        return round($bytes, 2) . ' ' . $units[$i];
    }
}
