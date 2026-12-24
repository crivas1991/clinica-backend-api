<?php

namespace App\Models;

use App\Models\Concerns\IsCatalog;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Medication catalog. Never deleted: deactivated. */
#[Fillable(['name', 'presentation', 'is_active', 'created_by', 'updated_by'])]
class Medication extends Model
{
    use IsCatalog;

    /**
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return ['name', 'presentation'];
    }

    /** "Amoxicilina · Cápsulas 500 mg". */
    public function displayName(): string
    {
        return $this->presentation ? "{$this->name} · {$this->presentation}" : $this->name;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
