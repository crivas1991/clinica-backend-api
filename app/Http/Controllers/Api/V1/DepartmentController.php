<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Department;
use Illuminate\Http\JsonResponse;

/**
 * Fixed location catalog: the 14 departments with their 262 districts in one response (~15 KB),
 * so forms can filter districts by department without extra requests.
 */
class DepartmentController extends Controller
{
    public function index(): JsonResponse
    {
        $departments = Department::query()
            ->with(['districts' => fn ($query) => $query->orderBy('name')->select(['id', 'department_id', 'name', 'municipality'])])
            ->orderBy('code')
            ->get(['id', 'code', 'name']);

        return response()->json([
            'data' => $departments->map(fn (Department $department) => [
                'id' => $department->id,
                'code' => $department->code,
                'name' => $department->name,
                'districts' => $department->districts->map(fn ($district) => [
                    'id' => $district->id,
                    'name' => $district->name,
                    'municipality' => $district->municipality,
                ])->values(),
            ])->values(),
        ]);
    }
}
