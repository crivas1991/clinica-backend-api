<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\Specialty;
use Illuminate\Database\Seeder;

/**
 * Initial service catalog, taken from the clinic's "Servicios realizados" report (2000–2026).
 *
 * The price is a REFERENCE: the average charged per service (amount / services performed),
 * rounded to cents. Each patient is charged according to their case, so the amount registered
 * for a patient can be higher or lower.
 *
 * Idempotent and respectful of later edits: a service that already exists (same name) is left
 * as the admin configured it. Codes are assigned by the database (1000, 1001…) in this order.
 */
class ServiceSeeder extends Seeder
{
    private const DENTISTRY = 'Odontología';

    private const ORTHODONTICS = 'Ortodoncia';

    /**
     * @var list<array{0: string, 1: string, 2: string}> name, specialty, reference price (USD)
     */
    private const SERVICES = [
        ['Prótesis Removible Metálica', self::DENTISTRY, '207.50'],
        ['Prótesis Removible Flex', self::DENTISTRY, '279.12'],
        ['Prótesis Completa', self::DENTISTRY, '183.15'],
        ['Férula', self::DENTISTRY, '90.25'],
        ['Reparación de Prótesis', self::DENTISTRY, '33.38'],
        ['Mantenedor de Espacio', self::DENTISTRY, '60.67'],
        ['Pulpotomía', self::DENTISTRY, '36.15'],
        ['Pulpectomía', self::DENTISTRY, '35.00'],
        ['Pin de Fibra de Vidrio', self::DENTISTRY, '57.70'],
        ['Pin Metálico', self::DENTISTRY, '53.00'],
        ['Pin Colado', self::DENTISTRY, '5.00'],
        ['Extracción Simple', self::DENTISTRY, '25.12'],
        ['Cirugía Simple', self::DENTISTRY, '50.92'],
        ['Cirugía Complicada', self::DENTISTRY, '161.28'],
        ['Cirugía de Tejidos Blandos', self::DENTISTRY, '54.47'],
        ['Exfoliación', self::DENTISTRY, '12.16'],
        ['Operculectomía', self::DENTISTRY, '18.64'],
        ['Recubrimiento Pulpar (2 citas)', self::DENTISTRY, '23.00'],
        ['Retiro de Brackets + Limpieza', self::ORTHODONTICS, '42.61'],
        ['Consulta Dental', self::DENTISTRY, '6.15'],
        ['Ferulización de Dientes', self::DENTISTRY, '40.00'],
        ['Endodoncia Monorradicular', self::DENTISTRY, '111.95'],
        ['Endodoncia Multirradicular', self::DENTISTRY, '147.87'],
        ['Obturación de Resina', self::DENTISTRY, '32.70'],
        ['Reconstrucción de Plata', self::DENTISTRY, '58.75'],
        ['Profilaxis Adulto', self::DENTISTRY, '23.02'],
        ['Profilaxis Niños', self::DENTISTRY, '12.33'],
        ['Blanqueamiento Clínico', self::DENTISTRY, '156.28'],
        ['Blanqueamiento Casero', self::DENTISTRY, '120.00'],
        ['Blanqueamiento Intraconducto', self::DENTISTRY, '82.08'],
        ['Corona de Metal', self::DENTISTRY, '80.43'],
        ['Corona Mixta', self::DENTISTRY, '136.07'],
        ['Corona de Porcelana', self::DENTISTRY, '143.44'],
        ['Corona de Cerómero', self::DENTISTRY, '160.37'],
        ['Incrustación', self::DENTISTRY, '120.80'],
        ['Corona de Circonio', self::DENTISTRY, '713.68'],
        ['Prótesis Fija', self::DENTISTRY, '434.91'],
        ['Prótesis Removible Whipla', self::DENTISTRY, '174.50'],
        ['Retiro de Puntos', self::DENTISTRY, '7.92'],
        ['Radiografía', self::DENTISTRY, '10.54'],
        ['Carillas', self::DENTISTRY, '896.67'],
        ['Laminados', self::DENTISTRY, '101.25'],
        ['Gingivectomía', self::DENTISTRY, '25.00'],
        ['Provisional Whipla', self::DENTISTRY, '86.91'],
        ['Curetaje', self::DENTISTRY, '18.75'],
        ['Radiografía Periapical', self::DENTISTRY, '12.14'],
        ['Prótesis Removible con Ganchos Colados', self::DENTISTRY, '195.83'],
        ['Sellantes de Fosas y Fisuras', self::DENTISTRY, '25.06'],
        ['Detartraje', self::DENTISTRY, '22.50'],
        ['Reconstrucción de Resina', self::DENTISTRY, '42.46'],
        ['Dolo como Recubrimiento Pulpar', self::DENTISTRY, '26.00'],
        ['Cementación de Prótesis', self::DENTISTRY, '28.73'],
        ['Control de Ortodoncia', self::ORTHODONTICS, '46.75'],
    ];

    public function run(): void
    {
        $specialties = Specialty::query()->pluck('id', 'name');

        foreach (self::SERVICES as [$name, $specialty, $price]) {
            if (! isset($specialties[$specialty])) {
                $this->command?->warn("Specialty \"{$specialty}\" not found: run SpecialtySeeder first. \"{$name}\" is created without specialty.");
            }

            Service::query()->firstOrCreate(
                ['name' => $name],
                [
                    'specialty_id' => $specialties[$specialty] ?? null,
                    'price' => $price,
                    'duration_minutes' => 30,
                    'is_active' => true,
                ],
            );
        }
    }
}
