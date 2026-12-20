<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Requests\Catalogs\InsurerRequest;
use App\Http\Resources\InsurerResource;
use App\Models\Insurer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Insurer catalog. Everyone may read it; only catalogs.manage may change it. Never deleted.
 */
class InsurerController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): AnonymousResourceCollection
    {
        $items = Insurer::query()
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return InsurerResource::collection($items);
    }

    /** Active entries in order, for the patient form. */
    public function options(): AnonymousResourceCollection
    {
        return InsurerResource::collection(Insurer::query()->active()->orderBy('sort_order')->orderBy('name')->get());
    }

    public function show(Insurer $insurer): InsurerResource
    {
        return new InsurerResource($insurer);
    }

    public function store(InsurerRequest $request): JsonResponse
    {
        $insurer = Insurer::query()->create([...$request->validated(), 'is_active' => true]);
        $this->log('catalog.created', $request, $insurer);

        return (new InsurerResource($insurer))->response()->setStatusCode(201);
    }

    public function update(InsurerRequest $request, Insurer $insurer): InsurerResource
    {
        $insurer->update($request->validated());
        $this->log('catalog.updated', $request, $insurer);

        return new InsurerResource($insurer);
    }

    private function log(string $event, InsurerRequest $request, Insurer $insurer): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'insurers', 'id' => $insurer->id, 'is_active' => $insurer->is_active,
        ]);
    }
}
