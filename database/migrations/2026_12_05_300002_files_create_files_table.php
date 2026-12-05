<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Every uploaded or generated file (docs/architecture/11, section 9). The bytes are in the
| private bucket under org/{org}/school/{school}/; this row is everything else.
| uploaded_at is null until the uploader confirms the upload (decision 60).
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('files', function (Blueprint $table) {
            $table->string('disk', 20);
            $table->string('path', 255);
            $table->string('thumbnail_path', 255)->nullable();
            $table->string('original_name', 200);
            $table->string('mime', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->nullable();
            $table->char('checksum', 64)->nullable();
            $table->string('category', 40);
            $table->string('owner_type', 60)->nullable();
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('visibility', 10)->default('private');
            $table->string('scan_status', 10)->default('pending');
            $table->foreignId('uploaded_by')->constrained('users');
            $table->timestampTz('uploaded_at')->nullable();
            $table->timestampTz('scanned_at')->nullable();
            $table->timestampsTz();

            $table->unique('path');
            $table->index(['owner_type', 'owner_id']);
            $table->index(['organization_id', 'uploaded_at']);
        });

        DB::statement("ALTER TABLE files ADD CONSTRAINT files_visibility_check CHECK (visibility = 'private')");
        DB::statement("ALTER TABLE files ADD CONSTRAINT files_scan_status_check CHECK (scan_status IN ('pending', 'clean', 'infected'))");
        DB::statement('ALTER TABLE files ADD CONSTRAINT files_owner_check CHECK ((owner_type IS NULL) = (owner_id IS NULL))');
        DB::statement('ALTER TABLE files ADD CONSTRAINT files_uploaded_check CHECK '
            .'(uploaded_at IS NULL OR (mime IS NOT NULL AND size_bytes IS NOT NULL AND checksum IS NOT NULL))');
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS files');
    }
};
