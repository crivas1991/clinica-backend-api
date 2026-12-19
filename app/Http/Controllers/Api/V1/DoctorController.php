<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\DoctorType;
use App\Enums\RoleName;
use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\DoctorListRequest;
use App\Http\Requests\Catalogs\DoctorRequest;
use App\Http\Requests\Catalogs\StoreExternalDoctorRequest;
use App\Http\Resources\DoctorOptionResource;
use App\Http\Resources\DoctorResource;
use App\Models\Doctor;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

/**
 * Doctor catalog (internal and external/referring). Everyone may read it; catalogs.manage may
 * change it; doctors.refer may only quick-create an external doctor. Never deleted.
 */
class DoctorController extends Controller
{
    private const PER_PAGE = 15;

    private const RELATIONS = ['specialty', 'branches', 'user'];

    public function index(DoctorListRequest $request): AnonymousResourceCollection
    {
        $doctors = Doctor::query()
            ->with(self::RELATIONS)
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->when($request->validated('type'), fn (Builder $query, string $type) => $query->where('type', $type))
            ->when($request->validated('specialty_id'), fn (Builder $query, $id) => $query->where('specialty_id', $id))
            ->when($request->validated('branch_id'), fn (Builder $query, $id) => $query->whereHas('branches', fn (Builder $query) => $query->whereKey($id)))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return DoctorResource::collection($doctors);
    }

    /** Active doctors, short form, for selects. Optional filter by type. */
    public function options(Request $request): AnonymousResourceCollection
    {
        $validated = $request->validate(['type' => ['nullable', Rule::enum(DoctorType::class)]]);

        return DoctorOptionResource::collection(
            Doctor::query()
                ->active()
                ->when($validated['type'] ?? null, fn (Builder $query, string $type) => $query->where('type', $type))
                ->orderBy('last_name')
                ->orderBy('first_name')
                ->get(['id', 'first_name', 'last_name', 'type', 'specialty_id']),
        );
    }

    /**
     * Users with the "medico" role that are not linked to a doctor yet (plus the current one when
     * editing), for the doctor form. Only for catalogs.manage.
     */
    public function linkableUsers(Request $request): JsonResponse
    {
        $validated = $request->validate(['doctor_id' => ['nullable', 'integer', 'min:1']]);
        $doctorId = $validated['doctor_id'] ?? null;

        $users = User::query()
            ->role(RoleName::Medico->value)
            ->where('is_active', true)
            ->whereDoesntHave('doctor', fn (Builder $query) => $query->when($doctorId, fn (Builder $query) => $query->whereKeyNot($doctorId)))
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return response()->json(['data' => $users->map->only(['id', 'name', 'email'])->values()]);
    }

    public function show(Doctor $doctor): DoctorResource
    {
        return new DoctorResource($doctor->load(self::RELATIONS));
    }

    public function store(DoctorRequest $request): JsonResponse
    {
        $doctor = DB::transaction(function () use ($request) {
            $doctor = Doctor::query()->create([...$request->doctorData(), 'is_active' => true]);
            $doctor->branches()->sync($request->branchIds());

            return $doctor;
        });

        $this->log('catalog.created', $request, $doctor);

        return (new DoctorResource($doctor->load(self::RELATIONS)))->response()->setStatusCode(201);
    }

    /** "+" button of "Referido por": an active external doctor with only name and phone. */
    public function storeExternal(StoreExternalDoctorRequest $request): JsonResponse
    {
        $doctor = Doctor::query()->create([
            ...$request->validated(),
            'type' => DoctorType::External,
            'is_active' => true,
        ]);

        $this->log('catalog.created', $request, $doctor);

        return (new DoctorOptionResource($doctor))->response()->setStatusCode(201);
    }

    public function update(DoctorRequest $request, Doctor $doctor): DoctorResource
    {
        DB::transaction(function () use ($request, $doctor) {
            $doctor->update($request->doctorData());
            $doctor->branches()->sync($request->branchIds());
        });

        $this->log('catalog.updated', $request, $doctor);

        return new DoctorResource($doctor->load(self::RELATIONS));
    }

    private function log(string $event, Request $request, Doctor $doctor): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'doctors', 'id' => $doctor->id,
            'type' => $doctor->type->value, 'is_active' => $doctor->is_active,
        ]);
    }
}
