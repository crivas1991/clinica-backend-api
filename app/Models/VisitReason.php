<?php

namespace App\Models;

use App\Models\Concerns\IsCatalog;
use Database\Factories\VisitReasonFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'sort_order', 'is_active'])]
class VisitReason extends Model
{
    /** @use HasFactory<VisitReasonFactory> */
    use HasFactory, IsCatalog;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
