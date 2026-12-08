<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Payments, their allocation to dues, and each student's advance balance (decision 118, Phase 4a
| M3 part C; document 10, Section 3.5). A payment is money received for one legal entity, from
| one student or a family; its allocations say which dues it settled, and what was left over is a
| credit to the student's advance balance, which is later applied to dues as they fall due.
| Payments, allocations and advance entries are never changed or deleted: a cancelled receipt or
| a bounced cheque (M4) reverses them by new rows. `in_books` says whether the money was put in
| the books (not before the entity's books start: it is in the opening balances).
|
| How a school's payments settle dues: oldest due date first, or fee head priority first
| (`fee_settings`, one row a school).
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('fee_settings', function (Blueprint $table) {
            $table->string('allocation_order', 10)->default('due_date');
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestampsTz();
            $table->unique('school_id');
        });
        DB::statement("ALTER TABLE fee_settings ADD CONSTRAINT fee_settings_order_check CHECK (allocation_order IN ('due_date', 'priority'))");

        TenantSchema::tenantTable('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            // The student it was paid for; for a family, the first, who keeps what is left over.
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->unsignedBigInteger('payer_guardian_id')->nullable();
            $table->foreign(['organization_id', 'payer_guardian_id'])->references(['organization_id', 'id'])->on('guardians');
            $table->decimal('amount', 14, 2);
            $table->string('mode', 10);
            // The entity's bank account the money went into: counter UPI, NEFT, card machine, bank challan.
            $table->unsignedBigInteger('bank_account_id')->nullable();
            $table->foreign(['organization_id', 'bank_account_id'])->references(['organization_id', 'id'])->on('bank_accounts');
            $table->string('reference_no', 60)->nullable();
            $table->date('received_on');
            $table->string('idempotency_key', 80);
            $table->string('remarks', 300)->nullable();
            $table->boolean('in_books');
            $table->unsignedBigInteger('collected_by')->nullable();
            $table->timestampTz('created_at');
            $table->unique(['school_id', 'idempotency_key']);
            $table->index('student_id');
            $table->index(['legal_entity_id', 'received_on']);
        });
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_amount_check CHECK (amount > 0 AND mode IN ('cash', 'upi_qr', 'cheque', 'dd', 'neft', 'pos', 'challan'))");
        DB::statement("ALTER TABLE payments ADD CONSTRAINT payments_mode_check CHECK ((mode IN ('upi_qr', 'neft', 'pos', 'challan')) = (bank_account_id IS NOT NULL) AND (mode = 'cash' OR reference_no IS NOT NULL))");

        TenantSchema::tenantTable('student_advance_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            $table->string('kind', 10);
            $table->decimal('amount', 14, 2);
            // A credit is what a payment left over; a debit is the balance applied to dues.
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->foreign(['school_id', 'payment_id'])->references(['school_id', 'id'])->on('payments');
            $table->decimal('balance_after', 14, 2);
            $table->boolean('in_books');
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampTz('created_at');
            $table->index(['student_id', 'legal_entity_id', 'id']);
        });
        DB::statement("ALTER TABLE student_advance_entries ADD CONSTRAINT student_advance_entries_kind_check CHECK (kind IN ('credit', 'debit') AND amount > 0 AND balance_after >= 0 AND (kind = 'credit') = (payment_id IS NOT NULL))");

        TenantSchema::tenantTable('payment_allocations', function (Blueprint $table) {
            // Money from a payment, or from the advance balance.
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->foreign(['school_id', 'payment_id'])->references(['school_id', 'id'])->on('payments');
            $table->unsignedBigInteger('advance_entry_id')->nullable();
            $table->foreign(['school_id', 'advance_entry_id'])->references(['school_id', 'id'])->on('student_advance_entries');
            $table->unsignedBigInteger('fee_demand_id');
            $table->foreign(['school_id', 'fee_demand_id'])->references(['school_id', 'id'])->on('fee_demands');
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->decimal('amount', 14, 2);
            // Allocated before the due reached its accrual date: held as Fees Received in Advance until it does.
            $table->boolean('before_accrual');
            $table->timestampTz('created_at');
            $table->index('fee_demand_id');
            $table->index('payment_id');
            $table->index('advance_entry_id');
        });
        DB::statement('ALTER TABLE payment_allocations ADD CONSTRAINT payment_allocations_check CHECK (amount > 0 AND (payment_id IS NULL) <> (advance_entry_id IS NULL))');

        DB::unprepared(<<<'SQL'
            -- An advance entry follows the one before it for the student and entity: the balance
            -- goes up by a credit and down by a debit, never below nothing.
            CREATE OR REPLACE FUNCTION student_advance_entries_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE before numeric(14,2);
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'advance_final' USING ERRCODE = 'check_violation';
                END IF;
                SELECT e.balance_after INTO before FROM student_advance_entries e
                    WHERE e.student_id = NEW.student_id AND e.legal_entity_id = NEW.legal_entity_id ORDER BY e.id DESC LIMIT 1;
                IF NEW.balance_after <> COALESCE(before, 0) + (CASE WHEN NEW.kind = 'credit' THEN NEW.amount ELSE -NEW.amount END) THEN
                    RAISE EXCEPTION 'advance_balance' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.payment_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM payments p WHERE p.id = NEW.payment_id AND p.legal_entity_id = NEW.legal_entity_id
                ) THEN
                    RAISE EXCEPTION 'advance_entity' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER student_advance_entries_rules BEFORE INSERT OR UPDATE ON student_advance_entries
                FOR EACH ROW EXECUTE FUNCTION student_advance_entries_rules();

            -- Money settles a due of the same legal entity and student, and of a debit of the
            -- advance balance only that student's dues.
            CREATE OR REPLACE FUNCTION payment_allocations_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    RAISE EXCEPTION 'allocation_final' USING ERRCODE = 'check_violation';
                END IF;
                IF NOT EXISTS (SELECT 1 FROM fee_demands d WHERE d.id = NEW.fee_demand_id AND d.student_id = NEW.student_id AND d.status <> 'cancelled' AND d.legal_entity_id = COALESCE(
                        (SELECT p.legal_entity_id FROM payments p WHERE p.id = NEW.payment_id),
                        (SELECT e.legal_entity_id FROM student_advance_entries e WHERE e.id = NEW.advance_entry_id AND e.kind = 'debit' AND e.student_id = NEW.student_id))) THEN
                    RAISE EXCEPTION 'allocation_due' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER payment_allocations_rules BEFORE INSERT OR UPDATE ON payment_allocations
                FOR EACH ROW EXECUTE FUNCTION payment_allocations_rules();
        SQL);

        $app = config('tenancy.roles.app');
        foreach (['payments', 'payment_allocations', 'student_advance_entries'] as $table) {
            DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON {$table} FROM {$app}");
        }
        DB::statement("REVOKE DELETE, TRUNCATE ON fee_settings FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS payment_allocations;
            DROP TABLE IF EXISTS student_advance_entries;
            DROP TABLE IF EXISTS payments;
            DROP TABLE IF EXISTS fee_settings;
            DROP FUNCTION IF EXISTS payment_allocations_rules;
            DROP FUNCTION IF EXISTS student_advance_entries_rules;
        SQL);
    }
};
