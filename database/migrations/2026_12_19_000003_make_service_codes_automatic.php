<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Service codes are assigned by the database: 1000, 1001, 1002… A sequence never hands out the
 * same number twice, even when two people save at the same time.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE SEQUENCE services_code_seq START WITH 1000 MINVALUE 1000 OWNED BY services.code');
        DB::statement("ALTER TABLE services ALTER COLUMN code SET DEFAULT nextval('services_code_seq')::text");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE services ALTER COLUMN code DROP DEFAULT');
        DB::statement('DROP SEQUENCE IF EXISTS services_code_seq');
    }
};
