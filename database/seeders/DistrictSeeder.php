<?php

namespace Database\Seeders;

use Database\Seeders\Concerns\ReadsCsv;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * The 262 districts of El Salvador (formerly "municipios"), with the 2024 municipality they belong to.
 * Source: es.wikipedia.org/wiki/Anexo:Municipios_y_distritos_de_El_Salvador
 * Requires DepartmentSeeder. Idempotent.
 */
class DistrictSeeder extends Seeder
{
    use ReadsCsv;

    private const EXPECTED_TOTAL = 262;

    public function run(): void
    {
        $departments = DB::table('departments')->pluck('id', 'code');
        $now = now();

        $rows = array_map(function (array $row) use ($departments, $now) {
            $departmentId = $departments[$row['department_code']]
                ?? throw new RuntimeException("Department {$row['department_code']} not found; run DepartmentSeeder first.");

            return [
                'department_id' => $departmentId,
                'name' => $row['name'],
                'municipality' => $row['municipality'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }, $this->readCsv('districts.csv'));

        if (count($rows) !== self::EXPECTED_TOTAL) {
            throw new RuntimeException('districts.csv must have '.self::EXPECTED_TOTAL.' rows, found '.count($rows).'.');
        }

        DB::table('districts')->upsert($rows, ['department_id', 'name'], ['municipality', 'updated_at']);

        $this->command?->info(count($rows).' districts seeded.');
    }
}
