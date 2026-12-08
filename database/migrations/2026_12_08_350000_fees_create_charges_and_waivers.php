<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Charges and waivers (decision 117, Phase 4a M3 part B). A charge added by hand to a student (an
| ID card replaced, an exam fee) is recorded as it was asked, and raised as a due through the
| charge posting API like any other module's charge; it is never changed. A waiver or write-off
| is asked for a due and approved through the approval engine; only once approved is it an
| adjustment of the due. Nothing is deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('fee_charges', function (Blueprint $table) {
            $table->unsignedBigInteger('student_enrollment_id');
            $table->foreign(['school_id', 'student_enrollment_id'])->references(['school_id', 'id'])->on('student_enrollments');
            $table->unsignedBigInteger('fee_head_id');
            $table->foreign(['school_id', 'fee_head_id'])->references(['school_id', 'id'])->on('fee_heads');
            $table->string('label', 60);
            $table->decimal('amount', 14, 2);
            $table->date('due_on');
            $table->string('reason', 300);
            $table->unsignedBigInteger('created_by');
            $table->timestampTz('created_at');
            $table->index('student_enrollment_id');
        });
        DB::statement('ALTER TABLE fee_charges ADD CONSTRAINT fee_charges_amount_check CHECK (amount > 0)');

        TenantSchema::tenantTable('demand_waivers', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_demand_id');
            $table->foreign(['school_id', 'fee_demand_id'])->references(['school_id', 'id'])->on('fee_demands');
            $table->string('kind', 10);
            $table->decimal('amount', 14, 2);
            $table->string('reason', 300);
            $table->string('status', 10)->default('waiting');
            $table->unsignedBigInteger('requested_by');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();
            $table->index('fee_demand_id');
        });
        DB::statement("ALTER TABLE demand_waivers ADD CONSTRAINT demand_waivers_kind_check CHECK (kind IN ('waiver', 'write_off') AND amount > 0)");
        DB::statement("ALTER TABLE demand_waivers ADD CONSTRAINT demand_waivers_status_check CHECK (status IN ('waiting', 'approved', 'rejected', 'withdrawn') AND (status = 'waiting') = (decided_at IS NULL))");
        // One request waiting on a due at a time.
        DB::statement("CREATE UNIQUE INDEX demand_waivers_one_waiting ON demand_waivers (fee_demand_id) WHERE status = 'waiting'");

        DB::unprepared(<<<'SQL'
            -- A waiver is asked as waiting, decided once, and otherwise never changes.
            CREATE OR REPLACE FUNCTION demand_waivers_rules() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    IF NEW.status <> 'waiting' THEN
                        RAISE EXCEPTION 'waiver_starts_waiting' USING ERRCODE = 'check_violation';
                    END IF;
                    RETURN NEW;
                END IF;
                IF (NEW.fee_demand_id, NEW.kind, NEW.amount, NEW.reason, NEW.requested_by) IS DISTINCT FROM (OLD.fee_demand_id, OLD.kind, OLD.amount, OLD.reason, OLD.requested_by) THEN
                    RAISE EXCEPTION 'waiver_final' USING ERRCODE = 'check_violation';
                END IF;
                IF OLD.status <> 'waiting' AND (NEW.status, NEW.decided_at) IS DISTINCT FROM (OLD.status, OLD.decided_at) THEN
                    RAISE EXCEPTION 'waiver_decided' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER demand_waivers_rules BEFORE INSERT OR UPDATE ON demand_waivers
                FOR EACH ROW EXECUTE FUNCTION demand_waivers_rules();
        SQL);

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON fee_charges FROM {$app}");
        DB::statement("REVOKE DELETE, TRUNCATE ON demand_waivers FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS demand_waivers;
            DROP TABLE IF EXISTS fee_charges;
            DROP FUNCTION IF EXISTS demand_waivers_rules;
        SQL);
    }
};
