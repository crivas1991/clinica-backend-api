<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\DB;

/**
 * Unique value ignoring upper/lower case ("Pediatría" = "PEDIATRÍA"), optionally ignoring the
 * record being edited and scoped by other columns (e.g. a room name is unique per branch).
 * The value always goes as a binding.
 */
class UniqueIgnoringCase implements ValidationRule
{
    /**
     * @param  array<string, mixed>  $scope  column => value
     */
    public function __construct(
        private readonly string $table,
        private readonly string $column = 'name',
        private readonly ?int $ignoreId = null,
        private readonly array $scope = [],
        private readonly string $message = 'Ya existe un registro con ese nombre.',
    ) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $exists = DB::table($this->table)
            ->whereRaw("lower({$this->column}) = ?", [mb_strtolower($value)])
            ->when($this->ignoreId, fn ($query, int $id) => $query->where('id', '!=', $id))
            ->where($this->scope)
            ->exists();

        if ($exists) {
            $fail($this->message);
        }
    }
}
