<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
| The cheque register (decision 122, Phase 4a M4 part C; document 10, Sections 5 and 9). Every
| payment by cheque or demand draft has one row, written with the payment: received (in hand,
| perhaps dated ahead), deposited into one of the entity's bank accounts, then cleared or bounced.
| A cheque whose receipt is cancelled before it is deposited is returned. A bounce reverses the
| payment like a cancelled receipt, so a reversal names either the cancellation or the cheque.
| The cheque number is the payment's reference. Nothing is deleted; each step is taken once.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('cheques', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id');
            $table->foreign(['school_id', 'payment_id'])->references(['school_id', 'id'])->on('payments');
            $table->string('bank_name', 100)->nullable();
            $table->date('cheque_date');
            $table->string('status', 10)->default('received');
            $table->date('deposited_on')->nullable();
            $table->unsignedBigInteger('deposit_bank_account_id')->nullable();
            $table->foreign(['organization_id', 'deposit_bank_account_id'])->references(['organization_id', 'id'])->on('bank_accounts');
            $table->unsignedBigInteger('deposited_by')->nullable();
            $table->date('cleared_on')->nullable();
            $table->date('bounced_on')->nullable();
            $table->string('bounce_reason', 200)->nullable();
            $table->unsignedBigInteger('bounce_charge_demand_id')->nullable();
            $table->foreign(['school_id', 'bounce_charge_demand_id'])->references(['school_id', 'id'])->on('fee_demands');
            $table->unsignedBigInteger('settled_by')->nullable();
            $table->timestampsTz();
            $table->unique('payment_id');
            $table->index(['status', 'cheque_date']);
        });
        DB::statement(<<<'SQL'
            ALTER TABLE cheques ADD CONSTRAINT cheques_check CHECK (
                status IN ('received', 'deposited', 'cleared', 'bounced', 'returned')
                AND (deposited_on IS NULL) = (status IN ('received', 'returned'))
                AND (deposited_on IS NULL) = (deposit_bank_account_id IS NULL)
                AND (deposited_on IS NULL) = (deposited_by IS NULL)
                AND (deposited_on IS NULL OR deposited_on >= cheque_date)
                AND (cleared_on IS NOT NULL) = (status = 'cleared')
                AND (bounced_on IS NOT NULL) = (status = 'bounced')
                AND (bounce_reason IS NOT NULL) = (status = 'bounced')
                AND (bounce_charge_demand_id IS NULL OR status = 'bounced')
                AND (settled_by IS NOT NULL) = (status IN ('cleared', 'bounced'))
                AND (cleared_on IS NULL OR cleared_on >= deposited_on)
                AND (bounced_on IS NULL OR bounced_on >= deposited_on)
            )
        SQL);

        // Cheques taken before the register existed are in hand; the demo seeder moves its old ones on.
        $now = now();
        foreach (DB::table('payments')->whereIn('mode', ['cheque', 'dd'])->orderBy('id')->get(['id', 'organization_id', 'school_id', 'received_on']) as $p) {
            DB::table('cheques')->insert([
                'ulid' => (string) Str::ulid(), 'organization_id' => $p->organization_id, 'school_id' => $p->school_id,
                'payment_id' => $p->id, 'cheque_date' => $p->received_on, 'status' => 'received', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        // What a bounced cheque costs the family: a fine or charge head and the amount, none until set.
        Schema::table('fee_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('bounce_fee_head_id')->nullable();
            $table->foreign(['school_id', 'bounce_fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->decimal('bounce_charge', 14, 2)->nullable();
        });
        DB::statement('ALTER TABLE fee_settings ADD CONSTRAINT fee_settings_bounce_check CHECK ((bounce_fee_head_id IS NULL) = (bounce_charge IS NULL) AND (bounce_charge IS NULL OR bounce_charge > 0))');

        // A reversal is a cancelled receipt's or a bounced cheque's, never both.
        Schema::table('payment_reversals', function (Blueprint $table) {
            $table->unsignedBigInteger('receipt_cancellation_id')->nullable()->change();
            $table->unsignedBigInteger('cheque_id')->nullable();
            $table->foreign(['school_id', 'cheque_id'])->references(['school_id', 'id'])->on('cheques');
            $table->unique('cheque_id');
        });
        DB::statement('ALTER TABLE payment_reversals ADD CONSTRAINT payment_reversals_cause_check CHECK ((receipt_cancellation_id IS NULL) <> (cheque_id IS NULL))');

        DB::unprepared(<<<'SQL'
            -- A cheque is a payment's by cheque or draft, and starts in hand. After that only its
            -- status moves, once a step: in hand to deposited or returned, deposited to cleared or
            -- bounced; deposited into a bank account of the payment's entity, not before it was received.
            CREATE OR REPLACE FUNCTION cheques_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                p record;
            BEGIN
                SELECT mode, legal_entity_id, received_on INTO p FROM payments WHERE id = NEW.payment_id;
                IF TG_OP = 'INSERT' THEN
                    IF p.mode NOT IN ('cheque', 'dd') OR NEW.status <> 'received' THEN
                        RAISE EXCEPTION 'cheque_insert' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.payment_id, NEW.bank_name, NEW.cheque_date, NEW.created_at) IS DISTINCT FROM (OLD.payment_id, OLD.bank_name, OLD.cheque_date, OLD.created_at)
                    OR NOT ((OLD.status = 'received' AND NEW.status IN ('deposited', 'returned'))
                        OR (OLD.status = 'deposited' AND NEW.status IN ('cleared', 'bounced')))
                    OR (OLD.status = 'deposited' AND (NEW.deposited_on, NEW.deposit_bank_account_id, NEW.deposited_by)
                        IS DISTINCT FROM (OLD.deposited_on, OLD.deposit_bank_account_id, OLD.deposited_by)) THEN
                    RAISE EXCEPTION 'cheque_step' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.status = 'deposited' AND (NEW.deposited_on < p.received_on OR NOT EXISTS (
                    SELECT 1 FROM bank_accounts b WHERE b.id = NEW.deposit_bank_account_id AND b.legal_entity_id = p.legal_entity_id
                )) THEN
                    RAISE EXCEPTION 'cheque_deposit' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER cheques_rules BEFORE INSERT OR UPDATE ON cheques FOR EACH ROW EXECUTE FUNCTION cheques_rules();

            -- Every payment by cheque or draft is in the register by the end of its transaction.
            CREATE OR REPLACE FUNCTION payments_cheque_registered() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.mode IN ('cheque', 'dd') AND NOT EXISTS (SELECT 1 FROM cheques c WHERE c.payment_id = NEW.id) THEN
                    RAISE EXCEPTION 'cheque_missing' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NULL;
            END $$;
            CREATE CONSTRAINT TRIGGER payments_cheque_registered AFTER INSERT ON payments
                DEFERRABLE INITIALLY DEFERRED FOR EACH ROW EXECUTE FUNCTION payments_cheque_registered();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON cheques FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS payments_cheque_registered ON payments;
            DROP FUNCTION IF EXISTS payments_cheque_registered;
            ALTER TABLE payment_reversals DROP CONSTRAINT IF EXISTS payment_reversals_cause_check;
            ALTER TABLE payment_reversals DROP COLUMN IF EXISTS cheque_id;
            ALTER TABLE payment_reversals ALTER COLUMN receipt_cancellation_id SET NOT NULL;
            ALTER TABLE fee_settings DROP CONSTRAINT IF EXISTS fee_settings_bounce_check;
            ALTER TABLE fee_settings DROP COLUMN IF EXISTS bounce_fee_head_id;
            ALTER TABLE fee_settings DROP COLUMN IF EXISTS bounce_charge;
            DROP TABLE IF EXISTS cheques;
            DROP FUNCTION IF EXISTS cheques_rules;
        SQL);
    }
};
