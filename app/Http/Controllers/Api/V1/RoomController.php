<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\RoomListRequest;
use App\Http\Requests\Catalogs\RoomRequest;
use App\Http\Resources\RoomResource;
use App\Models\Branch;
use App\Models\Room;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Room catalog. Everyone may read it; only catalogs.manage may change it. Never deleted.
 */
class RoomController extends Controller
{
    private const PER_PAGE = 15;

    private const RELATIONS = ['branch', 'specialty'];

    public function index(RoomListRequest $request): AnonymousResourceCollection
    {
        $rooms = Room::query()
            ->with(self::RELATIONS)
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->when($request->validated('branch_id'), fn (Builder $query, $id) => $query->where('branch_id', $id))
            ->orderBy(Branch::query()->select('name')->whereColumn('branches.id', 'rooms.branch_id'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return RoomResource::collection($rooms);
    }

    /** Active rooms of active branches, in board order. Optional filter by branch. */
    public function options(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['branch_id' => ['nullable', 'integer', 'min:1']]);

        return RoomResource::collection(
            Room::query()
                ->with(self::RELATIONS)
                ->active()
                ->whereHas('branch', fn (Builder $query) => $query->where('is_active', true))
                ->when($validated['branch_id'] ?? null, fn (Builder $query, $id) => $query->where('branch_id', $id))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        );
    }

    public function show(Room $room): RoomResource
    {
        return new RoomResource($room->load(self::RELATIONS));
    }

    public function store(RoomRequest $request): JsonResponse
    {
        $room = Room::query()->create([...$request->validated(), 'is_active' => true]);
        $this->log('catalog.created', $request, $room);

        return (new RoomResource($room->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    public function update(RoomRequest $request, Room $room): RoomResource
    {
        $room->update($request->validated());
        $this->log('catalog.updated', $request, $room);

        return new RoomResource($room->load(self::RELATIONS));
    }

    private function log(string $event, RoomRequest $request, Room $room): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'rooms', 'id' => $room->id, 'is_active' => $room->is_active,
        ]);
    }
}
