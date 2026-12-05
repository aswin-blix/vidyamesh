<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Number series: admission numbers, receipt numbers, TC numbers, voucher numbers,
| employee codes (docs/architecture/11, section 8).
|
| The row with an empty period_key is the series itself: its format, and its counter when
| the series never resets. A series that resets yearly or per period keeps one counter row
| per period, which carries no format of its own (decision 55).
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('number_sequences', function (Blueprint $table) {
            $table->string('key', 40);
            // Points to legal_entities once that table exists (Phase 1b M4); the key is added then.
            $table->unsignedBigInteger('legal_entity_id')->nullable();
            $table->string('period_key', 20)->default('');
            $table->string('prefix', 40)->nullable();
            $table->string('suffix', 40)->nullable();
            $table->unsignedSmallInteger('padding')->nullable();
            $table->string('reset_rule', 20)->nullable();
            $table->unsignedBigInteger('next_value')->default(1);
            $table->timestampsTz();
        });

        // A series without a legal entity is still one series: NULLS NOT DISTINCT.
        DB::statement('CREATE UNIQUE INDEX number_sequences_series_unique ON number_sequences '
            .'(school_id, key, legal_entity_id, period_key) NULLS NOT DISTINCT');

        DB::statement("ALTER TABLE number_sequences ADD CONSTRAINT number_sequences_format_check CHECK (
            (period_key = '' AND prefix IS NOT NULL AND suffix IS NOT NULL AND padding BETWEEN 1 AND 12
                AND reset_rule IN ('never', 'yearly', 'per_period'))
            OR (period_key <> '' AND prefix IS NULL AND suffix IS NULL AND padding IS NULL AND reset_rule IS NULL)
        )");
        DB::statement('ALTER TABLE number_sequences ADD CONSTRAINT number_sequences_next_value_check CHECK (next_value >= 1)');

        // A number once given is never given again: the counter only moves forward.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION number_sequences_forward_only() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.next_value < OLD.next_value THEN
                    RAISE EXCEPTION 'The next number of a series can move forward, never back'
                        USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.key <> OLD.key OR NEW.period_key <> OLD.period_key
                    OR NEW.legal_entity_id IS DISTINCT FROM OLD.legal_entity_id THEN
                    RAISE EXCEPTION 'A series keeps its key, legal entity and period'
                        USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$
            SQL);
        DB::statement('CREATE TRIGGER number_sequences_forward_only BEFORE UPDATE ON number_sequences '
            .'FOR EACH ROW EXECUTE FUNCTION number_sequences_forward_only()');

        // Never deleted: a deleted counter would start again at 1.
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');
        DB::statement("REVOKE DELETE, TRUNCATE ON number_sequences FROM {$app}, {$platform}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS number_sequences');
        DB::statement('DROP FUNCTION IF EXISTS number_sequences_forward_only()');
    }
};
