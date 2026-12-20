<?php

namespace Database\Seeders;

use App\Models\ReferralSource;
use Illuminate\Database\Seeder;

/**
 * "¿Cómo se enteró de nosotros?" options chosen by the clinic. "Referencia Familiar" is
 * pre-selected in new patient records; "Otros" asks for a detail. Idempotent and respectful of
 * later edits.
 */
class ReferralSourceSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: bool, 2: bool}> name, is_default, requires_detail
     */
    private const SOURCES = [
        ['Internet', false, false],
        ['Referencia Familiar', true, false],
        ['Redes Sociales', false, false],
        ['Doctor particular', false, false],
        ['Radio', false, false],
        ['Publicidad', false, false],
        ['Otros', false, true],
    ];

    public function run(): void
    {
        foreach (self::SOURCES as $index => [$name, $isDefault, $requiresDetail]) {
            ReferralSource::query()->firstOrCreate(
                ['name' => $name],
                ['sort_order' => $index + 1, 'is_default' => $isDefault, 'requires_detail' => $requiresDetail, 'is_active' => true],
            );
        }
    }
}
