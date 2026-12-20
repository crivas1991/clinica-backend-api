<?php

namespace Database\Seeders;

use App\Models\Insurer;
use Illuminate\Database\Seeder;

/**
 * Initial insurers (proposal, annex A.5). "Otra" goes last. Idempotent and respectful of later
 * edits.
 */
class InsurerSeeder extends Seeder
{
    private const INSURERS = [
        'ASESUISA',
        'Seguros SISA',
        'Pan-American Life (PALIG)',
        'MAPFRE Seguros El Salvador',
        'Seguros del Pacífico',
        'Davivienda Seguros',
        'Seguros Azul',
        'Seguros Futuro',
        'Otra',
    ];

    public function run(): void
    {
        foreach (self::INSURERS as $index => $name) {
            Insurer::query()->firstOrCreate(['name' => $name], ['sort_order' => $index + 1, 'is_active' => true]);
        }
    }
}
