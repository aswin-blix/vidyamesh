<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The school's own lists for its academic structure (decision 85, part A): classes, streams,
| shifts, houses and rooms. School tables. Nothing here is deleted: an item is archived and can
| be brought back, and a name is unique only among the items not archived.
*/
return new class extends Migration
{
    private const TABLES = ['school_classes', 'streams', 'shifts', 'houses', 'rooms'];

    public function up(): void
    {
        TenantSchema::tenantTable('school_classes', function (Blueprint $table) {
            $table->string('name', 50);
            $table->string('code', 10);
            $table->string('stage', 20);
            // For ordering and promotion: Pre-KG -2, LKG -1, UKG 0, then Class 1 to 12.
            $table->smallInteger('level');
            $table->unsignedBigInteger('next_class_id')->nullable();
            $table->foreign(['school_id', 'next_class_id'])->references(['school_id', 'id'])->on('school_classes');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE school_classes ADD CONSTRAINT school_classes_stage_check CHECK (stage IN ('pre_primary', 'primary', 'middle', 'secondary', 'senior_secondary'))");
        DB::statement('ALTER TABLE school_classes ADD CONSTRAINT school_classes_level_check CHECK (level BETWEEN -5 AND 12)');
        DB::statement('ALTER TABLE school_classes ADD CONSTRAINT school_classes_next_check CHECK (next_class_id IS DISTINCT FROM id)');
        DB::statement('CREATE UNIQUE INDEX school_classes_code_unique ON school_classes (school_id, lower(code)) WHERE archived_at IS NULL');

        TenantSchema::tenantTable('streams', function (Blueprint $table) {
            $table->string('name', 50);
            $table->string('code', 10)->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });

        TenantSchema::tenantTable('shifts', function (Blueprint $table) {
            $table->string('name', 50);
            $table->time('starts_at');
            $table->time('ends_at');
            // Marks after this time count as late; attendance (Phase 3) reads it.
            $table->time('attendance_cutoff_at')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_times_check CHECK (ends_at > starts_at)');
        DB::statement('ALTER TABLE shifts ADD CONSTRAINT shifts_cutoff_check CHECK (attendance_cutoff_at IS NULL OR attendance_cutoff_at BETWEEN starts_at AND ends_at)');

        TenantSchema::tenantTable('houses', function (Blueprint $table) {
            $table->string('name', 50);
            $table->char('colour', 7);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE houses ADD CONSTRAINT houses_colour_check CHECK (colour ~ '^#[0-9a-f]{6}$')");

        TenantSchema::tenantTable('rooms', function (Blueprint $table) {
            $table->string('name', 50);
            $table->string('kind', 20);
            $table->unsignedSmallInteger('capacity')->nullable();
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE rooms ADD CONSTRAINT rooms_kind_check CHECK (kind IN ('classroom', 'lab', 'hall'))");
        DB::statement('ALTER TABLE rooms ADD CONSTRAINT rooms_capacity_check CHECK (capacity IS NULL OR capacity BETWEEN 1 AND 2000)');

        $app = config('tenancy.roles.app');
        foreach (self::TABLES as $name) {
            DB::statement("CREATE UNIQUE INDEX {$name}_name_unique ON {$name} (school_id, lower(name)) WHERE archived_at IS NULL");
            DB::statement("REVOKE DELETE, TRUNCATE ON {$name} FROM {$app}");
        }
    }

    public function down(): void
    {
        foreach (array_reverse(self::TABLES) as $name) {
            DB::statement("DROP TABLE IF EXISTS {$name}");
        }
    }
};
