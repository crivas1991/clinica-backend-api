<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Requests\Catalogs\MedicationRequest;
use App\Models\Medication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Medication catalog (Catálogos → Medicamentos). Everyone reads it; the admin creates, corrects
 * and deactivates (decision 23-12-2026); a doctor may quick-register one from the receta.
 * Never deleted.
 */
class MedicationController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): JsonResponse
    {
        $page = Medication::query()->with('creator:id,name')
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('name')->orderBy('presentation')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return response()->json([
            'data' => $page->getCollection()->map(fn (Medication $medication) => $this->item($medication))->values(),
            'meta' => [
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
            ],
        ]);
    }

    /** Active medications for the receta, filtered by text (at most 30). */
    public function options(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? null;

        return response()->json(['data' => Medication::query()->active()->search($q)->orderBy('name')->orderBy('presentation')->limit(30)->get()
            ->map(fn (Medication $medication) => $this->item($medication))->values()]);
    }

    public function show(Medication $medication): JsonResponse
    {
        return response()->json(['data' => $this->item($medication->load('creator:id,name'))]);
    }

    public function store(MedicationRequest $request): JsonResponse
    {
        $medication = Medication::query()->create([...$request->validated(), 'is_active' => true, 'created_by' => $request->user()->id]);
        $this->log('catalog.created', $request, $medication);

        return response()->json(['data' => $this->item($medication->load('creator:id,name'))], 201);
    }

    public function update(MedicationRequest $request, Medication $medication): JsonResponse
    {
        $medication->update([...$request->validated(), 'updated_by' => $request->user()->id]);
        $this->log('catalog.updated', $request, $medication);

        return response()->json(['data' => $this->item($medication->load('creator:id,name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    private function item(Medication $medication): array
    {
        return [
            'id' => $medication->id,
            'name' => $medication->name,
            'presentation' => $medication->presentation,
            'display_name' => $medication->displayName(),
            'is_active' => $medication->is_active,
            'created_by' => $medication->relationLoaded('creator') ? $medication->creator?->name : null,
            'updated_at' => $medication->updated_at?->toIso8601String(),
        ];
    }

    private function log(string $event, Request $request, Medication $medication): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'medications', 'id' => $medication->id, 'is_active' => $medication->is_active,
        ]);
    }
}
