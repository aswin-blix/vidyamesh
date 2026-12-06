<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The import engine (decision 84): a batch per uploaded file, its rows as read and checked,
| and each school's last mapping of file headers per importer. School tables.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('import_batches', function (Blueprint $table) {
            $table->string('importer_key', 100);
            $table->unsignedBigInteger('file_id');
            $table->foreign(['school_id', 'file_id'])->references(['school_id', 'id'])->on('files');
            $table->string('status', 20);
            // The file's headers in order, and which column each one fills (header index => column key).
            $table->jsonb('headers')->nullable();
            $table->jsonb('mapping')->nullable();
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('ok_rows')->default(0);
            $table->unsignedInteger('warning_rows')->default(0);
            $table->unsignedInteger('error_rows')->default(0);
            $table->unsignedInteger('imported_rows')->default(0);
            $table->unsignedInteger('failed_rows')->default(0);
            // Control totals of decimal columns, worked out by the dry run (column key => amount).
            $table->jsonb('totals')->nullable();
            $table->string('failure', 200)->nullable();
            $table->unsignedBigInteger('started_by');
            $table->timestampTz('checked_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('rolled_back_at')->nullable();
            $table->unsignedBigInteger('rolled_back_by')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'importer_key', 'created_at']);
        });

        DB::statement("ALTER TABLE import_batches ADD CONSTRAINT import_batches_status_check CHECK (status IN ('reading', 'mapping', 'checking', 'checked', 'running', 'completed', 'failed', 'rolled_back'))");

        TenantSchema::tenantTable('import_rows', function (Blueprint $table) {
            $table->unsignedBigInteger('import_batch_id');
            $table->foreign(['school_id', 'import_batch_id'])->references(['school_id', 'id'])->on('import_batches');
            $table->unsignedInteger('row_no');
            // As read from the file, by header index; then normalised by column key.
            $table->jsonb('raw');
            $table->jsonb('values')->nullable();
            $table->jsonb('errors')->nullable();
            $table->jsonb('warnings')->nullable();
            $table->string('status', 20)->default('new');
            $table->string('created_type', 100)->nullable();
            $table->unsignedBigInteger('created_id')->nullable();
            $table->timestampsTz();
            $table->unique(['import_batch_id', 'row_no']);
            $table->index(['school_id', 'import_batch_id', 'status']);
        });

        DB::statement("ALTER TABLE import_rows ADD CONSTRAINT import_rows_status_check CHECK (status IN ('new', 'ok', 'warning', 'error', 'imported', 'failed', 'rolled_back'))");

        TenantSchema::tenantTable('import_mappings', function (Blueprint $table) {
            $table->string('importer_key', 100);
            // Normalised header text => column key, as the school last saved it.
            $table->jsonb('mapping');
            $table->unsignedBigInteger('saved_by');
            $table->timestampsTz();
            $table->unique(['school_id', 'importer_key']);
        });

        // A batch and its rows are the record of what was imported and undone: never deleted.
        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON import_batches, import_rows FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS import_mappings');
        DB::statement('DROP TABLE IF EXISTS import_rows');
        DB::statement('DROP TABLE IF EXISTS import_batches');
    }
};
