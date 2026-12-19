<?php

namespace Database\Seeders;

use App\Enums\RoomIcon;
use App\Models\Branch;
use App\Models\Room;
use App\Models\Specialty;
use Illuminate\Database\Seeder;

/**
 * Example rooms of the example branch (proposal, annex A.7). Development only. Idempotent.
 */
class RoomSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: RoomIcon}> name, specialty, icon
     */
    private const ROOMS = [
        ['Dental 1', 'Odontología', RoomIcon::Tooth],
        ['Dental 2', 'Odontología', RoomIcon::Tooth],
        ['Cardiología', 'Medicina Interna', RoomIcon::Heart],
        ['Ultrasonografía', 'Ultrasonografía', RoomIcon::Ultrasound],
    ];

    public function run(): void
    {
        if (app()->isProduction()) {
            return;
        }

        $branchId = Branch::query()->where('code', 'CEN')->value('id');
        if (! $branchId) {
            $this->command?->warn('Example branch "CEN" not found: run BranchSeeder first.');

            return;
        }

        foreach (self::ROOMS as $index => [$name, $specialty, $icon]) {
            Room::query()->firstOrCreate(
                ['branch_id' => $branchId, 'name' => $name],
                [
                    'specialty_id' => Specialty::query()->where('name', $specialty)->value('id'),
                    'icon' => $icon,
                    'sort_order' => $index + 1,
                    'is_active' => true,
                ],
            );
        }
    }
}
