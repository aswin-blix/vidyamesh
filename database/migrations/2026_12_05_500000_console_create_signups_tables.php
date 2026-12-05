<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/**
 * Sign-ups from schools that are not yet customers (decision 74).
 *
 * Both tables belong to no tenant and hold personal details of people who are not users, so
 * the application role cannot touch them at all: only the Super Admin console reads and
 * writes them, through the platform connection.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::privateTable('signups', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('status', 20)->default('email_pending');
            // The private link's key, hashed. The link itself only ever goes to the email address.
            $table->char('key_hash', 64)->unique();

            $table->string('organization_name', 150);
            $table->string('organization_type', 20);
            $table->string('school_name', 150);
            $table->string('board', 20);
            $table->string('affiliation_no', 30)->nullable();
            $table->string('udise_code', 11)->nullable();
            $table->text('address');
            $table->string('city', 80);
            $table->string('state', 40);
            $table->string('pin_code', 6);
            $table->string('slug', 50);

            $table->string('contact_name', 100);
            $table->string('contact_designation', 80);
            $table->string('contact_mobile', 13);
            $table->string('contact_email', 150);
            $table->string('locale', 5)->default('en');

            $table->foreignId('plan_id')->nullable()->constrained('plans');

            $table->timestampTz('email_verified_at')->nullable();
            $table->timestampTz('mobile_verified_at')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users');
            // The note when changes are asked for, or the reason for a rejection.
            $table->text('review_note')->nullable();
            $table->foreignId('organization_id')->nullable()->constrained('organizations');
            $table->string('ip', 45)->nullable();
            $table->timestampsTz();

            $table->index(['status', 'submitted_at']);
            $table->index('contact_email');
        });
        DB::statement("ALTER TABLE signups ADD CONSTRAINT signups_status CHECK (status IN ('email_pending', 'draft', 'submitted', 'changes_requested', 'approved', 'rejected'))");
        DB::statement("ALTER TABLE signups ADD CONSTRAINT signups_organization_type CHECK (organization_type IN ('trust', 'society', 'company', 'individual'))");
        DB::statement('ALTER TABLE signups ADD CONSTRAINT signups_approved_has_organization CHECK ((status = \'approved\') = (organization_id IS NOT NULL))');

        TenantSchema::privateTable('signup_documents', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('signup_id')->constrained('signups')->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('path', 255)->unique();
            $table->string('original_name', 200);
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->string('scan_status', 10)->default('pending');
            $table->timestampTz('uploaded_at')->nullable();
            $table->timestampTz('scanned_at')->nullable();
            // A replaced document is kept for the record, but no longer counts.
            $table->timestampTz('replaced_at')->nullable();
            $table->timestampsTz();

            $table->index(['signup_id', 'kind']);
        });
        DB::statement("ALTER TABLE signup_documents ADD CONSTRAINT signup_documents_kind CHECK (kind IN ('registration', 'recognition', 'authorisation'))");
        DB::statement("ALTER TABLE signup_documents ADD CONSTRAINT signup_documents_scan_status CHECK (scan_status IN ('pending', 'clean', 'infected'))");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS signup_documents');
        DB::statement('DROP TABLE IF EXISTS signups');
    }
};
