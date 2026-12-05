<?php

use App\Platform\Tenancy\Database\TenantSchema;
use App\Platform\Tenancy\Enums\TableKind;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The messaging pipeline (docs/architecture/11, section 7; decision 65).
|
| message_templates         a school's own wording, DLT template ID and approval status, per
|                           template, channel and language; defaults live in code
| message_batches           one send: a template to a group of people
| messages                  one attempt on one channel for one person (partitioned by month)
| notifications             the in-app inbox (partitioned by month)
| notification_preferences  what a person wants on which channel, and their quiet hours
| credit_wallets            rupees per school (or organization) and paid channel
| credit_transactions       every top-up and charge, never changed
*/
return new class extends Migration
{
    private const CHANNELS = "'in_app', 'push', 'email', 'whatsapp', 'sms', 'voice'";

    public function up(): void
    {
        $channels = self::CHANNELS;

        TenantSchema::tenantTable('message_templates', function (Blueprint $table) {
            $table->string('template_key', 80);
            $table->string('channel', 12);
            $table->string('language', 5);
            $table->string('subject', 200)->nullable();
            $table->text('body');
            $table->string('dlt_template_id', 30)->nullable();
            $table->string('whatsapp_template_name', 100)->nullable();
            $table->string('provider_status', 12)->default('draft');
            $table->unsignedInteger('version')->default(1);
            $table->timestampsTz();

            $table->unique(['school_id', 'template_key', 'channel', 'language']);
        });
        DB::statement("ALTER TABLE message_templates ADD CONSTRAINT message_templates_channel_check CHECK (channel IN ({$channels}))");
        DB::statement("ALTER TABLE message_templates ADD CONSTRAINT message_templates_status_check CHECK (provider_status IN ('draft', 'submitted', 'approved', 'rejected'))");
        DB::statement("ALTER TABLE message_templates ADD CONSTRAINT message_templates_language_check CHECK (language IN ('en', 'ta', 'hi'))");

        TenantSchema::tenantTable('message_batches', function (Blueprint $table) {
            $table->string('template_key', 80);
            $table->string('category', 16);
            $table->string('priority', 12);
            $table->jsonb('channel_order');
            // The filled-in values, kept so a later fallback to another channel can render its text.
            $table->jsonb('variables')->default('{}');
            $table->string('about_type', 60)->nullable();
            $table->unsignedBigInteger('about_id')->nullable();
            $table->unsignedInteger('total')->default(0);
            $table->decimal('cost', 14, 2)->default(0);
            $table->foreignId('requested_by')->nullable()->constrained('users');
            $table->timestampsTz();

            $table->index(['school_id', 'created_at']);
        });
        DB::statement("ALTER TABLE message_batches ADD CONSTRAINT message_batches_category_check CHECK (category IN ('transactional', 'service', 'promotional'))");
        DB::statement("ALTER TABLE message_batches ADD CONSTRAINT message_batches_priority_check CHECK (priority IN ('normal', 'high', 'emergency'))");

        TenantSchema::partitionedByMonth('messages', 'created_at', <<<SQL
            id bigint GENERATED ALWAYS AS IDENTITY,
            ulid char(26) NOT NULL,
            organization_id bigint NOT NULL REFERENCES organizations (id),
            school_id bigint NOT NULL,
            message_batch_id bigint NOT NULL REFERENCES message_batches (id),
            template_key varchar(80) NOT NULL,
            template_version integer,
            recipient_type varchar(20) NOT NULL,
            recipient_id bigint NOT NULL,
            recipient_name varchar(150) NOT NULL,
            user_id bigint REFERENCES users (id),
            about_type varchar(60),
            about_id bigint,
            channel varchar(12) NOT NULL CHECK (channel IN ({$channels})),
            to_address varchar(255),
            language varchar(5) NOT NULL,
            subject varchar(200),
            body text,
            status varchar(12) NOT NULL CHECK (status IN ('queued', 'held', 'skipped', 'sent', 'delivered', 'failed', 'read')),
            skip_reason varchar(40),
            provider varchar(30),
            provider_message_id varchar(100),
            error_code varchar(60),
            units smallint NOT NULL DEFAULT 0 CHECK (units >= 0),
            cost numeric(14, 2) NOT NULL DEFAULT 0 CHECK (cost >= 0),
            fallback_of_id bigint,
            held_until timestamptz,
            sent_at timestamptz,
            delivered_at timestamptz,
            created_at timestamptz NOT NULL DEFAULT now(),
            updated_at timestamptz,
            PRIMARY KEY (id, created_at),
            FOREIGN KEY (organization_id, school_id) REFERENCES schools (organization_id, id)
        SQL);
        DB::statement('CREATE INDEX messages_school ON messages (school_id, created_at DESC)');
        DB::statement('CREATE INDEX messages_batch ON messages (message_batch_id)');
        DB::statement('CREATE INDEX messages_recipient ON messages (recipient_type, recipient_id, created_at DESC)');
        DB::statement('CREATE INDEX messages_provider_ref ON messages (provider, provider_message_id) WHERE provider_message_id IS NOT NULL');
        DB::statement("CREATE INDEX messages_awaiting_receipt ON messages (sent_at) WHERE status = 'sent'");
        DB::statement('CREATE INDEX messages_ulid ON messages (ulid)');
        TenantSchema::isolateBySchool('messages');

        TenantSchema::partitionedByMonth('notifications', 'created_at', <<<'SQL'
            id bigint GENERATED ALWAYS AS IDENTITY,
            ulid char(26) NOT NULL,
            organization_id bigint NOT NULL REFERENCES organizations (id),
            school_id bigint NOT NULL,
            user_id bigint NOT NULL REFERENCES users (id),
            type varchar(80) NOT NULL,
            title varchar(200) NOT NULL,
            body text,
            data jsonb NOT NULL DEFAULT '{}',
            message_id bigint,
            read_at timestamptz,
            created_at timestamptz NOT NULL DEFAULT now(),
            updated_at timestamptz,
            PRIMARY KEY (id, created_at),
            FOREIGN KEY (organization_id, school_id) REFERENCES schools (organization_id, id)
        SQL);
        DB::statement('CREATE INDEX notifications_inbox ON notifications (user_id, school_id, created_at DESC)');
        DB::statement('CREATE INDEX notifications_unread ON notifications (user_id, school_id) WHERE read_at IS NULL');
        DB::statement('CREATE INDEX notifications_ulid ON notifications (ulid)');
        TenantSchema::isolateBySchool('notifications');

        TenantSchema::tenantTable('notification_preferences', function (Blueprint $table) {
            $table->foreignId('user_id')->constrained('users');
            // A row with neither category nor channel holds only the quiet hours.
            $table->string('category', 16)->nullable();
            $table->string('channel', 12)->nullable();
            $table->boolean('enabled')->default(true);
            $table->time('quiet_from')->nullable();
            $table->time('quiet_to')->nullable();
            $table->timestampsTz();
        }, TableKind::Organization);
        DB::statement('CREATE UNIQUE INDEX notification_preferences_unique ON notification_preferences (organization_id, user_id, category, channel) NULLS NOT DISTINCT');
        DB::statement('ALTER TABLE notification_preferences ADD CONSTRAINT notification_preferences_shape_check CHECK ((category IS NULL) = (channel IS NULL) AND (quiet_from IS NULL) = (quiet_to IS NULL))');

        $this->createWallets();
    }

    private function createWallets(): void
    {
        // An organization-wide wallet has no school; a school sees its own wallets and its organization's.
        TenantSchema::tenantTable('credit_wallets', function (Blueprint $table) {
            $table->string('channel', 12);
            $table->decimal('balance', 14, 2)->default(0);
            $table->date('low_balance_notified_on')->nullable();
            $table->timestampsTz();
        }, TableKind::OrganizationOrSchool);
        DB::statement('CREATE UNIQUE INDEX credit_wallets_unique ON credit_wallets (organization_id, school_id, channel) NULLS NOT DISTINCT');
        DB::statement("ALTER TABLE credit_wallets ADD CONSTRAINT credit_wallets_channel_check CHECK (channel IN ('sms', 'whatsapp', 'voice'))");
        DB::statement('ALTER TABLE credit_wallets ADD CONSTRAINT credit_wallets_balance_check CHECK (balance >= 0)');

        TenantSchema::tenantTable('credit_transactions', function (Blueprint $table) {
            $table->foreignId('credit_wallet_id')->constrained('credit_wallets');
            $table->string('kind', 12);
            $table->integer('units')->default(0);
            // Positive for a top-up or refund, negative for usage.
            $table->decimal('amount', 14, 2);
            $table->decimal('balance_after', 14, 2);
            $table->unsignedBigInteger('message_id')->nullable();
            $table->foreignId('message_batch_id')->nullable()->constrained('message_batches');
            $table->string('note', 200)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['credit_wallet_id', 'created_at']);
        }, TableKind::OrganizationOrSchool);
        DB::statement("ALTER TABLE credit_transactions ADD CONSTRAINT credit_transactions_kind_check CHECK (kind IN ('topup', 'usage', 'refund', 'adjustment'))");
        DB::statement('ALTER TABLE credit_transactions ADD CONSTRAINT credit_transactions_balance_check CHECK (balance_after >= 0)');

        // The ledger is never changed; wallets are never removed.
        TenantSchema::appendOnly('credit_transactions');
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON credit_transactions FROM {$platform}");
        DB::statement("REVOKE DELETE, TRUNCATE ON credit_wallets FROM {$app}, {$platform}");
    }

    public function down(): void
    {
        foreach (['credit_transactions', 'credit_wallets', 'notification_preferences', 'notifications', 'messages', 'message_batches', 'message_templates'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};
