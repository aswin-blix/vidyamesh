<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The sections of each academic year (decision 85, part B). A school table. A section keeps its
| year and class; nothing in a closed year changes; sections are archived, never deleted.
| The class teacher comes with staff (Phase 2 M3).
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('sections', function (Blueprint $table) {
            $table->unsignedBigInteger('academic_year_id');
            $table->foreign(['school_id', 'academic_year_id'])->references(['school_id', 'id'])->on('academic_years');
            $table->unsignedBigInteger('school_class_id');
            $table->foreign(['school_id', 'school_class_id'])->references(['school_id', 'id'])->on('school_classes');
            $table->unsignedBigInteger('stream_id')->nullable();
            $table->foreign(['school_id', 'stream_id'])->references(['school_id', 'id'])->on('streams');
            $table->string('name', 20);
            $table->unsignedBigInteger('shift_id')->nullable();
            $table->foreign(['school_id', 'shift_id'])->references(['school_id', 'id'])->on('shifts');
            // The language of instruction, as an ISO 639-1 code.
            $table->string('medium', 5);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->unsignedBigInteger('room_id')->nullable();
            $table->foreign(['school_id', 'room_id'])->references(['school_id', 'id'])->on('rooms');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'academic_year_id', 'school_class_id']);
        });

        // The list of App\Modules\SchoolSetup\Structure\Mediums when this was written; a new medium needs a new migration.
        DB::statement("ALTER TABLE sections ADD CONSTRAINT sections_medium_check CHECK (medium IN ('en', 'ta', 'hi', 'te', 'kn', 'ml', 'mr', 'bn', 'gu', 'pa', 'or', 'ur'))");
        DB::statement('ALTER TABLE sections ADD CONSTRAINT sections_capacity_check CHECK (capacity IS NULL OR capacity BETWEEN 1 AND 200)');
        // One section of a name per class and stream in a year, among those not archived.
        DB::statement('CREATE UNIQUE INDEX sections_name_unique ON sections (academic_year_id, school_class_id, coalesce(stream_id, 0), lower(name)) WHERE archived_at IS NULL');
        // A room holds one section per shift in a year.
        DB::statement('CREATE UNIQUE INDEX sections_room_unique ON sections (academic_year_id, room_id, coalesce(shift_id, 0)) WHERE archived_at IS NULL AND room_id IS NOT NULL');

        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION sections_guard() RETURNS trigger LANGUAGE plpgsql AS $$
            BEGIN
                IF TG_OP = 'UPDATE' THEN
                    IF NEW.academic_year_id <> OLD.academic_year_id OR NEW.school_class_id <> OLD.school_class_id THEN
                        RAISE EXCEPTION 'A section keeps its academic year and class' USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                IF (SELECT status FROM academic_years WHERE id = NEW.academic_year_id) = 'closed' THEN
                    RAISE EXCEPTION 'The sections of a closed academic year cannot be changed' USING ERRCODE = 'check_violation';
                END IF;
                RETURN NEW;
            END;
            $$
        SQL);
        DB::statement('CREATE TRIGGER sections_guard BEFORE INSERT OR UPDATE ON sections FOR EACH ROW EXECUTE FUNCTION sections_guard()');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON sections FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS sections');
        DB::statement('DROP FUNCTION IF EXISTS sections_guard()');
    }
};
