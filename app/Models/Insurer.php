<?php

namespace App\Models;

use App\Models\Concerns\IsCatalog;
use Database\Factories\InsurerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'phone', 'sort_order', 'is_active'])]
class Insurer extends Model
{
    /** @use HasFactory<InsurerFactory> */
    use HasFactory, IsCatalog;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['sort_order' => 'integer'];
    }
}
