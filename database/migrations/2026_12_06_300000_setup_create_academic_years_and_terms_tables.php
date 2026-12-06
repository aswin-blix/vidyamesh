<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Academic years and their terms (decision 81). School tables.
| A year moves planned → active → closed, never back; a closed year and its terms never change;
| years are never deleted, and a term only while its year is planned. Dates are date-only.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('academic_years', function (Blueprint $table) {
            $table->string('name', 20);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('status', 10)->default('planned');
            $table->boolean('is_current')->default(false);
            $table->timestampsTz();
        });

        DB::statement("ALTER TABLE academic_years ADD CONSTRAINT academic_years_status_check CHECK (status IN ('planned', 'active', 'closed'))");
        DB::statement('ALTER TABLE academic_years ADD CONSTRAINT academic_years_dates_check CHECK (ends_on > starts_on)');
        DB::statement("ALTER TABLE academic_years ADD CONSTRAINT academic_years_current_check CHECK (NOT is_current OR status = 'active')");
        DB::statement('CREATE UNIQUE INDEX academic_years_name_unique ON academic_years (school_id, lower(name))');
        DB::statement('CREATE UNIQUE INDEX academic_years_current_unique ON academic_years (school_id) WHERE is_current');
        // No two years of a school overlap. Range types give equality on the school without btree_gist.
        DB::statement('ALTER TABLE academic_years ADD CONSTRAINT academic_years_no_overlap EXCLUDE USING gist '
            ."(int8range(school_id, school_id, '[]') WITH =, daterange(starts_on, ends_on, '[]') WITH &&) DEFERRABLE INITIALLY DEFERRED");

        TenantSchema::tenantTable('terms', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->index(['school_id', 'academic_year_id']);
            $table->string('name', 50);
            $table->date('starts_on');
            $table->date('ends_on');
            $table->timestampsTz();
        });

        DB::statement('ALTER TABLE terms ADD CONSTRAINT terms_dates_check CHECK (ends_on >= starts_on)');
        DB::statement('CREATE UNIQUE INDEX terms_name_unique ON terms (academic_year_id, lower(name))');
        DB::statement('ALTER TABLE terms ADD CONSTRAINT terms_no_overlap EXCLUDE USING gist '
            ."(int8range(academic_year_id, academic_year_id, '[]') WITH =, daterange(starts_on, ends_on, '[]') WITH &&) DEFERRABLE INITIALLY DEFERRED");

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION academic_years_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF OLD.status = 'closed' THEN
                    RAISE EXCEPTION 'A closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                IF (OLD.status = 'active' AND NEW.status = 'planned') OR (OLD.status = 'planned' AND NEW.status = 'closed') THEN
                    RAISE EXCEPTION 'An academic year moves planned, active, closed, never back' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.school_id <> OLD.school_id THEN
                    RAISE EXCEPTION 'An academic year keeps its school' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER academic_years_guard BEFORE UPDATE ON academic_years FOR EACH ROW EXECUTE FUNCTION academic_years_guard()');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION terms_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            DECLARE
                year academic_years%ROWTYPE;
            BEGIN
                IF TG_OP IN ('UPDATE', 'DELETE') THEN
                    SELECT * INTO year FROM academic_years WHERE id = OLD.academic_year_id;
                    IF year.status = 'closed' THEN
                        RAISE EXCEPTION 'The terms of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                    END IF;
                    IF TG_OP = 'DELETE' THEN
                        IF year.status <> 'planned' THEN
                            RAISE EXCEPTION 'A term can be removed only while its year is planned' USING ERRCODE = 'check_violation';
                        END IF;
                        RETURN OLD;
                    END IF;
                    IF NEW.academic_year_id <> OLD.academic_year_id THEN
                        RAISE EXCEPTION 'A term keeps its academic year' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                SELECT * INTO year FROM academic_years WHERE id = NEW.academic_year_id;
                IF year.status = 'closed' THEN
                    RAISE EXCEPTION 'The terms of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                IF NEW.starts_on < year.starts_on OR NEW.ends_on > year.ends_on THEN
                    RAISE EXCEPTION 'A term lies inside its academic year' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER terms_guard BEFORE INSERT OR UPDATE OR DELETE ON terms FOR EACH ROW EXECUTE FUNCTION terms_guard()');

        // Academic records are closed, never deleted.
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON academic_years FROM {$app}");
        DB::statement("REVOKE TRUNCATE ON terms FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS terms');
        DB::statement('DROP TABLE IF EXISTS academic_years');
        DB::statement('DROP FUNCTION IF EXISTS terms_guard()');
        DB::statement('DROP FUNCTION IF EXISTS academic_years_guard()');
    }
};
