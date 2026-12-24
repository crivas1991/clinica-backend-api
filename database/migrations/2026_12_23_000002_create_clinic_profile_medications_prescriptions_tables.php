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
         * Datos de la clínica (the company): one row, its own table (decision 22/23-12-2026), edited
         * by the admin. Used in printed recetas/presupuestos and, later, electronic invoicing.
         */
        Schema::create('clinic_profile', function (Blueprint $table) {
            $table->id();
            $table->string('trade_name', 150);
            $table->string('legal_name', 200)->nullable();
            $table->string('nit', 20)->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('address', 255)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // Medication catalog: the admin manages it; a doctor may quick-register one.
        Schema::create('medications', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150);
            $table->string('presentation', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
        DB::statement("CREATE UNIQUE INDEX medications_name_presentation_unique ON medications (lower(name), lower(coalesce(presentation, '')))");

        // Recetas: issued by a doctor, never edited afterwards.
        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('next_visit_date')->nullable();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'created_at']);
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medication_id')->constrained()->restrictOnDelete();
            // Copy of the name at the time: later catalog corrections do not change a printed receta.
            $table->string('medication_name', 260);
            $table->string('route', 20);
            $table->string('indications', 500);
            $table->unsignedSmallInteger('position');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('medications');
        Schema::dropIfExists('clinic_profile');
    }
};
