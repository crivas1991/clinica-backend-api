<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('specialties', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            // true = shown as a "primary care doctor" field in the patient record.
            $table->boolean('is_primary_care')->default(false);
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('doctors', function (Blueprint $table) {
            $table->id();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            // internal = works at the clinic; external = only refers patients.
            $table->string('type', 10)->default('internal');
            // Required for internal doctors (validated in the request); optional for external ones.
            $table->foreignId('specialty_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('license_number', 30)->nullable()->unique(); // JVPM / JVPO
            $table->string('phone', 20)->nullable();
            $table->string('email', 255)->nullable();
            // Set when the doctor also signs in to the system.
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['last_name', 'first_name']);
            $table->index('type');
        });

        // Branches where a doctor works.
        Schema::create('branch_doctor', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'doctor_id']);
            $table->index('doctor_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_doctor');
        Schema::dropIfExists('doctors');
        Schema::dropIfExists('specialties');
    }
};
