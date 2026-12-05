<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The implementation tracker (decision 75): one row per checklist item per school. The
 * application role may read it; only the Super Admin console (platform role) writes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('implementation_items', function (Blueprint $table) {
            $table->string('key', 40);
            $table->string('status', 20)->default('not_started');
            $table->foreignId('owner_user_id')->nullable()->constrained('users');
            $table->date('due_on')->nullable();
            $table->date('done_on')->nullable();
            $table->string('notes', 1000)->nullable();
            $table->timestampsTz();

            $table->unique(['school_id', 'key']);
            $table->index(['status', 'due_on']);
        });
        DB::statement("ALTER TABLE implementation_items ADD CONSTRAINT implementation_items_status CHECK (status IN ('not_started', 'in_progress', 'waiting', 'done', 'not_needed'))");
        // Done, and only done, has a date.
        DB::statement("ALTER TABLE implementation_items ADD CONSTRAINT implementation_items_done_on CHECK ((status = 'done') = (done_on IS NOT NULL))");
        TenantSchema::readOnlyForApplication('implementation_items');
    }

    public function down(): void
    {
        Schema::dropIfExists('implementation_items');
    }
};
