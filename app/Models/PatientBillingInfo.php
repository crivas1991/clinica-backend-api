<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/** Billing data of a patient (optional, one per patient). */
#[Fillable(['patient_id', 'nit', 'nrc', 'business_name', 'economic_activity', 'address'])]
class PatientBillingInfo extends Model
{
    public $incrementing = false;

    protected $primaryKey = 'patient_id';
}
