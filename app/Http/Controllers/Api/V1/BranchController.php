<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\BranchRequest;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Resources\BranchOptionResource;
use App\Http\Resources\BranchResource;
use App\Models\Branch;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Branch catalog. Everyone may read it; only catalogs.manage may change it. Branches are never
 * deleted: they are deactivated (is_active = false).
 */
class BranchController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): AnonymousResourceCollection
    {
        $branches = Branch::query()
            ->with('district.department')
            ->withCount('users')
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return BranchResource::collection($branches);
    }

    /** Active branches only, short form, for selects. */
    public function options(): AnonymousResourceCollection
    {
        return BranchOptionResource::collection(
            Branch::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
        );
    }

    public function show(Branch $branch): BranchResource
    {
        return new BranchResource($branch->load('district.department')->loadCount('users'));
    }

    public function store(BranchRequest $request): JsonResponse
    {
        $branch = Branch::query()->create([...$request->validated(), 'is_active' => true]);

        Log::channel('security')->info('catalog.created', [
            'actor_id' => $request->user()->id, 'catalog' => 'branches', 'id' => $branch->id,
        ]);

        return (new BranchResource($branch->load('district.department')->loadCount('users')))
            ->response()
            ->setStatusCode(201);
    }

    public function update(BranchRequest $request, Branch $branch): BranchResource
    {
        $branch->update($request->validated());

        Log::channel('security')->info('catalog.updated', [
            'actor_id' => $request->user()->id, 'catalog' => 'branches', 'id' => $branch->id,
            'is_active' => $branch->is_active,
        ]);

        return new BranchResource($branch->load('district.department')->loadCount('users'));
    }
}
