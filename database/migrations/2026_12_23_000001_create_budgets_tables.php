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
         * "Presupuesto – tratamiento largo" (decision 22-12-2026): per patient and doctor, with
         * history. A budget is open while it is being worked on; once closed it is read-only and a
         * new one can be opened.
         */
        Schema::create('budgets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->string('status', 10)->default('open'); // open, closed
            $table->timestamp('closed_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'doctor_id']);
        });

        // At most one open budget per patient and doctor.
        DB::statement("CREATE UNIQUE INDEX budgets_one_open ON budgets (patient_id, doctor_id) WHERE status = 'open'");
        DB::statement("ALTER TABLE budgets ADD CONSTRAINT budgets_status_check CHECK (status IN ('open', 'closed'))");

        // Lines: a catalog service with a price typed by the doctor (not taken from the catalog).
        Schema::create('budget_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('quantity');
            $table->string('description', 500)->nullable();
            $table->decimal('unit_price', 10, 2);
            $table->boolean('performed')->default(false);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });

        // Abonos: never deleted; voided with a reason.
        Schema::create('budget_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('budget_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 10, 2);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('created_at');
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('void_reason', 255)->nullable();
        });

        DB::statement('ALTER TABLE budget_items ADD CONSTRAINT budget_items_values_check CHECK (quantity > 0 AND unit_price >= 0)');
        DB::statement('ALTER TABLE budget_payments ADD CONSTRAINT budget_payments_amount_check CHECK (amount > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('budget_payments');
        Schema::dropIfExists('budget_items');
        Schema::dropIfExists('budgets');
    }
};
