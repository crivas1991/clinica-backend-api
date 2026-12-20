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

    /**
     * Puts the separators of the example back: "012345678" → "01234567-8" when the example is
     * "01234567-8". Reception types only the digits and letters. If the number does not fit the
     * example, it is returned as typed (uppercase, without spaces) so validation can explain why.
     */
    public function normalize(string $number): string
    {
        $typed = mb_strtoupper(preg_replace('/\s+/u', '', $number));
        if ($this->format_example === null || $this->accepts($typed)) {
            return $typed;
        }

        $characters = preg_replace('/[^A-Z0-9]/u', '', $typed);
        $slots = preg_match_all('/[A-Za-z0-9]/u', $this->format_example);
        if ($characters === '' || mb_strlen($characters) !== $slots) {
            return $typed;
        }

        $masked = '';
        $next = 0;
        foreach (mb_str_split($this->format_example) as $char) {
            $masked .= preg_match('/[A-Za-z0-9]/u', $char) ? mb_substr($characters, $next++, 1) : $char;
        }

        return $this->accepts($masked) ? $masked : $typed;
    }

    /** Whether a document number matches this type's format (no format = anything goes). */
    public function accepts(string $number): bool
    {
        return $this->format === null || preg_match(ValidPattern::delimit($this->format), $number) === 1;
    }
}
