<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Custom fields (docs/architecture/11, section 2; decision 64).
|
| custom_field_definitions  the extra fields a school adds to students, staff and the
|                           like. Values live in each entity's own `custom_fields` jsonb
|                           column. A field is archived, never deleted, so its data stays.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('custom_field_definitions', function (Blueprint $table) {
            $table->string('entity', 40);
            $table->string('key', 40);
            $table->string('label', 100);
            $table->string('label_local', 100)->nullable();
            $table->string('type', 20);
            // Choice fields: [{"value": "...", "label": "...", "label_local": "..."}]
            $table->jsonb('options')->nullable();
            $table->boolean('is_required')->default(false);
            $table->boolean('show_in_list')->default(false);
            $table->boolean('is_sensitive')->default(false);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->unique(['school_id', 'entity', 'key']);
            $table->index(['school_id', 'entity', 'sort_order']);
        });

        DB::statement("ALTER TABLE custom_field_definitions ADD CONSTRAINT custom_field_definitions_type_check CHECK (type IN ('text', 'long_text', 'number', 'date', 'choice', 'multi_choice', 'yes_no', 'file'))");
        DB::statement("ALTER TABLE custom_field_definitions ADD CONSTRAINT custom_field_definitions_key_check CHECK (key ~ '^[a-z][a-z0-9_]{0,39}$')");
        DB::statement("ALTER TABLE custom_field_definitions ADD CONSTRAINT custom_field_definitions_options_check CHECK ((type IN ('choice', 'multi_choice')) = (options IS NOT NULL AND jsonb_typeof(options) = 'array' AND jsonb_array_length(options) > 0))");

        // Archived, never deleted: removing a definition would orphan every value stored under its key.
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');
        DB::statement("REVOKE DELETE, TRUNCATE ON custom_field_definitions FROM {$app}, {$platform}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS custom_field_definitions');
    }
};
