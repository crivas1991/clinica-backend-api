<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\BranchController;
use App\Http\Controllers\Api\V1\BudgetController;
use App\Http\Controllers\Api\V1\CatalogOptionsController;
use App\Http\Controllers\Api\V1\ClinicalRecordController;
use App\Http\Controllers\Api\V1\ClinicProfileController;
use App\Http\Controllers\Api\V1\DepartmentController;
use App\Http\Controllers\Api\V1\DoctorController;
use App\Http\Controllers\Api\V1\DocumentTypeController;
use App\Http\Controllers\Api\V1\InsurerController;
use App\Http\Controllers\Api\V1\MedicalBackgroundController;
use App\Http\Controllers\Api\V1\MedicationController;
use App\Http\Controllers\Api\V1\OdontogramController;
use App\Http\Controllers\Api\V1\PatientController;
use App\Http\Controllers\Api\V1\PatientSettingsController;
use App\Http\Controllers\Api\V1\PrescriptionController;
use App\Http\Controllers\Api\V1\ReferralSourceController;
use App\Http\Controllers\Api\V1\RoomController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\SpecialtyController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Controllers\Api\V1\VisitReasonController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('auth/login', [AuthController::class, 'login'])
        ->middleware('throttle:login')
        ->name('auth.login');

    Route::middleware(['auth:sanctum', 'throttle:api'])->group(function () {
        // Allowed even when the user must still change the password.
        Route::get('auth/me', [AuthController::class, 'me'])->name('auth.me');
        Route::post('auth/logout', [AuthController::class, 'logout'])->name('auth.logout');
        Route::put('auth/password', [AuthController::class, 'changePassword'])->name('auth.password');

        Route::middleware('password.changed')->group(function () {
            // Catalogs: every authenticated user may read them; only catalogs.manage may change them.
            Route::get('departments', [DepartmentController::class, 'index'])->name('departments.index');
            Route::get('branches/options', [BranchController::class, 'options'])->name('branches.options');
            Route::apiResource('branches', BranchController::class)->only(['index', 'show'])->whereNumber('branch');
            Route::get('specialties/options', [SpecialtyController::class, 'options'])->name('specialties.options');
            Route::apiResource('specialties', SpecialtyController::class)->only(['index', 'show'])->whereNumber('specialty');
            Route::get('doctors/options', [DoctorController::class, 'options'])->name('doctors.options');
            Route::apiResource('doctors', DoctorController::class)->only(['index', 'show'])->whereNumber('doctor');
            Route::get('rooms/options', [RoomController::class, 'options'])->name('rooms.options');
            Route::apiResource('rooms', RoomController::class)->only(['index', 'show'])->whereNumber('room');
            Route::get('services/options', [ServiceController::class, 'options'])->name('services.options');
            Route::apiResource('services', ServiceController::class)->only(['index', 'show'])->whereNumber('service');
            Route::get('catalog-options', CatalogOptionsController::class)->name('catalog-options');
            Route::get('document-types/options', [DocumentTypeController::class, 'options'])->name('document-types.options');
            Route::apiResource('document-types', DocumentTypeController::class)->only(['index', 'show'])->whereNumber('document_type');
            Route::get('insurers/options', [InsurerController::class, 'options'])->name('insurers.options');
            Route::apiResource('insurers', InsurerController::class)->only(['index', 'show'])->whereNumber('insurer');
            Route::get('referral-sources/options', [ReferralSourceController::class, 'options'])->name('referral-sources.options');
            Route::apiResource('referral-sources', ReferralSourceController::class)->only(['index', 'show'])->whereNumber('referral_source');
            Route::get('medications/options', [MedicationController::class, 'options'])->name('medications.options');
            Route::apiResource('medications', MedicationController::class)->only(['index', 'show'])->whereNumber('medication');
            // Created by the admin or, from a receta, by a doctor (checked in MedicationRequest).
            Route::post('medications', [MedicationController::class, 'store'])->name('medications.store');
            Route::get('visit-reasons/options', [VisitReasonController::class, 'options'])->name('visit-reasons.options');
            Route::apiResource('visit-reasons', VisitReasonController::class)->only(['index', 'show'])->whereNumber('visit_reason');

            Route::post('doctors/external', [DoctorController::class, 'storeExternal'])
                ->middleware('permission:doctors.refer')
                ->name('doctors.external');

            // Configuración → Pacientes: everyone reads (the patient form needs it); admin changes it.
            Route::get('settings/patients', [PatientSettingsController::class, 'show'])->name('settings.patients.show');
            Route::put('settings/patients', [PatientSettingsController::class, 'update'])
                ->middleware('permission:settings.manage')
                ->name('settings.patients.update');

            // Configuración → Datos de la clínica: everyone reads (printing); admin changes it.
            Route::get('settings/clinic', [ClinicProfileController::class, 'show'])->name('settings.clinic.show');
            Route::put('settings/clinic', [ClinicProfileController::class, 'update'])
                ->middleware('permission:settings.manage')
                ->name('settings.clinic.update');

            // Patients: everyone reads; admin and recepcion register and edit.
            Route::apiResource('patients', PatientController::class)->only(['index', 'show'])->whereNumber('patient');
            // Presupuestos (per patient and doctor): every role reads them (reception too); the
            // controller checks who edits (owner doctor or admin) and who registers abonos (owner).
            Route::middleware('permission:budgets.view')->group(function () {
                Route::get('patients/{patient}/budgets', [BudgetController::class, 'index'])->whereNumber('patient')->name('patients.budgets.index');
                Route::post('patients/{patient}/budgets/{doctor}', [BudgetController::class, 'store'])->whereNumber(['patient', 'doctor'])->name('patients.budgets.store');
                Route::get('budgets/{budget}', [BudgetController::class, 'show'])->whereNumber('budget')->name('budgets.show');
                Route::scopeBindings()->group(function () {
                    Route::post('budgets/{budget}/items', [BudgetController::class, 'addItem'])->whereNumber('budget')->name('budgets.items.store');
                    Route::put('budgets/{budget}/items/{item}', [BudgetController::class, 'updateItem'])->whereNumber(['budget', 'item'])->name('budgets.items.update');
                    Route::delete('budgets/{budget}/items/{item}', [BudgetController::class, 'removeItem'])->whereNumber(['budget', 'item'])->name('budgets.items.destroy');
                    Route::post('budgets/{budget}/payments', [BudgetController::class, 'addPayment'])->whereNumber('budget')->name('budgets.payments.store');
                    Route::post('budgets/{budget}/payments/{payment}/void', [BudgetController::class, 'voidPayment'])->whereNumber(['budget', 'payment'])->name('budgets.payments.void');
                });
                Route::post('budgets/{budget}/close', [BudgetController::class, 'close'])->whereNumber('budget')->name('budgets.close');
            });

            // Odontograms, one per doctor: doctors and admin read them (reception does not); a doctor
            // edits their own and the admin any (checked in UpdateOdontogramRequest).
            Route::middleware('permission:clinical.view')->group(function () {
                Route::get('patients/{patient}/odontograms', [OdontogramController::class, 'index'])->whereNumber('patient')->name('patients.odontograms.index');
                Route::get('patients/{patient}/odontograms/{doctor}', [OdontogramController::class, 'show'])->whereNumber(['patient', 'doctor'])->name('patients.odontograms.show');
                Route::put('patients/{patient}/odontograms/{doctor}', [OdontogramController::class, 'update'])->whereNumber(['patient', 'doctor'])->name('patients.odontograms.update');
                Route::get('patients/{patient}/odontograms/{doctor}/history', [OdontogramController::class, 'history'])->whereNumber(['patient', 'doctor'])->name('patients.odontograms.history');

                // Antecedentes: shared by every doctor.
                Route::get('patients/{patient}/medical-background', [MedicalBackgroundController::class, 'show'])->whereNumber('patient')->name('patients.medical-background.show');
                Route::put('patients/{patient}/medical-background', [MedicalBackgroundController::class, 'update'])
                    ->whereNumber('patient')
                    ->middleware('permission:medical_background.manage')
                    ->name('patients.medical-background.update');

                // Cuadro clínico, one per doctor (index = "Historial clínico"); edit checked in the request.
                Route::get('patients/{patient}/clinical-records', [ClinicalRecordController::class, 'index'])->whereNumber('patient')->name('patients.clinical-records.index');
                Route::get('patients/{patient}/clinical-records/{doctor}', [ClinicalRecordController::class, 'show'])->whereNumber(['patient', 'doctor'])->name('patients.clinical-records.show');
                Route::put('patients/{patient}/clinical-records/{doctor}', [ClinicalRecordController::class, 'update'])->whereNumber(['patient', 'doctor'])->name('patients.clinical-records.update');

                // Recetas: doctors and admin read them; only a doctor issues one (checked in the request).
                Route::get('patients/{patient}/prescriptions', [PrescriptionController::class, 'index'])->whereNumber('patient')->name('patients.prescriptions.index');
                Route::post('patients/{patient}/prescriptions', [PrescriptionController::class, 'store'])->whereNumber('patient')->name('patients.prescriptions.store');
                Route::get('prescriptions/{prescription}', [PrescriptionController::class, 'show'])->whereNumber('prescription')->name('prescriptions.show');
            });
            Route::middleware('permission:patients.manage')->group(function () {
                Route::apiResource('patients', PatientController::class)->only(['store', 'update'])->whereNumber('patient');
            });

            Route::middleware('permission:catalogs.manage')->group(function () {
                Route::apiResource('branches', BranchController::class)->only(['store', 'update'])->whereNumber('branch');
                Route::apiResource('specialties', SpecialtyController::class)->only(['store', 'update'])->whereNumber('specialty');
                Route::get('doctors/linkable-users', [DoctorController::class, 'linkableUsers'])->name('doctors.linkable-users');
                Route::apiResource('doctors', DoctorController::class)->only(['store', 'update'])->whereNumber('doctor');
                Route::apiResource('rooms', RoomController::class)->only(['store', 'update'])->whereNumber('room');
                Route::apiResource('services', ServiceController::class)->only(['store', 'update'])->whereNumber('service');
                Route::apiResource('document-types', DocumentTypeController::class)->only(['store', 'update'])->whereNumber('document_type');
                Route::apiResource('insurers', InsurerController::class)->only(['store', 'update'])->whereNumber('insurer');
                Route::apiResource('referral-sources', ReferralSourceController::class)->only(['store', 'update'])->whereNumber('referral_source');
                Route::apiResource('visit-reasons', VisitReasonController::class)->only(['store', 'update'])->whereNumber('visit_reason');
                Route::put('medications/{medication}', [MedicationController::class, 'update'])->whereNumber('medication')->name('medications.update');
            });

            // Users module: administrators only.
            Route::middleware('permission:users.manage')->group(function () {
                Route::apiResource('users', UserController::class)->except('destroy');
                Route::put('users/{user}/password', [UserController::class, 'resetPassword'])->name('users.password');
            });

            // Phase 1+: patients, catalogs, room assignments, etc.
        });
    });
});
