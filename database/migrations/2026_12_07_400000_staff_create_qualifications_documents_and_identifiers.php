<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Teacher compliance and documents (decision 101, Phase 2 M3 part B). Qualifications (degrees,
| teaching eligibility, training with its hours) and documents (with an expiry date) are school
| tables, removed with a reason and never deleted. On `staff`: the police verification date, the
| last four digits of Aadhaar, and PAN and bank details, which the application encrypts, each with
| its last four characters for showing it masked.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('staff_qualifications', function (Blueprint $table) {
            $table->unsignedBigInteger('staff_id');
            $table->foreign(['school_id', 'staff_id'])->references(['school_id', 'id'])->on('staff');
            $table->string('kind', 24);
            $table->string('title', 120);
            $table->string('institution', 150)->nullable();
            $table->unsignedSmallInteger('year')->nullable();
            $table->decimal('hours', 6, 1)->nullable();
            $table->foreignId('file_id')->nullable()->constrained('files');
            $table->timestampTz('verified_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->string('removed_reason', 300)->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'staff_id']);
        });
        DB::statement("ALTER TABLE staff_qualifications ADD CONSTRAINT staff_qualifications_kind_check CHECK (kind IN ('degree', 'teaching_eligibility', 'training'))");
        DB::statement("ALTER TABLE staff_qualifications ADD CONSTRAINT staff_qualifications_hours_check CHECK ((kind = 'training') OR hours IS NULL)");
        DB::statement('ALTER TABLE staff_qualifications ADD CONSTRAINT staff_qualifications_year_check CHECK (year IS NULL OR year BETWEEN 1950 AND 2100)');
        DB::statement('ALTER TABLE staff_qualifications ADD CONSTRAINT staff_qualifications_removed_check CHECK ((removed_at IS NULL) = (removed_reason IS NULL))');

        TenantSchema::tenantTable('staff_documents', function (Blueprint $table) {
            $table->unsignedBigInteger('staff_id');
            $table->foreign(['school_id', 'staff_id'])->references(['school_id', 'id'])->on('staff');
            $table->string('kind', 30);
            $table->string('title', 100)->nullable();
            $table->string('number', 50)->nullable();
            $table->foreignId('file_id')->constrained('files');
            $table->date('expires_on')->nullable();
            $table->timestampTz('verified_at')->nullable();
            $table->unsignedBigInteger('verified_by')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->string('removed_reason', 300)->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'staff_id']);
        });
        DB::statement("ALTER TABLE staff_documents ADD CONSTRAINT staff_documents_kind_check CHECK (kind IN ('appointment_letter', 'experience_certificate', 'relieving_letter', 'id_proof', 'address_proof', 'police_verification', 'medical_fitness', 'other'))");
        DB::statement("ALTER TABLE staff_documents ADD CONSTRAINT staff_documents_title_check CHECK (kind <> 'other' OR title IS NOT NULL)");
        DB::statement('ALTER TABLE staff_documents ADD CONSTRAINT staff_documents_removed_check CHECK ((removed_at IS NULL) = (removed_reason IS NULL))');

        Schema::table('staff', function (Blueprint $table) {
            $table->date('police_verified_on')->nullable();
            $table->char('aadhaar_last4', 4)->nullable();
            $table->text('pan')->nullable();
            $table->char('pan_last4', 4)->nullable();
            $table->char('pan_hash', 64)->nullable();
            $table->text('bank_account_no')->nullable();
            $table->char('bank_account_last4', 4)->nullable();
            $table->char('bank_ifsc', 11)->nullable();
            $table->string('bank_name', 100)->nullable();
        });
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_aadhaar_last4_check CHECK (aadhaar_last4 ~ '^[0-9]{4}$')");
        DB::statement('ALTER TABLE staff ADD CONSTRAINT staff_pan_check CHECK ((pan IS NULL) = (pan_last4 IS NULL) AND (pan IS NULL) = (pan_hash IS NULL))');
        DB::statement('ALTER TABLE staff ADD CONSTRAINT staff_bank_check CHECK ((bank_account_no IS NULL) = (bank_account_last4 IS NULL) AND (bank_account_no IS NULL) = (bank_ifsc IS NULL))');
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_ifsc_check CHECK (bank_ifsc ~ '^[A-Z]{4}0[A-Z0-9]{6}$')");
        DB::statement('CREATE UNIQUE INDEX staff_pan_unique ON staff (school_id, pan_hash) WHERE pan_hash IS NOT NULL');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON staff_qualifications, staff_documents FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS staff_pan_unique');
        foreach (['staff_aadhaar_last4_check', 'staff_pan_check', 'staff_bank_check', 'staff_ifsc_check'] as $check) {
            DB::statement("ALTER TABLE staff DROP CONSTRAINT IF EXISTS {$check}");
        }
        Schema::table('staff', function (Blueprint $table) {
            $table->dropColumn(['police_verified_on', 'aadhaar_last4', 'pan', 'pan_last4', 'pan_hash', 'bank_account_no', 'bank_account_last4', 'bank_ifsc', 'bank_name']);
        });
        DB::statement('DROP TABLE IF EXISTS staff_documents');
        DB::statement('DROP TABLE IF EXISTS staff_qualifications');
    }
};
