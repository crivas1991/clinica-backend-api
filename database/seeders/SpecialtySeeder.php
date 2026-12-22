<?php

namespace Database\Seeders;

use App\Models\Specialty;
use Illuminate\Database\Seeder;

/**
 * Initial specialties (proposal, annex A.2). The clinic starts as a dental clinic (decision
 * 21-12-2026): only Odontología is a "primary care doctor" field of the patient record; the
 * others can be enabled later in Configuración → Pacientes. Idempotent and respectful of later edits: an existing specialty is left
 * as the admin configured it.
 */
class SpecialtySeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: bool}> name, is_primary_care (sort order = position)
     */
    private const SPECIALTIES = [
        ['Medicina General', false],
        ['Ginecología', false],
        ['Pediatría', false],
        ['Odontología', true],
        ['Fisioterapia', false],
        ['Ortopedia', false],
        ['Medicina Interna', false],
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
