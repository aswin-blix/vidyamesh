<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Global identity tables the application role cannot touch at all. */
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::privateTable('user_devices', function (Blueprint $table) {
            $table->id();
            $table->ulid('ulid')->unique();
            $table->foreignId('user_id')->constrained('users');
            $table->string('name', 120);
            $table->string('platform', 10);
            // The host a web session belongs to; null for the mobile app.
            $table->string('host', 253)->nullable();
            $table->text('push_token')->nullable();
            $table->string('app_version', 20)->nullable();
            $table->timestampTz('last_seen_at')->nullable();
            $table->string('last_ip', 45)->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->index(['user_id', 'revoked_at']);
        });

        TenantSchema::privateTable('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->foreignId('user_device_id')->nullable()->constrained('user_devices')->cascadeOnDelete();
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestampTz('last_used_at')->nullable();
            $table->timestampTz('expires_at')->nullable()->index();
            $table->timestampsTz();
        });

        TenantSchema::partitionedByMonth('login_events', 'occurred_at', <<<'SQL'
            id bigint GENERATED ALWAYS AS IDENTITY,
            user_id bigint REFERENCES users (id),
            organization_id bigint,
            school_id bigint,
            event varchar(30) NOT NULL,
            login varchar(255),
            ip varchar(45),
            user_agent varchar(500),
            details jsonb,
            occurred_at timestamptz NOT NULL DEFAULT now(),
            PRIMARY KEY (id, occurred_at)
        SQL);
        DB::statement('CREATE INDEX login_events_user ON login_events (user_id, occurred_at DESC)');
        DB::statement('CREATE INDEX login_events_school ON login_events (school_id, occurred_at DESC)');

        TenantSchema::makePrivate('login_events');

        // A security record: nobody changes or removes a row, including the platform role.
        $platform = config('tenancy.roles.platform');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON login_events FROM {$platform}");
    }

    public function down(): void
    {
        Schema::dropIfExists('login_events');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('user_devices');
    }
};
