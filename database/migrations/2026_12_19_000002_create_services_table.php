<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name', 150);
            // Filters "Servicio a cobrar" by room (a dental room only offers dental services).
            $table->foreignId('specialty_id')->nullable()->constrained()->restrictOnDelete();
            $table->text('description')->nullable();
            // List price (USD). It is copied when a service is applied to a patient, which keeps
            // its own amount (prices and discounts vary).
            $table->decimal('price', 10, 2);
            // Suggests the appointment duration.
            $table->smallInteger('duration_minutes')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index('name');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
