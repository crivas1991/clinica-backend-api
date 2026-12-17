<?php

namespace Database\Seeders\Concerns;

use RuntimeException;

trait ReadsCsv
{
    /**
     * Reads a UTF-8 CSV from database/data and returns each row as an associative array,
     * using the first line as the header.
     *
     * @return list<array<string, string>>
     */
    protected function readCsv(string $file): array
    {
        $path = database_path("data/{$file}");

        if (! is_readable($path)) {
            throw new RuntimeException("Data file not found: {$path}");
        }

        $handle = fopen($path, 'r');
        $header = fgetcsv($handle, escape: '');
        $rows = [];

        while (($line = fgetcsv($handle, escape: '')) !== false) {
            if ($line === [null]) {
                continue; // blank line
            }
            $rows[] = array_combine($header, array_map('trim', $line));
        }

        fclose($handle);

        return $rows;
    }
}
