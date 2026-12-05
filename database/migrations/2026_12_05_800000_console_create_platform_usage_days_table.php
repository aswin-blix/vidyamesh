<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Messages sent across the platform per day and channel (decision 77), summarised nightly from
 * `messages` so the console dashboard never reads the large table. Platform totals belong to no
 * school: the application role cannot read them.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::privateTable('platform_usage_days', function (Blueprint $table) {
            $table->id();
            // The day in India.
            $table->date('day');
            $table->string('channel', 12);
            // Handed to the provider: sent, delivered or read.
            $table->integer('sent')->default(0);
            $table->integer('failed')->default(0);
            // Not sent, for a reason such as no credit, no approved template or quiet hours.
            $table->integer('skipped')->default(0);
            $table->integer('units')->default(0);
            $table->decimal('cost', 14, 2)->default(0);
            $table->timestampTz('summarised_at');

            $table->unique(['day', 'channel']);
        });
        DB::statement('ALTER TABLE platform_usage_days ADD CONSTRAINT platform_usage_days_counts CHECK (sent >= 0 AND failed >= 0 AND skipped >= 0 AND units >= 0 AND cost >= 0)');

        // The nightly count reads one day of messages across every school.
        DB::statement('CREATE INDEX messages_created ON messages (created_at)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS messages_created');
        Schema::dropIfExists('platform_usage_days');
    }
};
