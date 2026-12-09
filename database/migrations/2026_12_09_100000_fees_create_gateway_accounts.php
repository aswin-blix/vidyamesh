<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Online collection (decision 124, Phase 4a M5 part A; document 12, Section 3): a legal entity's
| own merchant account with a payment gateway, Razorpay first. The key secret and the webhook
| secret are stored encrypted with the application key and never sent back to the screen. One
| active account an entity in a school; connecting another ends the one before. Settlements
| arrive in the bank account named here. Never deleted: a gateway account is ended.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('gateway_accounts', function (Blueprint $table) {
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            // razorpay, or fake (a stand-in that takes no money, refused in production).
            $table->string('provider', 20);
            $table->string('key_id', 100);
            $table->text('key_secret');
            $table->text('webhook_secret');
            $table->unsignedBigInteger('settlement_bank_account_id');
            $table->foreign(['organization_id', 'settlement_bank_account_id'])->references(['organization_id', 'id'])->on('bank_accounts');
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('connected_by');
            $table->timestampTz('checked_at');
            $table->timestampTz('ended_at')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE gateway_accounts ADD CONSTRAINT gateway_accounts_check CHECK (provider IN ('razorpay', 'fake') AND is_active = (ended_at IS NULL))");
        DB::statement('CREATE UNIQUE INDEX gateway_accounts_one_active ON gateway_accounts (school_id, legal_entity_id) WHERE is_active');
        DB::unprepared(<<<'SQL'
            -- Settlements go into a bank account of the same entity.
            CREATE OR REPLACE FUNCTION gateway_accounts_bank() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM bank_accounts b WHERE b.id = NEW.settlement_bank_account_id AND b.legal_entity_id = NEW.legal_entity_id) THEN
                    RAISE EXCEPTION 'gateway_bank' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER gateway_accounts_bank BEFORE INSERT OR UPDATE ON gateway_accounts FOR EACH ROW EXECUTE FUNCTION gateway_accounts_bank();
        SQL);
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON gateway_accounts FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS gateway_accounts;
            DROP FUNCTION IF EXISTS gateway_accounts_bank;
        SQL);
    }
};
