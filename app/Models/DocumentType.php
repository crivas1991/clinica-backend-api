<?php

namespace App\Models;

use App\Models\Concerns\IsCatalog;
use App\Rules\ValidPattern;
use Database\Factories\DocumentTypeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['code', 'name', 'format', 'format_example', 'sort_order', 'is_active'])]
class DocumentType extends Model
{
    /** @use HasFactory<DocumentTypeFactory> */
    use HasFactory, IsCatalog;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }

    /**
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return ['code', 'name'];
    }

    /** Whether a document number matches this type's format (no format = anything goes). */
    public function accepts(string $number): bool
    {
        return $this->format === null || preg_match(ValidPattern::delimit($this->format), $number) === 1;
    }
}
