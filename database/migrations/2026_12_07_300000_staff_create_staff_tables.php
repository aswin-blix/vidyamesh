<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| Staff, departments and designations (decision 100, Phase 2 M3 part A). School tables. One staff
| table for teaching and non-teaching staff; a member of staff is relieved, never deleted.
| Departments and designations are archived, never deleted. Qualifications and documents (part B),
| allocation (part C) and the login (part D) come in their own migrations.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (['departments', 'designations'] as $list) {
            TenantSchema::tenantTable($list, function (Blueprint $table) {
                $table->string('name', 80);
                $table->timestampTz('archived_at')->nullable();
                $table->timestampsTz();
            });
            DB::statement("CREATE UNIQUE INDEX {$list}_name_unique ON {$list} (school_id, lower(name)) WHERE archived_at IS NULL");
        }

        TenantSchema::tenantTable('staff', function (Blueprint $table) {
            $table->string('employee_code', 30);
            $table->string('full_name', 150);
            $table->string('name_local', 150)->nullable();
            $table->string('gender', 12);
            $table->date('date_of_birth')->nullable();
            $table->string('mobile', 13)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('staff_type', 12);
            $table->string('classification', 8)->nullable();
            $table->unsignedBigInteger('department_id')->nullable();
            $table->foreign(['school_id', 'department_id'])->references(['school_id', 'id'])->on('departments');
            $table->unsignedBigInteger('designation_id')->nullable();
            $table->foreign(['school_id', 'designation_id'])->references(['school_id', 'id'])->on('designations');
            $table->unsignedBigInteger('reports_to_staff_id')->nullable();
            $table->date('joined_on');
            $table->date('confirmed_on')->nullable();
            $table->date('relieved_on')->nullable();
            $table->string('relieving_reason', 300)->nullable();
            $table->string('status', 12)->default('active');
            $table->foreignId('photo_file_id')->nullable()->constrained('files');
            $table->jsonb('address')->nullable();
            $table->jsonb('custom_fields')->nullable();
            $table->timestampsTz();
            $table->index(['school_id', 'full_name']);
        });
        DB::statement('ALTER TABLE staff ADD CONSTRAINT staff_reports_to_foreign FOREIGN KEY (school_id, reports_to_staff_id) REFERENCES staff (school_id, id)');
        DB::statement('CREATE UNIQUE INDEX staff_employee_code_unique ON staff (school_id, lower(employee_code))');
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_gender_check CHECK (gender IN ('male', 'female', 'transgender'))");
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_type_check CHECK (staff_type IN ('teaching', 'non_teaching'))");
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_classification_check CHECK (classification IN ('ntt', 'prt', 'tgt', 'pgt', 'other'))");
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_status_check CHECK (status IN ('active', 'relieved'))");
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_relieved_check CHECK ((status = 'relieved') = (relieved_on IS NOT NULL) AND (relieved_on IS NULL) = (relieving_reason IS NULL))");
        DB::statement('ALTER TABLE staff ADD CONSTRAINT staff_dates_check CHECK (relieved_on IS NULL OR relieved_on >= joined_on)');
        DB::statement('ALTER TABLE staff ADD CONSTRAINT staff_self_check CHECK (reports_to_staff_id IS NULL OR reports_to_staff_id <> id)');
        DB::statement("ALTER TABLE staff ADD CONSTRAINT staff_mobile_check CHECK (mobile ~ '^\\+91[6-9][0-9]{9}$')");

        $app = config('tenancy.roles.app');
        DB::statement("REVOKE DELETE, TRUNCATE ON staff, departments, designations FROM {$app}");
    }

    public function down(): void
    {
        DB::statement('DROP TABLE IF EXISTS staff');
        DB::statement('DROP TABLE IF EXISTS designations');
        DB::statement('DROP TABLE IF EXISTS departments');
    }
};
