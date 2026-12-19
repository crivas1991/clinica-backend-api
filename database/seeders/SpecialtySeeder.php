<?php

namespace Database\Seeders;

use App\Models\Specialty;
use Illuminate\Database\Seeder;

/**
 * Initial specialties (proposal, annex A.2). The first seven are the "primary care doctor" fields
 * of the patient record. Idempotent and respectful of later edits: an existing specialty is left
 * as the admin configured it.
 */
class SpecialtySeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: bool}> name, is_primary_care (sort order = position)
     */
    private const SPECIALTIES = [
        ['Medicina General', true],
        ['Ginecología', true],
        ['Pediatría', true],
        ['Odontología', true],
        ['Fisioterapia', true],
        ['Ortopedia', true],
        ['Medicina Interna', true],
        ['Ortodoncia', false],
        ['Ultrasonografía', false],
    ];

    public function run(): void
    {
        foreach (self::SPECIALTIES as $index => [$name, $isPrimaryCare]) {
            Specialty::query()->firstOrCreate(
                ['name' => $name],
                ['is_primary_care' => $isPrimaryCare, 'sort_order' => $index + 1, 'is_active' => true],
            );
        }
    }
}
