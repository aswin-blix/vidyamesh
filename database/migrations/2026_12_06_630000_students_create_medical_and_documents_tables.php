<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| A student's medical details and documents (decision 95, Phase 2 M2 part D1). School tables.
| Medical details are encrypted by the application, so the columns are text. Neither is deleted:
| a document is removed with a reason and keeps its file.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('student_medical', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            foreach (['allergies', 'conditions', 'medications', 'vaccinations', 'doctor', 'emergency_contact'] as $column) {
                $table->text($column)->nullable();
            }
            $table->timestampsTz();
            $table->unique(['school_id', 'student_id']);
        });

        TenantSchema::tenantTable('student_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->string('kind', 30);
            $table->string('title', 100)->nullable();
            $table->string('number', 50)->nullable();
            $table->foreignId('file_id')->constrained('files');
            $table->timestampTz('verified_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->string('removed_reason', 300)->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'student_id']);
        });
        DB::statement("ALTER TABLE student_documents ADD CONSTRAINT student_documents_kind_check CHECK (kind IN ('birth_certificate', 'transfer_certificate', 'community_certificate', 'income_certificate', 'nativity_certificate', 'marks_statement', 'medical_certificate', 'disability_certificate', 'other'))");
        DB::statement("ALTER TABLE student_documents ADD CONSTRAINT student_documents_title_check CHECK (kind <> 'other' OR title IS NOT NULL)");
        DB::statement('ALTER TABLE student_documents ADD CONSTRAINT student_documents_removed_check CHECK ((removed_at IS NULL) = (removed_reason IS NULL))');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON student_medical, student_documents FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS student_documents');
        DB::statement('DROP TABLE IF EXISTS student_medical');
    }
};
