<?php

namespace App\Models;

use App\Models\Concerns\IsCatalog;
use Database\Factories\ReferralSourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'sort_order', 'is_default', 'requires_detail', 'is_active'])]
class ReferralSource extends Model
{
    /** @use HasFactory<ReferralSourceFactory> */
    use HasFactory, IsCatalog;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_default' => 'boolean',
            'requires_detail' => 'boolean',
        ];
    }
}
