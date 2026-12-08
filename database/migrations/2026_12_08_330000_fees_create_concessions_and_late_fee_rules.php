<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Concessions and late fee rules (decision 114, Phase 4a M2 part D). A concession is asked for,
| approved by the Principal above the workflow's amount, and then final: it is only ended from a
| day, once. Concessions and kinds are never deleted. A late fee rule says how much a fee head's
| installment costs when paid late; rules are archived, never deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('concession_types', function (Blueprint $table) {
            $table->string('name', 80);
            $table->string('kind', 12);
            $table->string('default_mode', 8)->nullable();
            $table->decimal('default_value', 14, 2)->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE concession_types ADD CONSTRAINT concession_types_kind_check CHECK (kind IN ('sibling', 'staff_ward', 'merit', 'rte', 'need', 'other'))");
        DB::statement("ALTER TABLE concession_types ADD CONSTRAINT concession_types_default_check CHECK ((default_mode IS NULL) = (default_value IS NULL) AND (default_mode IS NULL OR default_mode IN ('percent', 'fixed')) AND (default_value IS NULL OR (default_value > 0 AND (default_mode = 'fixed' OR default_value <= 100))))");
        DB::statement('CREATE UNIQUE INDEX concession_types_name_unique ON concession_types (school_id, lower(name)) WHERE archived_at IS NULL');

        TenantSchema::tenantTable('student_concessions', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->unsignedBigInteger('concession_type_id');
            $table->foreign(['school_id', 'concession_type_id'])->references(['school_id', 'id'])->on('concession_types');
            // Null: every fee head of the student's structures but deposits.
            $table->unsignedBigInteger('fee_head_id')->nullable();
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->string('mode', 8);
            $table->decimal('value', 14, 2);
            $table->date('valid_from');
            $table->date('valid_to');
            $table->string('reason', 500);
            $table->string('status', 10)->default('waiting');
            $table->unsignedBigInteger('requested_by');
            $table->timestampTz('decided_at')->nullable();
            // Stopped early: the last day whose installments it reduces.
            $table->date('ended_on')->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index('student_enrollment_id');
        });
        DB::statement("ALTER TABLE student_concessions ADD CONSTRAINT student_concessions_mode_check CHECK (mode IN ('percent', 'fixed') AND value > 0 AND (mode = 'fixed' OR value <= 100))");
        DB::statement("ALTER TABLE student_concessions ADD CONSTRAINT student_concessions_status_check CHECK (status IN ('waiting', 'approved', 'rejected', 'withdrawn'))");
        DB::statement('ALTER TABLE student_concessions ADD CONSTRAINT student_concessions_dates_check CHECK (valid_from <= valid_to AND (ended_on IS NULL OR (ended_on >= valid_from - 1 AND ended_on <= valid_to)))');
        DB::statement("ALTER TABLE student_concessions ADD CONSTRAINT student_concessions_end_check CHECK ((ended_on IS NULL) = (end_reason IS NULL) AND (ended_on IS NULL OR status = 'approved'))");

        TenantSchema::tenantTable('late_fee_rules', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->string('name', 80);
            // The fee heads whose installments it applies to (internal IDs); empty means all.
            $table->jsonb('heads');
            $table->string('mode', 8);
            $table->decimal('amount', 14, 2)->nullable();
            // [{days, amount}]: more than `days` days late costs `amount`.
            $table->jsonb('slabs')->nullable();
            $table->unsignedSmallInteger('grace_days')->default(0);
            $table->decimal('cap_amount', 14, 2)->nullable();
            // The fine head the late fee is charged under.
            $table->unsignedBigInteger('fee_head_id');
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_mode_check CHECK ((mode IN ('flat', 'per_day') AND amount > 0 AND slabs IS NULL) OR (mode = 'slab' AND amount IS NULL AND jsonb_typeof(slabs) = 'array' AND jsonb_array_length(slabs) > 0))");
        DB::statement('ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_cap_check CHECK (cap_amount IS NULL OR cap_amount > 0)');
        DB::statement('ALTER TABLE late_fee_rules ADD CONSTRAINT late_fee_rules_grace_check CHECK (grace_days <= 365)');
        DB::statement('CREATE UNIQUE INDEX late_fee_rules_name_unique ON late_fee_rules (school_id, academic_year_id, lower(name)) WHERE archived_at IS NULL');

        DB::unprepared(<<<'SQL'
            -- A concession is decided once; once approved, what it gives, to whom and for when never
            -- changes, and it is ended once. A concession is never on a deposit or a fine.
            CREATE OR REPLACE FUNCTION student_concessions_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.fee_head_id IS NOT NULL AND EXISTS (SELECT 1 FROM fee_heads h WHERE h.id = NEW.fee_head_id AND h.kind IN ('deposit', 'fine', 'charge')) THEN
                    RAISE EXCEPTION 'concession_head_kind' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'waiting' OR NEW.ended_on IS NOT NULL THEN
                        RAISE EXCEPTION 'concession_starts_waiting' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.student_enrollment_id, NEW.concession_type_id, NEW.fee_head_id, NEW.mode, NEW.value, NEW.valid_from, NEW.valid_to, NEW.reason, NEW.requested_by)
                    IS DISTINCT FROM (OLD.student_enrollment_id, OLD.concession_type_id, OLD.fee_head_id, OLD.mode, OLD.value, OLD.valid_from, OLD.valid_to, OLD.reason, OLD.requested_by) THEN
                    RAISE EXCEPTION 'concession_final' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status <> 'waiting' AND (NEW.status, NEW.decided_at) IS DISTINCT FROM (OLD.status, OLD.decided_at) THEN
                    RAISE EXCEPTION 'concession_decided' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.ended_on IS NOT NULL AND (NEW.ended_on, NEW.end_reason) IS DISTINCT FROM (OLD.ended_on, OLD.end_reason) THEN
                    RAISE EXCEPTION 'concession_ended' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER student_concessions_rules BEFORE INSERT OR UPDATE ON student_concessions
                FOR EACH ROW EXECUTE FUNCTION student_concessions_rules();

            -- A late fee is charged under a fine head.
            CREATE OR REPLACE FUNCTION late_fee_rules_fine_head() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM fee_heads h WHERE h.id = NEW.fee_head_id AND h.kind = 'fine') THEN
                    RAISE EXCEPTION 'late_fee_head_not_fine' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER late_fee_rules_fine_head BEFORE INSERT OR UPDATE ON late_fee_rules
                FOR EACH ROW EXECUTE FUNCTION late_fee_rules_fine_head();
        SQL);

        $app = config('tenancy.roles.app');
        foreach (['concession_types', 'student_concessions', 'late_fee_rules'] as $table) {
            DB::statement("REVOKE DELETE, TRUNCATE ON {$table} FROM {$app}");
        }
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS late_fee_rules;
            DROP TABLE IF EXISTS student_concessions;
            DROP TABLE IF EXISTS concession_types;
            DROP FUNCTION IF EXISTS student_concessions_rules;
            DROP FUNCTION IF EXISTS late_fee_rules_fine_head;
        SQL);
    }
};
