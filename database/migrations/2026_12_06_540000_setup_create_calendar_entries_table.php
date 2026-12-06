<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The school calendar (decisions 85, 89, part E). Each academic year has its weekly offs, such as
| every Sunday and the second and fourth Saturdays; the calendar entries of a year are holidays,
| working days in place of an off day, events and sudden closures, each over one or more days,
| for the whole school or some classes. Entries are cancelled, never deleted; nothing in a
| closed year changes (the academic year's own guard covers its weekly offs).
*/
return new class extends Migration
{
    public function up(): void
    {
        // days: ISO weekdays off every week (1 Monday … 7 Sunday); saturdays: which Saturdays of a month are off (1 … 5).
        DB::statement(<<<'SQL'
            ALTER TABLE academic_years ADD COLUMN weekly_offs jsonb NOT NULL DEFAULT '{"days": [7], "saturdays": []}'
                CONSTRAINT academic_years_weekly_offs_check CHECK (jsonb_typeof(weekly_offs->'days') = 'array' AND jsonb_typeof(weekly_offs->'saturdays') = 'array')
        SQL);

        TenantSchema::tenantTable('calendar_entries', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->string('kind', 20);
            $table->string('title', 120);
            $table->date('starts_on');
            $table->date('ends_on');
            // Null: the whole school. Otherwise the IDs of the classes it is for (classes are never deleted).
            $table->jsonb('applies_to')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'academic_year_id', 'starts_on']);
        });
        DB::statement("ALTER TABLE calendar_entries ADD CONSTRAINT calendar_entries_kind_check CHECK (kind IN ('holiday', 'working_day', 'event', 'closure'))");
        DB::statement('ALTER TABLE calendar_entries ADD CONSTRAINT calendar_entries_dates_check CHECK (ends_on >= starts_on)');
        DB::statement("ALTER TABLE calendar_entries ADD CONSTRAINT calendar_entries_applies_to_check CHECK (applies_to IS NULL OR (jsonb_typeof(applies_to) = 'array' AND jsonb_array_length(applies_to) > 0))");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION calendar_entries_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                year academic_years%ROWTYPE;
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.academic_year_id <> OLD.academic_year_id THEN
                        RAISE EXCEPTION 'A calendar entry keeps its academic year' USING ERRCODE = 'check_violation';
                    END IF;
                    IF OLD.cancelled_at IS NOT NULL THEN
                        RAISE EXCEPTION 'A cancelled calendar entry does not change' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                SELECT * INTO year FROM academic_years WHERE id = NEW.academic_year_id;
                IF year.status = 'closed' THEN
                    RAISE EXCEPTION 'The calendar of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.starts_on < year.starts_on OR NEW.ends_on > year.ends_on THEN
                    RAISE EXCEPTION 'A calendar entry lies inside its academic year' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER calendar_entries_guard BEFORE INSERT OR UPDATE ON calendar_entries FOR EACH ROW EXECUTE FUNCTION calendar_entries_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON calendar_entries FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS calendar_entries');
        DB::statement('DROP FUNCTION IF EXISTS calendar_entries_guard()');
        DB::statement('ALTER TABLE academic_years DROP COLUMN IF EXISTS weekly_offs');
    }
};
