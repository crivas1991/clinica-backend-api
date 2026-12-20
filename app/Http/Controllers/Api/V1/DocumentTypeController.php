<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Catalogs\CatalogListRequest;
use App\Http\Requests\Catalogs\DocumentTypeRequest;
use App\Http\Resources\DocumentTypeResource;
use App\Models\DocumentType;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Log;

/**
 * Document type catalog. Everyone may read it; only catalogs.manage may change it. Never deleted.
 */
class DocumentTypeController extends Controller
{
    private const PER_PAGE = 15;

    public function index(CatalogListRequest $request): AnonymousResourceCollection
    {
        $items = DocumentType::query()
            ->search($request->validated('q'))
            ->status($request->validated('status'))
            ->orderBy('sort_order')
            ->orderBy('name')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return DocumentTypeResource::collection($items);
    }

    /** Active entries in order, for the patient form. */
    public function options(): AnonymousResourceCollection
    {
        return DocumentTypeResource::collection(DocumentType::query()->active()->orderBy('sort_order')->orderBy('name')->get());
    }

    public function show(DocumentType $documentType): DocumentTypeResource
    {
        return new DocumentTypeResource($documentType);
    }

    public function store(DocumentTypeRequest $request): JsonResponse
    {
        $documentType = DocumentType::query()->create([...$request->validated(), 'is_active' => true]);
        $this->log('catalog.created', $request, $documentType);

        return (new DocumentTypeResource($documentType))->response()->setStatusCode(201);
    }

    public function update(DocumentTypeRequest $request, DocumentType $documentType): DocumentTypeResource
    {
        $documentType->update($request->validated());
        $this->log('catalog.updated', $request, $documentType);

        return new DocumentTypeResource($documentType);
    }

    private function log(string $event, DocumentTypeRequest $request, DocumentType $documentType): void
    {
        Log::channel('security')->info($event, [
            'actor_id' => $request->user()->id, 'catalog' => 'document_types', 'id' => $documentType->id, 'is_active' => $documentType->is_active,
        ]);
    }
}
