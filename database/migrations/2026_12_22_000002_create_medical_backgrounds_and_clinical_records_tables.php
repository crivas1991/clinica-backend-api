<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Antecedentes": one per patient, SHARED by every doctor (decision 22-12-2026).
        Schema::create('medical_backgrounds', function (Blueprint $table) {
            $table->foreignId('patient_id')->primary()->constrained()->restrictOnDelete();
            // Keys of App\Enums\MedicalCondition that apply (HTA, diabetes, alergia a medicamentos…).
            $table->jsonb('conditions');
            $table->text('notes')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // "Cuadro clínico": one per patient and doctor, updated over time (like the odontogram).
        Schema::create('clinical_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            // Branch where it was opened (shown in "Historial clínico").
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('consultation_reason')->nullable();  // máx. 1,000
            $table->text('anamnesis')->nullable();            // máx. 5,000
            $table->date('next_visit_date')->nullable();
            $table->text('planned_procedures')->nullable();   // máx. 20,000
            $table->text('additional_service')->nullable();   // máx. 2,000
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'doctor_id']);
        });

        // The bitácora also records the shared antecedentes, which belong to no doctor.
        Schema::table('clinical_audit_logs', function (Blueprint $table) {
            $table->foreignId('doctor_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('clinical_audit_logs', function (Blueprint $table) {
            $table->foreignId('doctor_id')->nullable(false)->change();
        });
        Schema::dropIfExists('clinical_records');
        Schema::dropIfExists('medical_backgrounds');
    }
};
