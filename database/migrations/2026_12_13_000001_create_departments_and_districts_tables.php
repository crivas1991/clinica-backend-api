<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->char('code', 2)->unique(); // Hacienda code (CAT-012): 01 Ahuachapán … 14 La Unión
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        Schema::create('districts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            // Municipality from the 2024 territorial reform that the district belongs to (e.g. "San Salvador Este").
            $table->string('municipality', 60);
            $table->timestamps();

            // Some names repeat across departments (El Rosario, San Isidro, El Carmen…), never within one.
            $table->unique(['department_id', 'name']);
            $table->index('municipality');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('districts');
        Schema::dropIfExists('departments');
    }
};
