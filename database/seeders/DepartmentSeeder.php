<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ReadsCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * The 14 departments of El Salvador with their Hacienda code (CAT-012).
 * Idempotent: safe to run several times.
 */
class DepartmentSeeder extends Seeder
{
    use ReadsCsv;

    public function run(): void
    {
        $now = now();

        $rows = array_map(fn (array $row) => [
            'code' => $row['code'],
            'name' => $row['name'],
            'created_at' => $now,
            'updated_at' => $now,
        ], $this->readCsv('departments.csv'));

        DB::table('departments')->upsert($rows, ['code'], ['name', 'updated_at']);

        $this->command?->info(count($rows).' departments seeded.');
    }
}
