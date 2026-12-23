<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /*
         * Each doctor keeps their own odontogram of the patient (decision 22-12-2026), updated over
         * time. A mark is never deleted: when it changes or is erased it gets removed_at, so the
         * state on any date (e.g. the first visit) can be rebuilt.
         */
        Schema::create('odontogram_marks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->smallInteger('tooth');               // FDI: 11–48, 51–85
            $table->string('surface', 12)->nullable();   // null = whole tooth
            $table->string('type', 25);
            $table->string('status', 12);
            $table->string('note', 255)->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('removed_at')->nullable();
            $table->foreignId('removed_by')->nullable()->constrained('users')->restrictOnDelete();

            $table->index(['patient_id', 'doctor_id', 'removed_at']);
        });

        // A single current mark per surface (and per tooth for whole-tooth marks) in each odontogram.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX odontogram_marks_current_unique
            ON odontogram_marks (patient_id, doctor_id, tooth, COALESCE(surface, 'whole'))
            WHERE removed_at IS NULL
            SQL);

        // "Estado bucal general" (cuadro clínico): one per patient and doctor.
        Schema::create('oral_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->smallInteger('teeth_count')->nullable();
            // null = "Sin evaluar".
            $table->string('tartar_level', 10)->nullable();           // mild, moderate, severe
            $table->string('periodontal_condition', 15)->nullable(); // gingivitis, periodontitis
            $table->text('presumptive_diagnosis')->nullable();
            $table->text('treatment_plan')->nullable();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['patient_id', 'doctor_id']);
        });

        /*
         * Bitácora: every change to a doctor's odontogram or oral assessment, by whom, from where
         * and what changed (old and new values). Append-only: the application never edits or
         * deletes it.
         */
        Schema::create('clinical_audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('action', 40);
            $table->jsonb('changes');
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['patient_id', 'doctor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('clinical_audit_logs');
        Schema::dropIfExists('oral_assessments');
        Schema::dropIfExists('odontogram_marks');
    }
};
