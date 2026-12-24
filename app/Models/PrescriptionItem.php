<?php

namespace App\Models;

use App\Enums\AdministrationRoute;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['prescription_id', 'medication_id', 'medication_name', 'route', 'indications', 'position'])]
class PrescriptionItem extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['route' => AdministrationRoute::class];
    }
}
