<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Cancelling a receipt (decision 121, Phase 4a M4 part B; document 10, Section 3.6). A cancellation
| is asked with a reason and approved; approved, its payment is reversed: a `payment_reversals`
| row, new allocation rows of the opposite sign (the old ones never change), a reversal of the
| advance it left, and a reversing journal entry. Nothing is changed or deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('receipt_cancellations', function (Blueprint $table) {
            $table->unsignedBigInteger('receipt_id');
            $table->foreign(['school_id', 'receipt_id'])->references(['school_id', 'id'])->on('receipts');
            $table->string('reason', 300);
            $table->string('status', 10)->default('waiting');
            $table->unsignedBigInteger('requested_by');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index('receipt_id');
        });
        DB::statement("ALTER TABLE receipt_cancellations ADD CONSTRAINT receipt_cancellations_status_check CHECK (status IN ('waiting', 'approved', 'rejected', 'withdrawn') AND (status = 'waiting') = (decided_at IS NULL))");
        // One request waiting on a receipt at a time, and only one ever approved.
        DB::statement("CREATE UNIQUE INDEX receipt_cancellations_one_waiting ON receipt_cancellations (receipt_id) WHERE status = 'waiting'");
        DB::statement("CREATE UNIQUE INDEX receipt_cancellations_one_approved ON receipt_cancellations (receipt_id) WHERE status = 'approved'");

        TenantSchema::tenantTable('payment_reversals', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id');
            $table->foreign(['school_id', 'payment_id'])->references(['school_id', 'id'])->on('payments');
            $table->unsignedBigInteger('receipt_cancellation_id');
            $table->foreign(['school_id', 'receipt_cancellation_id'])->references(['school_id', 'id'])->on('receipt_cancellations');
            $table->date('reversed_on');
            $table->unsignedBigInteger('created_by');
            $table->timestampTz('created_at');
            $table->unique('payment_id');
        });

        // An allocation is reversed by a row of the opposite sign that names it.
        Schema::table('payment_allocations', function (Blueprint $table) {
            $table->unsignedBigInteger('reverses_allocation_id')->nullable();
            $table->foreign(['school_id', 'reverses_allocation_id'])->references(['school_id', 'id'])->on('payment_allocations');
            $table->unique('reverses_allocation_id');
        });
        DB::statement('ALTER TABLE payment_allocations DROP CONSTRAINT payment_allocations_check');
        DB::statement('ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_check CHECK (amount <> 0 AND (amount < 0) = (reverses_allocation_id IS NOT NULL) AND (payment_id IS NULL) <> (advance_entry_id IS NULL))');

        // What a payment left as advance is taken back by a reversal entry naming the payment.
        DB::statement('ALTER TABLE student_advance_entries DROP CONSTRAINT student_advance_entries_kind_check');
        DB::statement("ALTER TABLE student_advance_entries ADD CONSTRAINT student_advance_entries_kind_check CHECK (kind IN ('credit', 'debit', 'reversal') AND amount > 0 AND balance_after >= 0 AND (kind = 'debit') = (payment_id IS NULL))");

        DB::unprepared(<<<'SQL'
            -- A cancellation is asked as waiting, decided once, and otherwise never changes.
            CREATE OR REPLACE FUNCTION receipt_cancellations_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'waiting' THEN
                        RAISE EXCEPTION 'cancellation_starts_waiting' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.receipt_id, NEW.reason, NEW.requested_by) IS DISTINCT FROM (OLD.receipt_id, OLD.reason, OLD.requested_by)
                    OR (OLD.status <> 'waiting' AND (NEW.status, NEW.decided_at) IS DISTINCT FROM (OLD.status, OLD.decided_at)) THEN
                    RAISE EXCEPTION 'cancellation_final' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER receipt_cancellations_rules BEFORE INSERT OR UPDATE ON receipt_cancellations
                FOR EACH ROW EXECUTE FUNCTION receipt_cancellations_rules();

            -- A reversing allocation takes back exactly an allocation of the same payment.
            CREATE OR REPLACE FUNCTION payment_allocations_reversal() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.reverses_allocation_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM payment_allocations a WHERE a.id = NEW.reverses_allocation_id AND a.amount = -NEW.amount
                        AND a.fee_demand_id = NEW.fee_demand_id AND a.student_id = NEW.student_id AND a.payment_id = NEW.payment_id
                        AND a.before_accrual = NEW.before_accrual AND a.reverses_allocation_id IS NULL
                ) THEN
                    RAISE EXCEPTION 'allocation_reversal' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER payment_allocations_reversal BEFORE INSERT ON payment_allocations
                FOR EACH ROW EXECUTE FUNCTION payment_allocations_reversal();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON receipt_cancellations FROM {$app}");
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON payment_reversals FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS payment_allocations_reversal ON payment_allocations;
            DROP FUNCTION IF EXISTS payment_allocations_reversal;
            ALTER TABLE student_advance_entries DROP CONSTRAINT student_advance_entries_kind_check;
            ALTER TABLE student_advance_entries ADD CONSTRAINT student_advance_entries_kind_check CHECK (kind IN ('credit', 'debit') AND amount > 0 AND balance_after >= 0 AND (kind = 'credit') = (payment_id IS NOT NULL));
            ALTER TABLE payment_allocations DROP CONSTRAINT payment_allocations_check;
            ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_check CHECK (amount > 0 AND (payment_id IS NULL) <> (advance_entry_id IS NULL));
            ALTER TABLE payment_allocations DROP COLUMN IF EXISTS reverses_allocation_id;
            DROP TABLE IF EXISTS payment_reversals;
            DROP TABLE IF EXISTS receipt_cancellations;
            DROP FUNCTION IF EXISTS receipt_cancellations_rules;
        SQL);
    }
};
