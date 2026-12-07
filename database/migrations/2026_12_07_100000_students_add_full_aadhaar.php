<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The full Aadhaar number, where the school switches it on (decision 96, Phase 2 M2 part D2).
| `aadhaar_no` is encrypted by the application, so it is text; `aadhaar_no_hash` is its keyed
| hash, so the same number cannot be given to two students of a school. The last four digits stay
| in `aadhaar_last4` and always match the full number.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->text('aadhaar_no')->nullable();
            $table->char('aadhaar_no_hash', 64)->nullable();
        });
        DB::statement('CREATE UNIQUE INDEX students_aadhaar_unique ON students (school_id, aadhaar_no_hash) WHERE aadhaar_no_hash IS NOT NULL');
        DB::statement('ALTER TABLE students ADD CONSTRAINT students_aadhaar_no_check CHECK ((aadhaar_no IS NULL) = (aadhaar_no_hash IS NULL) AND (aadhaar_no IS NULL OR aadhaar_last4 IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE students DROP CONSTRAINT IF EXISTS students_aadhaar_no_check');
        DB::statement('DROP INDEX IF EXISTS students_aadhaar_unique');
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['aadhaar_no', 'aadhaar_no_hash']);
        });
    }
};
