<?php

use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Guardians (decision 94, Phase 2 M2 part C). A guardian belongs to the organization, so one parent
| with children at two campuses is one record; each link to a student belongs to the student's
| school. Neither is ever deleted: a link is ended, with a reason, and then never changes.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('guardians', function (Blueprint $table) {
            $table->string('full_name', 150);
            $table->string('name_local', 150)->nullable();
            $table->string('mobile', 13)->nullable();
            $table->string('alt_mobile', 13)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('occupation', 100)->nullable();
            $table->string('education', 100)->nullable();
            $table->string('income_band', 20)->nullable();
            $table->string('language', 5)->default('en');
            $table->jsonb('address')->nullable();
            $table->timestampsTz();
            // Matching by mobile number looks in both.
            $table->index(['organization_id', 'mobile']);
            $table->index(['organization_id', 'alt_mobile']);
        }, TableKind::Organization);
        // +91 and ten digits starting 6 to 9 (an empty one passes a CHECK).
        DB::statement("ALTER TABLE guardians ADD CONSTRAINT guardians_mobile_check CHECK (mobile ~ '^\\+91[6-9][0-9]{9}$')");
        DB::statement("ALTER TABLE guardians ADD CONSTRAINT guardians_alt_mobile_check CHECK (alt_mobile ~ '^\\+91[6-9][0-9]{9}$')");
        DB::statement("ALTER TABLE guardians ADD CONSTRAINT guardians_income_band_check CHECK (income_band IN ('below_1l', '1l_3l', '3l_5l', '5l_10l', 'above_10l'))");
        DB::statement("ALTER TABLE guardians ADD CONSTRAINT guardians_language_check CHECK (language IN ('en', 'ta', 'hi'))");

        TenantSchema::tenantTable('guardian_student', function (Blueprint $table) {
            $table->unsignedBigInteger('guardian_id');
            $table->foreign(['organization_id', 'guardian_id'])->references(['organization_id', 'id'])->on('guardians');
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->string('relation', 10);
            $table->boolean('is_primary_contact')->default(false);
            $table->boolean('is_fee_payer')->default(false);
            $table->boolean('lives_with')->default(true);
            $table->boolean('can_pickup')->default(true);
            $table->boolean('custody_restricted')->default(false);
            $table->string('restriction_note', 300)->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->string('ended_reason', 300)->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'student_id']);
            $table->index(['organization_id', 'guardian_id']);
        });
        DB::statement("ALTER TABLE guardian_student ADD CONSTRAINT guardian_student_relation_check CHECK (relation IN ('father', 'mother', 'guardian', 'other'))");
        // A guardian under a custody restriction is never the one called first, nor allowed to collect the child.
        DB::statement('ALTER TABLE guardian_student ADD CONSTRAINT guardian_student_custody_check CHECK (NOT custody_restricted OR (restriction_note IS NOT NULL AND NOT is_primary_contact AND NOT can_pickup))');
        DB::statement('ALTER TABLE guardian_student ADD CONSTRAINT guardian_student_ended_check CHECK ((ended_at IS NULL) = (ended_reason IS NULL))');
        DB::statement('CREATE UNIQUE INDEX guardian_student_active_unique ON guardian_student (guardian_id, student_id) WHERE ended_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX guardian_student_primary_unique ON guardian_student (student_id) WHERE is_primary_contact AND ended_at IS NULL');

        // An ended link is history: it never changes, and it keeps its guardian and student.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION guardian_student_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.ended_at IS NOT NULL THEN
                    RAISE EXCEPTION 'An ended guardian link never changes' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.guardian_id <> OLD.guardian_id OR NEW.student_id <> OLD.student_id THEN
                    RAISE EXCEPTION 'A guardian link keeps its guardian and student' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER guardian_student_guard BEFORE UPDATE ON guardian_student FOR EACH ROW EXECUTE FUNCTION guardian_student_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON guardians FROM {$app}");
        DB::statement("REVOKE DELETE, TRUNCATE ON guardian_student FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS guardian_student');
        DB::statement('DROP FUNCTION IF EXISTS guardian_student_guard()');
        DB::statement('DROP TABLE IF EXISTS guardians');
    }
};
