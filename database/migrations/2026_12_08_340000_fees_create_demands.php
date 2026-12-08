<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The student ledger's dues (decision 116, Phase 4a M3 part A): a demand for each installment a
| student is charged, raised from their fee plans, and the adjustments (concessions now; waivers,
| write-offs later) that reduce it. A demand's amount and what it is for never change; one no
| longer charged is cancelled, with a reason, while nothing is paid on it. Adjustments are never
| changed: one that no longer applies is reversed by another. Nothing is deleted.
|
| Journal entries posted by the daily run have no person: `posted_by` may be empty.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('fee_demands', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->unsignedBigInteger('fee_head_id');
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            $table->string('label', 60);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();
            $table->date('accrual_on');
            $table->date('due_on');
            $table->decimal('amount', 14, 2);
            // Kept in step with the adjustments (and, from part C, the allocations) in the same transaction.
            $table->decimal('adjusted_amount', 14, 2)->default(0);
            $table->decimal('paid_amount', 14, 2)->default(0);
            $table->string('source', 10);
            $table->string('source_type', 60);
            $table->unsignedBigInteger('source_id');
            $table->string('status', 10)->default('open');
            // When its accrual date was reached, and the entry that put it in the books: none on cash
            // basis, or when it accrued before the entity's books start (it is in the opening balances).
            $table->timestampTz('accrued_at')->nullable();
            $table->unsignedBigInteger('accrual_entry_id')->nullable();
            $table->foreign(['organization_id', 'accrual_entry_id'])->references(['organization_id', 'id'])->on('journal_entries');
            $table->timestampTz('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestampsTz();
            $table->index('student_enrollment_id');
            $table->index(['student_id', 'status']);
            $table->index(['accrual_on', 'accrued_at']);
        });
        DB::statement('ALTER TABLE fee_demands ADD CONSTRAINT fee_demands_amounts_check CHECK (amount > 0 AND adjusted_amount >= 0 AND paid_amount >= 0 AND adjusted_amount + paid_amount <= amount)');
        DB::statement("ALTER TABLE fee_demands ADD CONSTRAINT fee_demands_source_check CHECK (source IN ('structure', 'charge', 'late_fee', 'arrear', 'opening'))");
        DB::statement("ALTER TABLE fee_demands ADD CONSTRAINT fee_demands_status_check CHECK (status IN ('open', 'part_paid', 'paid', 'waived', 'cancelled'))");
        DB::statement("ALTER TABLE fee_demands ADD CONSTRAINT fee_demands_cancel_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL) AND (cancelled_at IS NULL) = (cancel_reason IS NULL))");
        DB::statement('ALTER TABLE fee_demands ADD CONSTRAINT fee_demands_accrual_check CHECK (accrual_entry_id IS NULL OR accrued_at IS NOT NULL)');
        DB::statement('ALTER TABLE fee_demands ADD CONSTRAINT fee_demands_period_check CHECK ((period_start IS NULL) = (period_end IS NULL) AND (period_start IS NULL OR period_start <= period_end))');
        // One live demand a student and installment (or other source).
        DB::statement("CREATE UNIQUE INDEX fee_demands_source_unique ON fee_demands (student_enrollment_id, source_type, source_id) WHERE status <> 'cancelled'");

        TenantSchema::tenantTable('demand_adjustments', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_demand_id');
            $table->foreign(['school_id', 'fee_demand_id'])->references(['school_id', 'id'])->on('fee_demands');
            $table->string('kind', 10);
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('student_concession_id')->nullable();
            $table->foreign(['school_id', 'student_concession_id'])->references(['school_id', 'id'])->on('student_concessions');
            // A reversal names the adjustment it undoes, once.
            $table->unsignedBigInteger('reverses_id')->nullable();
            $table->foreign(['school_id', 'reverses_id'])->references(['school_id', 'id'])->on('demand_adjustments');
            $table->string('reason', 300);
            $table->unsignedBigInteger('approval_request_id')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampTz('created_at');
            $table->index('fee_demand_id');
        });
        DB::statement("ALTER TABLE demand_adjustments ADD CONSTRAINT demand_adjustments_kind_check CHECK (kind IN ('concession', 'waiver', 'write_off', 'reversal') AND amount > 0)");
        DB::statement("ALTER TABLE demand_adjustments ADD CONSTRAINT demand_adjustments_reversal_check CHECK ((kind = 'reversal') = (reverses_id IS NOT NULL) AND (kind = 'concession') = (student_concession_id IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX demand_adjustments_reversed_once ON demand_adjustments (reverses_id) WHERE reverses_id IS NOT NULL');

        DB::unprepared(<<<'SQL'
            -- A demand starts open with nothing on it; what it is for and how much never change; it
            -- is cancelled only while nothing is paid on it, and then stays cancelled; its accrual is
            -- recorded once.
            CREATE OR REPLACE FUNCTION fee_demands_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'open' OR NEW.adjusted_amount <> 0 OR NEW.paid_amount <> 0 OR NEW.accrued_at IS NOT NULL OR NEW.accrual_entry_id IS NOT NULL THEN
                        RAISE EXCEPTION 'demand_starts_open' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.student_id, NEW.student_enrollment_id, NEW.academic_year_id, NEW.fee_head_id, NEW.legal_entity_id, NEW.label, NEW.period_start,
                    NEW.period_end, NEW.accrual_on, NEW.due_on, NEW.amount, NEW.source, NEW.source_type, NEW.source_id)
                    IS DISTINCT FROM (OLD.student_id, OLD.student_enrollment_id, OLD.academic_year_id, OLD.fee_head_id, OLD.legal_entity_id, OLD.label, OLD.period_start,
                    OLD.period_end, OLD.accrual_on, OLD.due_on, OLD.amount, OLD.source, OLD.source_type, OLD.source_id) THEN
                    RAISE EXCEPTION 'demand_final' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status = 'cancelled' AND ROW(NEW.*) IS DISTINCT FROM ROW(OLD.*) THEN
                    RAISE EXCEPTION 'demand_cancelled' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = 'cancelled' AND NEW.paid_amount > 0 THEN
                    RAISE EXCEPTION 'demand_paid' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.accrued_at IS NOT NULL AND (NEW.accrued_at, NEW.accrual_entry_id) IS DISTINCT FROM (OLD.accrued_at, OLD.accrual_entry_id) THEN
                    RAISE EXCEPTION 'demand_accrued' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fee_demands_rules BEFORE INSERT OR UPDATE ON fee_demands
                FOR EACH ROW EXECUTE FUNCTION fee_demands_rules();

            -- Adjustments are never changed; a reversal undoes an adjustment of its own demand.
            CREATE OR REPLACE FUNCTION demand_adjustments_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'adjustment_final' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.reverses_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM demand_adjustments a WHERE a.id = NEW.reverses_id AND a.fee_demand_id = NEW.fee_demand_id AND a.kind <> 'reversal' AND a.amount = NEW.amount
                ) THEN
                    RAISE EXCEPTION 'adjustment_reversal' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER demand_adjustments_rules BEFORE INSERT OR UPDATE ON demand_adjustments
                FOR EACH ROW EXECUTE FUNCTION demand_adjustments_rules();
        SQL);

        $app = config('tenancy.roles.app');
        foreach (['fee_demands', 'demand_adjustments'] as $table) {
            DB::statement("REVOKE DELETE, TRUNCATE ON {$table} FROM {$app}");
        }

        DB::statement('ALTER TABLE journal_entries ALTER COLUMN posted_by DROP NOT NULL');
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS demand_adjustments;
            DROP TABLE IF EXISTS fee_demands;
            DROP FUNCTION IF EXISTS demand_adjustments_rules;
            DROP FUNCTION IF EXISTS fee_demands_rules;
        SQL);
        DB::statement('ALTER TABLE journal_entries ALTER COLUMN posted_by SET NOT NULL');
    }
};
