<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Identity documents (DUI, passport…). `format` validates the patient's document number.
        Schema::create('document_types', function (Blueprint $table) {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 60)->unique();
            $table->string('format', 100)->nullable(); // PCRE without delimiters, e.g. ^\d{8}-\d$
            $table->string('format_example', 30)->nullable(); // shown as a hint, e.g. 01234567-8
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('insurers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 150)->unique();
            $table->string('phone', 20)->nullable();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        // "¿Cómo se enteró de nosotros?" (multiple choice, optional in the patient record).
        Schema::create('referral_sources', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->smallInteger('sort_order')->default(0);
            // Pre-selected in a new patient record.
            $table->boolean('is_default')->default(false);
            // Asks for a free-text detail (e.g. "Otros").
            $table->boolean('requires_detail')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referral_sources');
        Schema::dropIfExists('insurers');
        Schema::dropIfExists('document_types');
    }
};
