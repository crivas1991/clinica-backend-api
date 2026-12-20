<?php

use App\Models\DocumentType;
use App\Models\Insurer;
use App\Models\ReferralSource;
use App\Models\Specialty;
use Database\Seeders\DocumentTypeSeeder;
use Database\Seeders\InsurerSeeder;
use Database\Seeders\ReferralSourceSeeder;
use Database\Seeders\RoleSeeder;

/*
 * Small catalogs used by the patient form: document types, insurers and referral sources.
 */

beforeEach(function () {
    $this->seed(RoleSeeder::class);
});

// ---- Seeders -------------------------------------------------------------------------------

it('seeds the three catalogs idempotently, keeping admin edits', function () {
    $seed = fn () => $this->seed([DocumentTypeSeeder::class, InsurerSeeder::class, ReferralSourceSeeder::class]);
    $seed();
    ReferralSource::query()->where('name', 'Radio')->update(['is_active' => false]);
    $seed();

    expect(DocumentType::query()->pluck('code')->all())->toBe(['DUI', 'PAS', 'CRE', 'OTR'])
        ->and(Insurer::query()->count())->toBe(9)
        ->and(Insurer::query()->orderByDesc('sort_order')->value('name'))->toBe('Otra')
        ->and(ReferralSource::query()->orderBy('sort_order')->pluck('name')->all())
        ->toBe(['Internet', 'Referencia Familiar', 'Redes Sociales', 'Doctor particular', 'Radio', 'Publicidad', 'Otros'])
        ->and(ReferralSource::query()->where('is_default', true)->pluck('name')->all())->toBe(['Referencia Familiar'])
        ->and(ReferralSource::query()->where('requires_detail', true)->pluck('name')->all())->toBe(['Otros'])
        ->and(ReferralSource::query()->where('name', 'Radio')->value('is_active'))->toBeFalse();
});

it('validates document numbers with the seeded formats', function () {
    $this->seed(DocumentTypeSeeder::class);
    $dui = DocumentType::query()->where('code', 'DUI')->sole();
    $other = DocumentType::query()->where('code', 'OTR')->sole();

    expect($dui->accepts('01234567-8'))->toBeTrue()
        ->and($dui->accepts('012345678'))->toBeFalse()
        ->and($dui->accepts('0123456-78'))->toBeFalse()
        ->and($other->accepts('cualquier cosa'))->toBeTrue();
});

// ---- Read ----------------------------------------------------------------------------------

it('returns every patient form catalog in one request', function () {
    $this->seed([DocumentTypeSeeder::class, InsurerSeeder::class, ReferralSourceSeeder::class]);
    Insurer::query()->where('name', 'Otra')->update(['is_active' => false]);
    Specialty::factory()->primaryCare()->create(['name' => 'Pediatría', 'sort_order' => 2]);
    Specialty::factory()->primaryCare()->create(['name' => 'Medicina General', 'sort_order' => 1]);
    Specialty::factory()->create(['name' => 'Ortodoncia']);

    $this->withToken(tokenForRole('recepcion'))->getJson('/api/v1/catalog-options')
        ->assertOk()
        ->assertJsonCount(4, 'data.document_types')
        ->assertJsonPath('data.document_types.0.format_example', '01234567-8')
        ->assertJsonCount(8, 'data.insurers')
        ->assertJsonCount(7, 'data.referral_sources')
        ->assertJsonPath('data.referral_sources.1.is_default', true)
        ->assertJsonCount(2, 'data.primary_care_specialties')
        ->assertJsonPath('data.primary_care_specialties.0.name', 'Medicina General');
});

it('lists each catalog with search and status for any authenticated user', function (string $url, string $model, string $search) {
    $model::factory()->create(['name' => 'Alfa '.$search, 'sort_order' => 1]);
    $model::factory()->inactive()->create(['name' => 'Beta', 'sort_order' => 2]);
    $token = tokenForRole('medico');

    $this->withToken($token)->getJson($url)->assertOk()->assertJsonCount(2, 'data')->assertJsonPath('data.0.name', 'Alfa '.$search);
    $this->withToken($token)->getJson("{$url}?q=".strtolower($search))->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("{$url}?status=inactive")->assertJsonCount(1, 'data');
    $this->withToken($token)->getJson("{$url}/options")->assertJsonCount(1, 'data');
})->with([
    'document types' => ['/api/v1/document-types', DocumentType::class, 'Licencia'],
    'insurers' => ['/api/v1/insurers', Insurer::class, 'Seguros'],
    'referral sources' => ['/api/v1/referral-sources', ReferralSource::class, 'TikTok'],
]);

it('requires authentication to read', function (string $url) {
    $this->getJson($url)->assertUnauthorized();
})->with(['/api/v1/catalog-options', '/api/v1/document-types', '/api/v1/insurers', '/api/v1/referral-sources']);

