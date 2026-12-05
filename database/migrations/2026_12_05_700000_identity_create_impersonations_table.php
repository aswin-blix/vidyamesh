<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Support staff signed in as a school user (decision 76). A school table, so each school
 * reads its own sessions; read-only for the application role, written only by the identity
 * store through the platform connection. Rows are never deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('impersonations', function (Blueprint $table) {
            $table->foreignId('impersonator_id')->constrained('users');
            $table->foreignId('user_id')->constrained('users');
            $table->foreignId('membership_id')->constrained('memberships');
            $table->string('reason', 500);
            $table->timestampTz('started_at');
            $table->timestampTz('expires_at');
            $table->timestampTz('ended_at')->nullable();
            $table->string('end_reason', 20)->nullable();
            $table->string('ip', 45)->nullable();
            // The browser it was used in, signed out when the session ends.
            $table->foreignId('user_device_id')->nullable()->constrained('user_devices');
            $table->timestampsTz();

            $table->index(['school_id', 'started_at']);
            $table->index(['impersonator_id', 'ended_at']);
        });
        DB::statement("ALTER TABLE impersonations ADD CONSTRAINT impersonations_end_reason CHECK (end_reason IN ('exit', 'sign_out', 'expired', 'console'))");
        DB::statement('ALTER TABLE impersonations ADD CONSTRAINT impersonations_ended CHECK ((ended_at IS NULL) = (end_reason IS NULL))');
        DB::statement('ALTER TABLE impersonations ADD CONSTRAINT impersonations_not_self CHECK (impersonator_id <> user_id)');
        DB::statement("ALTER TABLE impersonations ADD CONSTRAINT impersonations_at_most_an_hour CHECK (expires_at > started_at AND expires_at <= started_at + interval '60 minutes')");
        TenantSchema::readOnlyForApplication('impersonations');
    }

    public function down(): void
    {
        Schema::dropIfExists('impersonations');
    }
};
