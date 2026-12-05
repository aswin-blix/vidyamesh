<?php

use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Plans, features and subscriptions (decision 73).
 *
 * features, plans and plan_features are platform data: the application role reads them and
 * cannot write them. subscriptions and feature_overrides belong to an organization and are
 * read-only for the application role too: only the Super Admin console changes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::platformTable('features', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60)->unique();
            $table->string('module', 40);
            $table->string('kind', 10);
            // A feature the code no longer declares keeps its row, so old plan rows still make sense.
            $table->timestampTz('removed_at')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE features ADD CONSTRAINT features_kind CHECK (kind IN ('flag', 'limit'))");

        TenantSchema::platformTable('plans', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('code', 40)->unique();
            $table->string('name', 100);
            $table->string('description', 500)->nullable();
            $table->string('billing_unit', 20);
            $table->decimal('price', 14, 2);
            $table->unsignedSmallInteger('trial_days')->default(30);
            $table->boolean('is_sample')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE plans ADD CONSTRAINT plans_billing_unit CHECK (billing_unit IN ('per_student_year', 'per_year'))");
        DB::statement('ALTER TABLE plans ADD CONSTRAINT plans_price_not_negative CHECK (price >= 0)');

        TenantSchema::platformTable('plan_features', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_id')->constrained('plans')->cascadeOnDelete();
            $table->foreignId('feature_id')->constrained('features');
            $table->boolean('enabled')->default(false);
            // For a limit: null means no limit.
            $table->unsignedBigInteger('limit_value')->nullable();
            $table->timestampsTz();

            $table->unique(['plan_id', 'feature_id']);
        });

        TenantSchema::tenantTable('subscriptions', function (Blueprint $table) {
            $table->foreignId('plan_id')->constrained('plans');
            $table->string('status', 20);
            $table->string('billing_unit', 20);
            $table->decimal('price', 14, 2);
            $table->date('starts_on');
            // Paid until (inclusive); null during a trial.
            $table->date('ends_on')->nullable();
            $table->date('trial_ends_on')->nullable();
            $table->date('grace_ends_on')->nullable();
            $table->date('ended_on')->nullable();
            $table->timestampsTz();
        }, TableKind::Organization);
        DB::statement("ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_status CHECK (status IN ('trial', 'active', 'grace', 'expired', 'cancelled'))");
        DB::statement('ALTER TABLE subscriptions ADD CONSTRAINT subscriptions_price_not_negative CHECK (price >= 0)');
        // One current subscription per organization.
        DB::statement("CREATE UNIQUE INDEX subscriptions_one_current ON subscriptions (organization_id) WHERE status IN ('trial', 'active', 'grace')");
        TenantSchema::readOnlyForApplication('subscriptions');

        TenantSchema::tenantTable('feature_overrides', function (Blueprint $table) {
            $table->foreignId('feature_id')->constrained('features');
            $table->boolean('enabled')->default(false);
            $table->unsignedBigInteger('limit_value')->nullable();
            $table->string('reason', 500);
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestampsTz();
        }, TableKind::OrganizationOrSchool);
        // One override per feature for the organization, and one per feature for each school.
        DB::statement('CREATE UNIQUE INDEX feature_overrides_organization ON feature_overrides (organization_id, feature_id) WHERE school_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX feature_overrides_school ON feature_overrides (school_id, feature_id) WHERE school_id IS NOT NULL');
        TenantSchema::readOnlyForApplication('feature_overrides');
    }

    public function down(): void
    {
        Schema::dropIfExists('feature_overrides');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('plan_features');
        Schema::dropIfExists('plans');
        Schema::dropIfExists('features');
    }
};
