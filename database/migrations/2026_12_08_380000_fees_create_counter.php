<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| The fee counter (decision 120, Phase 4a M4 part A; document 10, Sections 3.6 and 10). A person
| collecting fees opens a cashier session with the cash in the drawer; every payment taken at the
| counter belongs to it. Each payment gets a receipt, numbered in its legal entity's series for
| the financial year, printed through the document engine. Closing a session (part D) adds its
| own columns. A receipt is never deleted; cancelling it (part B) changes only its status.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('cashier_sessions', function (Blueprint $table) {
            $table->unsignedBigInteger('cashier_user_id');
            $table->timestampTz('opened_at');
            $table->decimal('opening_cash', 14, 2);
            $table->string('status', 10)->default('open');
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();
            $table->index(['cashier_user_id', 'opened_at']);
        });
        DB::statement("ALTER TABLE cashier_sessions ADD CONSTRAINT cashier_sessions_check CHECK (opening_cash >= 0 AND status IN ('open', 'closed') AND (status = 'closed') = (closed_at IS NOT NULL))");
        // One open session a person, in each school.
        DB::statement("CREATE UNIQUE INDEX cashier_sessions_one_open ON cashier_sessions (school_id, cashier_user_id) WHERE status = 'open'");

        Schema::table('payments', function (Blueprint $table) {
            $table->unsignedBigInteger('cashier_session_id')->nullable();
            $table->foreign(['school_id', 'cashier_session_id'])->references(['school_id', 'id'])->on('cashier_sessions');
            $table->index('cashier_session_id');
        });

        TenantSchema::tenantTable('receipts', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_id');
            $table->foreign(['school_id', 'payment_id'])->references(['school_id', 'id'])->on('payments');
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->unsignedBigInteger('legal_entity_id');
            $table->foreign(['organization_id', 'legal_entity_id'])->references(['organization_id', 'id'])->on('legal_entities');
            // The Indian financial year of the day the money was received, such as 2026-27.
            $table->string('financial_year', 7);
            $table->string('receipt_no', 60);
            $table->decimal('amount', 14, 2);
            $table->unsignedBigInteger('generated_document_id');
            $table->foreign(['school_id', 'generated_document_id'])->references(['school_id', 'id'])->on('generated_documents');
            $table->string('status', 10)->default('issued');
            $table->unsignedBigInteger('issued_by')->nullable();
            $table->timestampTz('issued_at');
            $table->unique('payment_id');
            $table->unique(['school_id', 'legal_entity_id', 'receipt_no']);
            $table->index(['legal_entity_id', 'financial_year']);
        });
        DB::statement("ALTER TABLE receipts ADD CONSTRAINT receipts_check CHECK (amount > 0 AND status IN ('issued', 'cancelled'))");
        DB::unprepared(<<<'SQL'
            -- A receipt is final: only its status may change, from issued to cancelled (part B).
            CREATE OR REPLACE FUNCTION receipts_final() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF (to_jsonb(NEW) - 'status') <> (to_jsonb(OLD) - 'status') OR OLD.status <> 'issued' THEN
                    RAISE EXCEPTION 'receipt_final' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER receipts_final BEFORE UPDATE ON receipts FOR EACH ROW EXECUTE FUNCTION receipts_final();
            -- A payment taken at the counter belongs to an open session.
            CREATE OR REPLACE FUNCTION payments_session_open() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF NEW.cashier_session_id IS NOT NULL AND NOT EXISTS (
                    SELECT 1 FROM cashier_sessions s WHERE s.id = NEW.cashier_session_id AND s.status = 'open'
                ) THEN
                    RAISE EXCEPTION 'session_closed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END $$;
            CREATE TRIGGER payments_session_open BEFORE INSERT ON payments FOR EACH ROW EXECUTE FUNCTION payments_session_open();
        SQL);
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON cashier_sessions FROM {$app}");
        DB::statement("REVOKE DELETE, TRUNCATE ON receipts FROM {$app}");
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            DROP TABLE IF EXISTS receipts;
            DROP TRIGGER IF EXISTS payments_session_open ON payments;
            DROP FUNCTION IF EXISTS payments_session_open;
            DROP FUNCTION IF EXISTS receipts_final;
            ALTER TABLE payments DROP COLUMN IF EXISTS cashier_session_id;
            DROP TABLE IF EXISTS cashier_sessions;
        SQL);
    }
};
