<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Requests\Catalogs\SpecialtyRequest;
use App\Http\Resources\SpecialtyResource;
use App\Models\Specialty;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Specialty catalog. Everyone may read it; only catalogs.manage may change it. Never deleted.
 */
class SpecialtyController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): AnonymousResourceCollection
    {
        $specialties = Specialty::query()
            ->withCount('doctors')
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return SpecialtyResource::collection($specialties);
    }

    /** Active specialties, in form order, for selects and the primary care doctor fields. */
    public function options(): AnonymousResourceCollection
    {
        return SpecialtyResource::collection(
            Specialty::query()->active()->orderBy('sort_order')->orderBy('name')->get(),
        );
    }

    public function show(Specialty $specialty): SpecialtyResource
    {
        return new SpecialtyResource($specialty->loadCount('doctors'));
    }

    public function store(SpecialtyRequest $request): JsonResponse
    {
        $specialty = Specialty::query()->create([...$request->validated(), 'is_active' => true]);
        $this->log('catalog.created', $request, $specialty);

        return (new SpecialtyResource($specialty->loadCount('doctors')))->response()->setStatusCode(201);
    }

    public function update(SpecialtyRequest $request, Specialty $specialty): SpecialtyResource
    {
        $specialty->update($request->validated());
        $this->log('catalog.updated', $request, $specialty);

        return new SpecialtyResource($specialty->loadCount('doctors'));
    }

    private function log(string $event, SpecialtyRequest $request, Specialty $specialty): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'specialties', 'id' => $specialty->id,
            'is_active' => $specialty->is_active,
        ]);
    }
}
