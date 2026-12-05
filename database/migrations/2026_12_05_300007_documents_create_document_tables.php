<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Document templates and issued documents (docs/architecture/11, section 3; decision 71).
|
| document_templates   one row per published version of a school's template for a document
|                      type and language. A version is never changed: only which one is active.
| generated_documents  every document issued, with the data printed on it and its verification
|                      code. Only its status can change (cancelled); nothing is deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');

        TenantSchema::tenantTable('document_templates', function (Blueprint $table) {
            $table->string('type_key', 80);
            $table->string('language', 5);
            $table->string('name', 120);
            $table->text('html');
            $table->text('css')->nullable();
            // {"size": "A4", "orientation": "portrait", "margin_mm": 15}
            $table->jsonb('paper');
            $table->unsignedInteger('version');
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestampsTz();

            $table->unique(['school_id', 'type_key', 'language', 'version']);
        });
        DB::statement('CREATE UNIQUE INDEX document_templates_one_active ON document_templates (school_id, type_key, language) WHERE is_active');
        DB::statement("ALTER TABLE document_templates ADD CONSTRAINT document_templates_language_check CHECK (language IN ('en', 'ta', 'hi'))");
        DB::statement('ALTER TABLE document_templates ADD CONSTRAINT document_templates_version_check CHECK (version >= 1)');
        // A published version stays exactly as issued documents used it.
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON document_templates FROM {$app}, {$platform}");
        DB::statement("GRANT UPDATE (is_active, updated_at) ON document_templates TO {$app}");

        TenantSchema::tenantTable('generated_documents', function (Blueprint $table) {
            $table->string('type_key', 80);
            $table->foreignId('document_template_id')->nullable()->constrained('document_templates');
            // 0 is the default template shipped with the product.
            $table->unsignedInteger('template_version');
            $table->string('language', 5);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->string('document_no', 60);
            $table->string('holder_name', 150);
            $table->char('verification_code', 16)->unique();
            $table->foreignId('file_id')->nullable()->constrained('files');
            $table->jsonb('data_snapshot');
            $table->string('status', 12)->default('issued');
            $table->string('cancel_reason', 300)->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users');
            $table->timestampTz('cancelled_at')->nullable();
            $table->foreignId('issued_by')->constrained('users');
            $table->timestampTz('issued_at');
            $table->timestampsTz();

            $table->index(['subject_type', 'subject_id']);
            $table->index(['school_id', 'type_key', 'issued_at']);
        });
        DB::statement("ALTER TABLE generated_documents ADD CONSTRAINT generated_documents_status_check CHECK (status IN ('issued', 'cancelled'))");
        DB::statement("ALTER TABLE generated_documents ADD CONSTRAINT generated_documents_cancel_check CHECK ((status = 'cancelled') = (cancelled_at IS NOT NULL AND cancel_reason IS NOT NULL))");
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON generated_documents FROM {$app}, {$platform}");
        DB::statement("GRANT UPDATE (file_id, status, cancel_reason, cancelled_by, cancelled_at, updated_at) ON generated_documents TO {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS generated_documents');
        DB::statement('DROP TABLE IF EXISTS document_templates');
    }
};
