<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The school's own choice of modules (decision 80). One row for each stretch of time a
| module, or a switchable part of one, was on in a school. A feature is on while it has a
| row with no end. Never deleted: the rows are also the record of what the school used.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('school_feature_periods', function (Blueprint $table) {
            // A module's key, or a plan flag marked `'school' => true`.
            $table->string('feature', 60);
            $table->timestampTz('started_at');
            $table->unsignedBigInteger('started_by')->nullable();
            $table->timestampTz('ended_at')->nullable();
            $table->unsignedBigInteger('ended_by')->nullable();
            $table->string('end_reason', 500)->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'feature', 'started_at']);
        });

        DB::statement('ALTER TABLE school_feature_periods ADD CONSTRAINT school_feature_periods_order_check CHECK (ended_at IS NULL OR ended_at >= started_at)');
        // On at most once at a time.
        DB::statement('CREATE UNIQUE INDEX school_feature_periods_open_unique ON school_feature_periods (school_id, feature) WHERE ended_at IS NULL');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON school_feature_periods FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS school_feature_periods');
    }
};
