<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // e.g. "CEN"
            $table->string('name', 150)->unique();
            $table->string('address', 255)->nullable();
            // Branch location. Also the default department/district when registering a patient there.
            $table->foreignId('district_id')->constrained()->restrictOnDelete();
            $table->string('phone', 20)->nullable();
            $table->boolean('is_active')->default(true); // Branches are deactivated, never deleted.
            $table->timestamps();
        });

        // Branches a user works in. Admins see every branch and need no rows here.
        Schema::create('branch_user', function (Blueprint $table) {
            $table->foreignId('branch_id')->constrained()->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->primary(['branch_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branch_user');
        Schema::dropIfExists('branches');
    }
};
