<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Requests\Catalogs\ReferralSourceRequest;
use App\Http\Resources\ReferralSourceResource;
use App\Models\ReferralSource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Referral source ("¿Cómo se enteró?") catalog. Everyone may read it; only catalogs.manage may change it. Never deleted.
 */
class ReferralSourceController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): AnonymousResourceCollection
    {
        $items = ReferralSource::query()
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ReferralSourceResource::collection($items);
    }

    /** Active entries in order, for the patient form. */
    public function options(): AnonymousResourceCollection
    {
        return ReferralSourceResource::collection(ReferralSource::query()->active()->orderBy('sort_order')->orderBy('name')->get());
    }

    public function show(ReferralSource $referralSource): ReferralSourceResource
    {
        return new ReferralSourceResource($referralSource);
    }

    public function store(ReferralSourceRequest $request): JsonResponse
    {
        $referralSource = ReferralSource::query()->create([...$request->validated(), 'is_active' => true]);
        $this->log('catalog.created', $request, $referralSource);

        return (new ReferralSourceResource($referralSource))->response()->setStatusCode(201);
    }

    public function update(ReferralSourceRequest $request, ReferralSource $referralSource): ReferralSourceResource
    {
        $referralSource->update($request->validated());
        $this->log('catalog.updated', $request, $referralSource);

        return new ReferralSourceResource($referralSource);
    }

    private function log(string $event, ReferralSourceRequest $request, ReferralSource $referralSource): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'referral_sources', 'id' => $referralSource->id, 'is_active' => $referralSource->is_active,
        ]);
    }
}
