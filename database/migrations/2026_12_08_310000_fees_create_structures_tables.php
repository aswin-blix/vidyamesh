<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Fee structures and their installments (decision 112, Phase 4a M2 part B). A structure belongs to
| an academic year, says which students it applies to, and lists each fee head's installments.
| It is a draft until the Principal approves it; an approved structure is final: its installments
| are never changed or removed, and it is never deleted, only archived. A change is made in a
| revision that replaces it once approved.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('fee_structures', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->string('name', 80);
            // {classes: [ids], streams: [ids], mediums: [codes], admission: all|new|continuing, rte: all|only|none}
            $table->jsonb('applies_to');
            $table->string('status', 12)->default('draft');
            // The approved structure this one replaces when it is approved.
            $table->unsignedBigInteger('replaces_id')->nullable();
            $table->foreign(['school_id', 'replaces_id'])->references(['school_id', 'id'])->on('fee_structures');
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE fee_structures ADD CONSTRAINT fee_structures_status_check CHECK (status IN ('draft', 'approved'))");
        DB::statement("ALTER TABLE fee_structures ADD CONSTRAINT fee_structures_approved_check CHECK ((status = 'approved') = (approved_at IS NOT NULL))");
        DB::statement('CREATE UNIQUE INDEX fee_structures_name_unique ON fee_structures (school_id, academic_year_id, lower(name)) WHERE archived_at IS NULL');

        TenantSchema::tenantTable('fee_structure_items', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_structure_id');
            $table->foreign(['school_id', 'fee_structure_id'])->references(['school_id', 'id'])->on('fee_structures');
            $table->unsignedBigInteger('fee_head_id');
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->string('label', 40);
            // The period the installment covers: its first day is when it accrues (document 10, Section 3.1).
            $table->date('period_start');
            $table->date('period_end');
            $table->date('due_on');
            $table->decimal('amount', 14, 2);
            $table->timestampsTz();
            $table->index(['fee_structure_id', 'fee_head_id']);
        });
        DB::statement('ALTER TABLE fee_structure_items ADD CONSTRAINT fee_structure_items_amount_check CHECK (amount > 0)');
        DB::statement('ALTER TABLE fee_structure_items ADD CONSTRAINT fee_structure_items_period_check CHECK (period_start <= period_end AND due_on <= period_end)');

        DB::unprepared(<<<'SQL'
            -- Installments change only while their structure is a draft that is not archived.
            CREATE OR REPLACE FUNCTION fee_structure_items_draft_only() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                structure_ids bigint[];
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    structure_ids := ARRAY[NEW.fee_structure_id];
                ELSIF TG_OP = 'UPDATE' THEN
                    structure_ids := ARRAY[OLD.fee_structure_id, NEW.fee_structure_id];
                ELSE
                    structure_ids := ARRAY[OLD.fee_structure_id];
                END IF;
                IF EXISTS (SELECT 1 FROM fee_structures s WHERE s.id = ANY(structure_ids) AND (s.status <> 'draft' OR s.archived_at IS NOT NULL)) THEN
                    RAISE EXCEPTION 'fee_structure_not_draft' USING ERRCODE = 'check_violation';
                END IF;
                IF TG_OP = 'DELETE' THEN
                    RETURN OLD;
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fee_structure_items_draft_only BEFORE INSERT OR UPDATE OR DELETE ON fee_structure_items
                FOR EACH ROW EXECUTE FUNCTION fee_structure_items_draft_only();

            -- An approved structure stays approved, for its year, its students and under its name.
            CREATE OR REPLACE FUNCTION fee_structures_final() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.status = 'approved' AND (NEW.status, NEW.name, NEW.applies_to, NEW.academic_year_id, NEW.replaces_id, NEW.approved_at, NEW.approved_by)
                    IS DISTINCT FROM (OLD.status, OLD.name, OLD.applies_to, OLD.academic_year_id, OLD.replaces_id, OLD.approved_at, OLD.approved_by) THEN
                    RAISE EXCEPTION 'fee_structure_approved' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status = 'draft' AND NEW.academic_year_id <> OLD.academic_year_id THEN
                    RAISE EXCEPTION 'fee_structure_year_fixed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER fee_structures_final BEFORE UPDATE ON fee_structures
                FOR EACH ROW EXECUTE FUNCTION fee_structures_final();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON fee_structures FROM {$app}");
        DB::statement("REVOKE TRUNCATE ON fee_structure_items FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS fee_structure_items;
            DROP TABLE IF EXISTS fee_structures;
            DROP FUNCTION IF EXISTS fee_structure_items_draft_only;
            DROP FUNCTION IF EXISTS fee_structures_final;
        SQL);
    }
};
