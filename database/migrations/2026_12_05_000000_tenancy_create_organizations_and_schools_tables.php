<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The two tables that are their own tenant boundary, so their policies are
 * written here instead of coming from tenantTable().
 * References to master data (state, district, board) are added with those tables.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->string('name');
            $table->string('slug', 50)->unique();
            $table->string('status', 20)->default('pending');
            $table->string('type', 20);
            $table->string('billing_name')->nullable();
            $table->string('billing_gstin', 15)->nullable();
            $table->text('billing_address')->nullable();
            $table->timestampTz('approved_at')->nullable();
            $table->unsignedBigInteger('approved_by')->nullable();
            $table->timestampsTz();
        });

        TenantSchema::enforceIsolation('organizations', 'id = (SELECT app_org())');

        Schema::create('schools', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('organization_id')->constrained('organizations');
            $table->string('name');
            $table->string('name_local')->nullable();
            // Unique across the platform: it becomes the school's address.
            $table->string('slug', 50)->unique();
            $table->string('institution_type', 30)->nullable();
            $table->string('medium', 30)->nullable();
            $table->string('affiliation_no', 30)->nullable();
            $table->string('udise_code', 11)->nullable();
            $table->text('address')->nullable();
            $table->string('pin_code', 6)->nullable();
            $table->string('phone', 15)->nullable();
            $table->string('email')->nullable();
            $table->string('timezone', 40)->default('Asia/Kolkata');
            $table->string('status', 20)->default('setup');
            $table->jsonb('branding')->default('{}');
            $table->date('go_live_on')->nullable();
            $table->timestampsTz();

            $table->unique(['organization_id', 'id']);
        });

        TenantSchema::enforceIsolation(
            'schools',
            "organization_id = (SELECT app_org()) AND (id = (SELECT app_school()) OR (SELECT app_scope()) = 'organization')",
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('schools');
        Schema::dropIfExists('organizations');
    }
};
