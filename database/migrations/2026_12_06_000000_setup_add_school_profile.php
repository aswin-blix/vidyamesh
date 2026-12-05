<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School profile (decision 78): the board, town and state a school is in, and the list of
 * states. The application may now change only a school's own profile and branding; its
 * address, status and organization stay with the Super Admin console.
 */
return new class extends Migration
{
    /** The states and union territories of India, with their GST state codes. */
    private const STATES = [
        ['01', 'Jammu and Kashmir'], ['02', 'Himachal Pradesh'], ['03', 'Punjab'], ['04', 'Chandigarh'],
        ['05', 'Uttarakhand'], ['06', 'Haryana'], ['07', 'Delhi'], ['08', 'Rajasthan'], ['09', 'Uttar Pradesh'],
        ['10', 'Bihar'], ['11', 'Sikkim'], ['12', 'Arunachal Pradesh'], ['13', 'Nagaland'], ['14', 'Manipur'],
        ['15', 'Mizoram'], ['16', 'Tripura'], ['17', 'Meghalaya'], ['18', 'Assam'], ['19', 'West Bengal'],
        ['20', 'Jharkhand'], ['21', 'Odisha'], ['22', 'Chhattisgarh'], ['23', 'Madhya Pradesh'], ['24', 'Gujarat'],
        ['26', 'Dadra and Nagar Haveli and Daman and Diu'], ['27', 'Maharashtra'], ['29', 'Karnataka'], ['30', 'Goa'],
        ['31', 'Lakshadweep'], ['32', 'Kerala'], ['33', 'Tamil Nadu'], ['34', 'Puducherry'],
        ['35', 'Andaman and Nicobar Islands'], ['36', 'Telangana'], ['37', 'Andhra Pradesh'], ['38', 'Ladakh'],
    ];

    /** What a school may change about itself. */
    private const PROFILE_COLUMNS = [
        'name', 'name_local', 'institution_type', 'medium', 'affiliation_no', 'udise_code', 'board',
        'address', 'city', 'state_id', 'pin_code', 'phone', 'email', 'branding', 'updated_at',
    ];

    public function up(): void
    {
        TenantSchema::platformTable('states', function (Blueprint $table) {
            $table->id();
            $table->char('gst_code', 2)->unique();
            $table->string('name', 60)->unique();
        });
        DB::table('states')->insert(array_map(fn (array $s) => ['gst_code' => $s[0], 'name' => $s[1]], self::STATES));

        Schema::table('schools', function (Blueprint $table) {
            $table->string('board', 20)->nullable();
            $table->string('city', 100)->nullable();
            $table->foreignId('state_id')->nullable()->constrained('states');
        });
        DB::statement("ALTER TABLE schools ADD CONSTRAINT schools_board_check CHECK (board IN ('cbse', 'icse', 'state', 'ib', 'cambridge', 'other'))");

        $app = (string) config('tenancy.roles.app');
        DB::statement("REVOKE INSERT, UPDATE, DELETE ON schools FROM {$app}");
        DB::statement('GRANT UPDATE ('.implode(', ', self::PROFILE_COLUMNS).") ON schools TO {$app}");
    }

    public function down(): void
    {
        $app = (string) config('tenancy.roles.app');
        DB::statement("GRANT INSERT, UPDATE, DELETE ON schools TO {$app}");

        Schema::table('schools', function (Blueprint $table) {
            $table->dropConstrainedForeignId('state_id');
            $table->dropColumn(['board', 'city']);
        });
        Schema::dropIfExists('states');
    }
};
