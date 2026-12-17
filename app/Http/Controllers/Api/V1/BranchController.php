<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\BranchOptionResource;
use App\Models\Branch;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Branch catalog. For now only the list of active branches (selects). The full CRUD comes with
 * the catalogs module (phase 1).
 */
class BranchController extends Controller
{
    public function index(): AnonymousResourceCollection
    {
        return BranchOptionResource::collection(
            Branch::query()->active()->orderBy('name')->get(['id', 'code', 'name']),
        );
    }
}
