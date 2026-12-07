<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Transfer certificates (decision 107, Phase 2 M5 part B). A school table: each TC asked for,
| from the draft the Principal approves to the TC issued with its number and PDF, and its
| cancellation. `details` keeps what the records said when it was asked for, as it is printed.
| The issued ones are the TC register. Never deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('transfer_certificates', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->string('language', 2);
            $table->string('status', 16)->default('pending');
            $table->date('last_attended_on');
            $table->date('applied_on');
            $table->string('reason', 300);
            $table->string('going_to', 200)->nullable();
            $table->string('conduct', 100);
            $table->string('promotion', 16);
            $table->unsignedSmallInteger('working_days')->nullable();
            $table->unsignedSmallInteger('days_present')->nullable();
            $table->string('remarks', 300)->nullable();
            $table->jsonb('details');
            $table->string('tc_no', 40)->nullable();
            $table->date('issued_on')->nullable();
            $table->unsignedBigInteger('generated_document_id')->nullable();
            $table->foreign(['school_id', 'generated_document_id'])->references(['school_id', 'id'])->on('generated_documents');
            $table->unsignedBigInteger('requested_by');
            $table->timestampTz('decided_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->unsignedBigInteger('cancel_requested_by')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'student_id']);
        });
        DB::statement("ALTER TABLE transfer_certificates ADD CONSTRAINT transfer_certificates_status_check CHECK (status IN ('pending', 'issued', 'refused', 'cancel_pending', 'cancelled'))");
        DB::statement("ALTER TABLE transfer_certificates ADD CONSTRAINT transfer_certificates_language_check CHECK (language IN ('en', 'ta', 'hi'))");
        DB::statement("ALTER TABLE transfer_certificates ADD CONSTRAINT transfer_certificates_promotion_check CHECK (promotion IN ('yes', 'no', 'results_awaited'))");
        DB::statement('ALTER TABLE transfer_certificates ADD CONSTRAINT transfer_certificates_days_check CHECK (days_present IS NULL OR (working_days IS NOT NULL AND days_present <= working_days))');
        // Issued means numbered, with its PDF; a number is never given twice.
        DB::statement("ALTER TABLE transfer_certificates ADD CONSTRAINT transfer_certificates_issued_check CHECK (status IN ('pending', 'refused') OR (tc_no IS NOT NULL AND issued_on IS NOT NULL AND generated_document_id IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX transfer_certificates_number ON transfer_certificates (school_id, tc_no) WHERE tc_no IS NOT NULL');
        DB::statement("CREATE UNIQUE INDEX transfer_certificates_one_pending ON transfer_certificates (school_id, student_id) WHERE status = 'pending'");

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON transfer_certificates FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS transfer_certificates');
    }
};
