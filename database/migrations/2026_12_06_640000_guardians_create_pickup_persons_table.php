<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Authorized pickup persons (decision 95, Phase 2 M2 part D1): people other than guardians whom the
| school lets collect a student. A school table. Removed with a reason, never deleted.
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('pickup_persons', function (Blueprint $table) {
            $table->unsignedBigInteger('student_id');
            $table->foreign(['school_id', 'student_id'])->references(['school_id', 'id'])->on('students');
            $table->string('name', 150);
            $table->string('relation', 50);
            $table->string('mobile', 13)->nullable();
            $table->foreignId('photo_file_id')->nullable()->constrained('files');
            $table->date('valid_until')->nullable();
            $table->timestampTz('removed_at')->nullable();
            $table->unsignedBigInteger('removed_by')->nullable();
            $table->string('removed_reason', 300)->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'student_id']);
        });
        DB::statement("ALTER TABLE pickup_persons ADD CONSTRAINT pickup_persons_mobile_check CHECK (mobile ~ '^\\+91[6-9][0-9]{9}$')");
        DB::statement('ALTER TABLE pickup_persons ADD CONSTRAINT pickup_persons_removed_check CHECK ((removed_at IS NULL) = (removed_reason IS NULL))');

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON pickup_persons FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS pickup_persons');
    }
};
