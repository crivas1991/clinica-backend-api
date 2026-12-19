<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Requests\Catalogs\VisitReasonRequest;
use App\Http\Resources\VisitReasonResource;
use App\Models\VisitReason;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Visit reason catalog (why a room is used). Everyone may read it; only catalogs.manage may
 * change it. Never deleted.
 */
class VisitReasonController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): AnonymousResourceCollection
    {
        $reasons = VisitReason::query()
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return VisitReasonResource::collection($reasons);
    }

    /** Active visit reasons, in order (assignment modal). */
    public function options(): AnonymousResourceCollection
    {
        return VisitReasonResource::collection(VisitReason::query()->active()->orderBy('sort_order')->orderBy('name')->get());
    }

    public function show(VisitReason $visitReason): VisitReasonResource
    {
        return new VisitReasonResource($visitReason);
    }

    public function store(VisitReasonRequest $request): JsonResponse
    {
        $reason = VisitReason::query()->create([...$request->validated(), 'is_active' => true]);
        $this->log('catalog.created', $request, $reason);

        return (new VisitReasonResource($reason))->response()->setStatusCode(201);
    }

    public function update(VisitReasonRequest $request, VisitReason $visitReason): VisitReasonResource
    {
        $visitReason->update($request->validated());
        $this->log('catalog.updated', $request, $visitReason);

        return new VisitReasonResource($visitReason);
    }

    private function log(string $event, VisitReasonRequest $request, VisitReason $reason): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'visit_reasons', 'id' => $reason->id, 'is_active' => $reason->is_active,
        ]);
    }
}
