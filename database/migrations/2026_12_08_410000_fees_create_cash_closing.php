<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Day-end closing (decision 123, Phase 4a M4 part D; document 10, Section 10). A person closes their
| counter session with the cash counted by denomination; what the session should hold is kept
| beside it, and a difference needs a reason. A closed session is final. Cash taken to the bank is
| recorded as a cash deposit of a legal entity, into one of its bank accounts, which posts the
| cash-to-bank entry; a deposit is never changed or deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cashier_sessions', function (Blueprint $table) {
            // Opening cash and the session's cash payments still standing, worked out at close.
            $table->decimal('expected_cash', 14, 2)->nullable();
            $table->decimal('counted_cash', 14, 2)->nullable();
            // Pieces of each note and coin counted, such as {"500": 12, "10": 3}.
            $table->jsonb('denominations')->nullable();
            // What the session took in each mode, as it stood at close: {"cash": {"count": 3, "amount": "4500.00"}}.
            $table->jsonb('closing_totals')->nullable();
            $table->text('difference_reason')->nullable();
        });
        DB::statement('ALTER TABLE cashier_sessions DROP CONSTRAINT cashier_sessions_check');
        DB::statement(<<<'SQL'
            ALTER TABLE cashier_sessions ADD CONSTRAINT cashier_sessions_check CHECK (
                opening_cash >= 0 AND status IN ('open', 'closed')
                AND (status = 'closed') = (closed_at IS NOT NULL)
                AND (status = 'closed') = (expected_cash IS NOT NULL)
                AND (status = 'closed') = (counted_cash IS NOT NULL)
                AND (status = 'closed') = (denominations IS NOT NULL)
                AND (status = 'closed') = (closing_totals IS NOT NULL)
                AND (counted_cash IS NULL OR counted_cash >= 0)
                AND (counted_cash IS NULL OR counted_cash = expected_cash OR length(trim(coalesce(difference_reason, ''))) > 0)
            )
        SQL);

        TenantSchema::tenantTable('cash_deposits', function (Blueprint $table) {
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            $table->unsignedBigInteger('bank_account_id');
            $table->foreign(['organization_id', 'bank_account_id'])->references(['organization_id', 'id'])->on('bank_accounts');
            $table->date('deposited_on');
            $table->decimal('amount', 14, 2);
            $table->string('slip_no', 40);
            $table->foreignId('slip_file_id')->nullable()->constrained('files');
            $table->text('remarks')->nullable();
            // In the entity's books: it has a basis and its books had started on the day.
            $table->boolean('in_books');
            $table->unsignedBigInteger('deposited_by');
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'deposited_on']);
        });
        DB::statement('ALTER TABLE cash_deposits ADD CONSTRAINT cash_deposits_check CHECK (amount > 0 AND length(trim(slip_no)) > 0)');

        DB::unprepared(<<<'SQL'
            -- A session is closed once, with its count; after that nothing about it changes, and it is never reopened.
            CREATE OR REPLACE FUNCTION cashier_sessions_final() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.status = 'closed'
                    OR (NEW.cashier_user_id, NEW.opened_at, NEW.opening_cash) IS DISTINCT FROM (OLD.cashier_user_id, OLD.opened_at, OLD.opening_cash) THEN
                    RAISE EXCEPTION 'session_final' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER cashier_sessions_final BEFORE UPDATE ON cashier_sessions FOR EACH ROW EXECUTE FUNCTION cashier_sessions_final();

            -- A payment taken at the counter belongs to an open session. The session row is held while
            -- the payment is written, so a close waits for a payment going in, and a payment after the
            -- close is refused.
            CREATE OR REPLACE FUNCTION payments_session_open() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.cashier_session_id IS NOT NULL THEN
                    PERFORM 1 FROM cashier_sessions s WHERE s.id = NEW.cashier_session_id AND s.status = 'open' FOR SHARE;
                    IF NOT FOUND THEN
                        RAISE EXCEPTION 'session_closed' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END $$;

            -- A deposit goes into a bank account of its own entity.
            CREATE OR REPLACE FUNCTION cash_deposits_bank() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM bank_accounts b WHERE b.id = NEW.bank_account_id AND b.legal_entity_id = NEW.legal_entity_id) THEN
                    RAISE EXCEPTION 'deposit_bank' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER cash_deposits_bank BEFORE INSERT ON cash_deposits FOR EACH ROW EXECUTE FUNCTION cash_deposits_bank();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON cash_deposits FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS cash_deposits;
            DROP FUNCTION IF EXISTS cash_deposits_bank;
            DROP TRIGGER IF EXISTS cashier_sessions_final ON cashier_sessions;
            DROP FUNCTION IF EXISTS cashier_sessions_final;
            CREATE OR REPLACE FUNCTION payments_session_open() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.cashier_session_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM cashier_sessions s WHERE s.id = NEW.cashier_session_id AND s.status = 'open'
                ) THEN
                    RAISE EXCEPTION 'session_closed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            ALTER TABLE cashier_sessions DROP CONSTRAINT IF EXISTS cashier_sessions_check;
            ALTER TABLE cashier_sessions DROP COLUMN IF EXISTS expected_cash, DROP COLUMN IF EXISTS counted_cash,
                DROP COLUMN IF EXISTS denominations, DROP COLUMN IF EXISTS closing_totals, DROP COLUMN IF EXISTS difference_reason;
            ALTER TABLE cashier_sessions ADD CONSTRAINT cashier_sessions_check CHECK (opening_cash >= 0 AND status IN ('open', 'closed') AND (status = 'closed') = (closed_at IS NOT NULL));
        SQL);
    }
};
