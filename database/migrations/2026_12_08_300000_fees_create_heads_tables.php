<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Fee groups and fee heads (decision 111, Phase 4a M2 part A). School tables of the Fees module.
| A head says what a fee is, whom it is collected for (a legal entity), which of the entity's bank
| accounts it settles to, and which account of the entity's books it is posted to. Nothing is
| deleted: groups and heads are archived.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('fee_groups', function (Blueprint $table) {
            $table->string('name', 60);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('CREATE UNIQUE INDEX fee_groups_name_unique ON fee_groups (school_id, lower(name)) WHERE archived_at IS NULL');

        TenantSchema::tenantTable('fee_heads', function (Blueprint $table) {
            $table->string('name', 80);
            // The name in the school's regional language, for receipts.
            $table->string('name_local', 80)->nullable();
            $table->string('code', 12)->nullable();
            $table->unsignedBigInteger('fee_group_id')->nullable();
            $table->foreign(['school_id', 'fee_group_id'])->references(['school_id', 'id'])->on('fee_groups');
            $table->string('kind', 20);
            // Whom the fee is collected for, the account it settles to, and where the books take it.
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            $table->unsignedBigInteger('bank_account_id');
            $table->foreign(['organization_id', 'bank_account_id'])->references(['organization_id', 'id'])->on('bank_accounts');
            $table->unsignedBigInteger('account_id');
            $table->foreign(['organization_id', 'account_id'])->references(['organization_id', 'id'])->on('accounts');
            // Null: not taxable (most school fees are exempt).
            $table->decimal('gst_rate', 5, 2)->nullable();
            $table->boolean('is_optional')->default(false);
            $table->boolean('is_pro_rated')->default(false);
            // Lower is settled first among demands due the same day (document 10, Section 3.5).
            $table->unsignedSmallInteger('allocation_priority')->default(100);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE fee_heads ADD CONSTRAINT fee_heads_kind_check CHECK (kind IN ('recurring', 'one_time', 'deposit', 'fine', 'charge'))");
        DB::statement('ALTER TABLE fee_heads ADD CONSTRAINT fee_heads_gst_check CHECK (gst_rate IS NULL OR gst_rate IN (0, 5, 12, 18))');
        DB::statement('ALTER TABLE fee_heads ADD CONSTRAINT fee_heads_priority_check CHECK (allocation_priority BETWEEN 1 AND 999)');
        // Only a fee charged by the period can be charged for part of the year.
        DB::statement("ALTER TABLE fee_heads ADD CONSTRAINT fee_heads_pro_rata_check CHECK (NOT is_pro_rated OR kind = 'recurring')");
        DB::statement('CREATE UNIQUE INDEX fee_heads_name_unique ON fee_heads (school_id, lower(name)) WHERE archived_at IS NULL');
        DB::statement('CREATE UNIQUE INDEX fee_heads_code_unique ON fee_heads (school_id, lower(code)) WHERE archived_at IS NULL AND code IS NOT NULL');

        // The bank account and the books' account are the entity's own; a deposit is held as a
        // liability, every other fee is income.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION fee_heads_check() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                acc record;
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM bank_accounts b WHERE b.id = NEW.bank_account_id AND b.legal_entity_id = NEW.legal_entity_id) THEN
                    RAISE EXCEPTION 'fee_head_bank_account_invalid' USING ERRCODE = 'check_violation';
                END IF;
                SELECT a.legal_entity_id, a.kind, a.is_group INTO acc FROM accounts a WHERE a.id = NEW.account_id;
                IF acc.legal_entity_id IS DISTINCT FROM NEW.legal_entity_id OR acc.is_group
                   OR acc.kind <> (CASE WHEN NEW.kind = 'deposit' THEN 'liability' ELSE 'income' END) THEN
                    RAISE EXCEPTION 'fee_head_account_invalid' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fee_heads_check BEFORE INSERT OR UPDATE OF legal_entity_id, bank_account_id, account_id, kind ON fee_heads
                FOR EACH ROW EXECUTE FUNCTION fee_heads_check();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON fee_groups, fee_heads FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS fee_heads;
            DROP TABLE IF EXISTS fee_groups;
            DROP FUNCTION IF EXISTS fee_heads_check;
        SQL);
    }
};
