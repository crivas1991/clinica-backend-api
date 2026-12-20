<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Accent-insensitive search ("maria" finds "María"). Both are trusted extensions: the
        // database owner can create them without being a superuser.
        DB::statement('CREATE EXTENSION IF NOT EXISTS unaccent');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        // unaccent() is not IMMUTABLE, so it cannot be used in an index; this wrapper can.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION immutable_unaccent(text) RETURNS text
            LANGUAGE sql IMMUTABLE PARALLEL SAFE STRICT
            AS $$ SELECT public.unaccent('public.unaccent'::regdictionary, $1) $$
            SQL);

        Schema::create('patients', function (Blueprint $table) {
            $table->id();
            // Record number ("Exp#"): taken from a sequence so two receptionists never get the same one.
            $table->integer('record_number')->unique();
            $table->string('first_name', 100);
            $table->string('last_name', 100);
            $table->date('birth_date');
            $table->char('sex', 1);
            $table->foreignId('referred_by_doctor_id')->nullable()->constrained('doctors')->restrictOnDelete();
            $table->foreignId('district_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('address', 255)->nullable();
            // Optional for minors (decision 19-12-2026); stored normalized (uppercase, no spaces).
            $table->foreignId('document_type_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('document_number', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('home_phone', 20)->nullable();
            $table->string('mobile_phone', 20)->nullable();
            $table->string('work_phone', 20)->nullable();
            // Detail when a referral source that requires it ("Otros") is chosen.
            $table->string('referral_source_detail', 150)->nullable();
            $table->foreignId('registered_branch_id')->constrained('branches')->restrictOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index('mobile_phone');
            $table->index(['last_name', 'first_name']);
        });

        DB::statement('CREATE SEQUENCE patients_record_number_seq START WITH 1 MINVALUE 1 OWNED BY patients.record_number');
        DB::statement("ALTER TABLE patients ALTER COLUMN record_number SET DEFAULT nextval('patients_record_number_seq')");
        DB::statement("ALTER TABLE patients ADD CONSTRAINT patients_sex_check CHECK (sex IN ('F', 'M'))");
        // The same document cannot belong to two (non-deleted) patients.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX patients_document_unique ON patients (document_type_id, document_number)
            WHERE document_number IS NOT NULL AND deleted_at IS NULL
            SQL);
        DB::statement(<<<'SQL'
            CREATE INDEX patients_full_name_trgm ON patients
            USING gin (immutable_unaccent(lower(first_name || ' ' || last_name)) gin_trgm_ops)
            SQL);

        // Primary care doctors: at most one per specialty.
        Schema::create('patient_primary_doctors', function (Blueprint $table) {
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('specialty_id')->constrained()->restrictOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->primary(['patient_id', 'specialty_id']);
            $table->index('doctor_id');
        });

        // Mother, father or guardian of a minor.
        Schema::create('patient_guardians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->string('relationship', 10);
            $table->string('full_name', 200);
            $table->string('document_number', 30)->nullable();
            $table->string('email', 255)->nullable();
            $table->string('home_phone', 20)->nullable();
            $table->string('mobile_phone', 20)->nullable();
            $table->string('work_phone', 20)->nullable();
            $table->timestamps();

            $table->unique(['patient_id', 'relationship']);
            // Find a minor by the guardian's DUI.
            $table->index('document_number');
        });

        Schema::create('patient_billing_infos', function (Blueprint $table) {
            $table->foreignId('patient_id')->primary()->constrained()->cascadeOnDelete();
            $table->string('nit', 17)->nullable();
            $table->string('nrc', 10)->nullable();
            $table->string('business_name', 200)->nullable();
            $table->string('economic_activity', 200)->nullable();
            $table->string('address', 255)->nullable();
            $table->timestamps();
        });

        // Only exists when the patient has health insurance.
        Schema::create('patient_insurances', function (Blueprint $table) {
            $table->foreignId('patient_id')->primary()->constrained()->cascadeOnDelete();
            $table->foreignId('insurer_id')->constrained()->restrictOnDelete();
            $table->string('policy_number', 50)->nullable();
            $table->string('card_number', 50)->nullable();
            $table->string('policyholder', 200)->nullable();
            $table->timestamps();
        });

        // "¿Cómo se enteró de nosotros?" (multiple choice).
        Schema::create('patient_referral_source', function (Blueprint $table) {
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('referral_source_id')->constrained()->restrictOnDelete();
            $table->primary(['patient_id', 'referral_source_id']);
            $table->index('referral_source_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('patient_referral_source');
        Schema::dropIfExists('patient_insurances');
        Schema::dropIfExists('patient_billing_infos');
        Schema::dropIfExists('patient_guardians');
        Schema::dropIfExists('patient_primary_doctors');
        Schema::dropIfExists('patients');
        DB::statement('DROP FUNCTION IF EXISTS immutable_unaccent(text)');
    }
};
