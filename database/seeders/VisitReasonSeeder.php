<?php

namespace Database\Seeders;

use App\Models\VisitReason;
use Illuminate\Database\Seeder;

/**
 * Initial visit reasons (proposal, annex A.6). Only CONSULTA comes from the current system; the
 * others are proposals the clinic can edit or deactivate from the catalogs screen. Idempotent and
 * respectful of later edits.
 */
class VisitReasonSeeder extends Seeder
{
    private const REASONS = ['CONSULTA', 'PROCEDIMIENTO', 'CONTROL', 'EMERGENCIA'];

    public function run(): void
    {
        foreach (self::REASONS as $index => $name) {
            VisitReason::query()->firstOrCreate(['name' => $name], ['sort_order' => $index + 1, 'is_active' => true]);
        }
    }
}