// ---- Write ---------------------------------------------------------------------------------

it('rejects changes without catalogs.manage', function (string $url, string $model, array $payload) {
    $item = $model::factory()->create();
    $token = tokenForRole('recepcion');

    $this->withToken($token)->postJson($url, $payload)->assertForbidden();
    $this->withToken($token)->putJson("{$url}/{$item->id}", [...$payload, 'is_active' => false])->assertForbidden();
})->with([
    'document types' => ['/api/v1/document-types', DocumentType::class, ['code' => 'NIT', 'name' => 'NIT', 'sort_order' => 5]],
    'insurers' => ['/api/v1/insurers', Insurer::class, ['name' => 'Nueva', 'sort_order' => 5]],
    'referral sources' => ['/api/v1/referral-sources', ReferralSource::class, ['name' => 'TikTok', 'sort_order' => 5, 'is_default' => false, 'requires_detail' => false]],
]);

it('creates and updates a document type with its format', function () {
    $token = tokenForRole('admin');

    $id = $this->withToken($token)->postJson('/api/v1/document-types', [
        'code' => ' nit ', 'name' => 'NIT', 'format' => '^\d{4}-\d{6}-\d{3}-\d$', 'format_example' => '0614-010190-101-1', 'sort_order' => 5,
    ])->assertCreated()->assertJsonPath('data.code', 'NIT')->json('data.id');

    $this->withToken($token)->putJson("/api/v1/document-types/{$id}", [
        'code' => 'NIT', 'name' => 'NIT', 'format' => null, 'format_example' => null, 'sort_order' => 6, 'is_active' => false,
    ])->assertOk()->assertJsonPath('data.format', null)->assertJsonPath('data.is_active', false);
});

it('validates the document type', function (array $payload, string $field) {
    DocumentType::factory()->create(['code' => 'DUI', 'name' => 'DUI']);

    $this->withToken(tokenForRole('admin'))->postJson('/api/v1/document-types', [...['code' => 'NIT', 'name' => 'NIT', 'sort_order' => 1], ...$payload])
        ->assertUnprocessable()
        ->assertJsonValidationErrors($field);
})->with([
    'duplicate code' => [['code' => 'dui'], 'code'],
    'duplicate name' => [['name' => 'dui'], 'name'],
    'code with spaces' => [['code' => 'N I T'], 'code'],
    'broken pattern' => [['format' => '^(\d{8}$'], 'format'],
    'example not matching' => [['format' => '^\d{8}-\d$', 'format_example' => '1234'], 'format_example'],
]);

it('creates and updates an insurer', function () {
    $token = tokenForRole('admin');

    $id = $this->withToken($token)->postJson('/api/v1/insurers', ['name' => '  Seguros   Nuevos ', 'phone' => '2222-0000', 'sort_order' => 3])
        ->assertCreated()->assertJsonPath('data.name', 'Seguros Nuevos')->json('data.id');

    $this->withToken($token)->putJson("/api/v1/insurers/{$id}", ['name' => 'Seguros Nuevos', 'phone' => null, 'sort_order' => 4, 'is_active' => false])
        ->assertOk()->assertJsonPath('data.phone', null)->assertJsonPath('data.is_active', false);

    $this->withToken($token)->postJson('/api/v1/insurers', ['name' => 'SEGUROS NUEVOS', 'sort_order' => 1])->assertJsonValidationErrors('name');
    $this->withToken($token)->postJson('/api/v1/insurers', ['name' => 'Otra más', 'phone' => '<b>', 'sort_order' => 1])->assertJsonValidationErrors('phone');
});

it('creates and updates a referral source', function () {
    $token = tokenForRole('admin');

    $id = $this->withToken($token)->postJson('/api/v1/referral-sources', ['name' => 'TikTok', 'sort_order' => 8, 'is_default' => false, 'requires_detail' => false])
        ->assertCreated()->assertJsonPath('data.is_default', false)->json('data.id');

    $this->withToken($token)->putJson("/api/v1/referral-sources/{$id}", ['name' => 'TikTok', 'sort_order' => 8, 'is_default' => true, 'requires_detail' => true, 'is_active' => true])
        ->assertOk()->assertJsonPath('data.is_default', true)->assertJsonPath('data.requires_detail', true);

    $this->withToken($token)->postJson('/api/v1/referral-sources', ['name' => 'tiktok', 'sort_order' => 1, 'is_default' => false, 'requires_detail' => false])
        ->assertJsonValidationErrors('name');
    $this->withToken($token)->postJson('/api/v1/referral-sources', ['name' => 'X', 'sort_order' => 1])
        ->assertJsonValidationErrors(['name', 'is_default', 'requires_detail']);
});
