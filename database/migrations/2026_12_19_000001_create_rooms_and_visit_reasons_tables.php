<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('rooms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            // Filters which services can be charged in the room.
            $table->foreignId('specialty_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('icon', 30)->default('stethoscope'); // App\Enums\RoomIcon
            $table->smallInteger('sort_order')->default(0); // position on the board
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['branch_id', 'name']);
        });

        // Why a room is used: CONSULTA, PROCEDIMIENTO…
        Schema::create('visit_reasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->smallInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('visit_reasons');
        Schema::dropIfExists('rooms');
    }
};
