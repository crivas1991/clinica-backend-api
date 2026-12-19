<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\ServiceListRequest;
use App\Http\Requests\Catalogs\ServiceRequest;
use App\Http\Resources\ServiceResource;
use App\Models\Service;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Service catalog (what the clinic charges). Everyone may read it; only catalogs.manage may
 * change it. Never deleted.
 */
class ServiceController extends Controller
{
    private const PER_PAGE = 15;

    public function index(ServiceListRequest $request): AnonymousResourceCollection
    {
        $services = Service::query()
            ->with('specialty')
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->when($request->validated('specialty_id'), fn (Builder $query, $id) => $query->where('specialty_id', $id))
            ->orderBy('name')
            ->orderBy('code')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return ServiceResource::collection($services);
    }

    /**
     * Active services for selects. With specialty_id: that specialty's services plus the general
     * ones (used by "Servicio a cobrar" according to the room).
     */
    public function options(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['specialty_id' => ['nullable', 'integer', 'min:1']]);

        return ServiceResource::collection(
            Service::query()
                ->with('specialty')
                ->active()
                ->forSpecialty(isset($validated['specialty_id']) ? (int) $validated['specialty_id'] : null)
                ->orderBy('name')
                ->get(),
        );
    }

    public function show(Service $service): ServiceResource
    {
        return new ServiceResource($service->load('specialty'));
    }

    public function store(ServiceRequest $request): JsonResponse
    {
        // refresh(): reads the code the database assigned.
        $service = Service::query()->create([...$request->validated(), 'is_active' => true])->refresh();
        $this->log('catalog.created', $request, $service);

        return (new ServiceResource($service->load('specialty')))->response()->setStatusCode(201);
    }

    public function update(ServiceRequest $request, Service $service): ServiceResource
    {
        $service->update($request->validated());
        $this->log('catalog.updated', $request, $service);

        return new ServiceResource($service->load('specialty'));
    }

    private function log(string $event, ServiceRequest $request, Service $service): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'services', 'id' => $service->id,
            'price' => $service->price, 'is_active' => $service->is_active,
        ]);
    }
}
