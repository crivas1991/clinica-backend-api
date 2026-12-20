<?php

namespace Database\Seeders;

use App\Models\DocumentType;
use Illuminate\Database\Seeder;

/**
 * Initial document types (proposal, annex A.4b). Idempotent and respectful of later edits.
 */
class DocumentTypeSeeder extends Seeder
{
    /**
     * @var list<array{0: string, 1: string, 2: ?string, 3: ?string}> code, name, format, example
     */
    private const TYPES = [
        ['DUI', 'DUI', '^\d{8}-\d$', '01234567-8'],
        ['PAS', 'Pasaporte', '^[A-Z0-9]{5,20}$', 'A1234567'],
        ['CRE', 'Carné de residente', '^[A-Z0-9-]{5,20}$', null],
        ['OTR', 'Otro', null, null],
    ];

    public function run(): void
    {
        foreach (self::TYPES as $index => [$code, $name, $format, $example]) {
            DocumentType::query()->firstOrCreate(
                ['code' => $code],
                ['name' => $name, 'format' => $format, 'format_example' => $example, 'sort_order' => $index + 1, 'is_active' => true],
            );
        }
    }
}
