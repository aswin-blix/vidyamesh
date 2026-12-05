<?php

use App\Platform\Tenancy\Database\TenantSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;

/*
| The approval workflow engine (docs/architecture/11, section 1; decision 63).
|
| approval_workflows    one per action that needs a second person, per school
| approval_steps        who approves, in order; a step can apply only above an amount
| approval_requests     one request; its steps are copied in when it is made, so a later
|                       change to the workflow does not change a request already waiting
| approval_actions      every decision, never changed or deleted
| approval_delegations  an approver's stand-in for a range of dates
*/
return new class extends Migration
{
    public function up(): void
    {
        TenantSchema::tenantTable('approval_workflows', function (Blueprint $table) {
            $table->string('key', 60);
            $table->boolean('is_active')->default(true);
            // Applies only at or above this amount; below it, requests are approved at once and recorded.
            $table->decimal('min_amount', 14, 2)->nullable();
            $table->jsonb('conditions')->default('{}');
            $table->timestampsTz();

            $table->unique(['school_id', 'key']);
        });

        TenantSchema::tenantTable('approval_steps', function (Blueprint $table) {
            $table->unsignedBigInteger('approval_workflow_id');
            $table->unsignedSmallInteger('step_no');
            $table->foreignId('approver_role_id')->nullable()->constrained('roles');
            $table->foreignId('approver_user_id')->nullable()->constrained('users');
            $table->decimal('min_amount', 14, 2)->nullable();
            $table->unsignedInteger('escalate_after_hours')->nullable();
            $table->foreignId('escalate_to_role_id')->nullable()->constrained('roles');
            $table->timestampsTz();

            $table->foreign(['school_id', 'approval_workflow_id'])->references(['school_id', 'id'])->on('approval_workflows')->cascadeOnDelete();
            $table->unique(['approval_workflow_id', 'step_no']);
        });

        TenantSchema::tenantTable('approval_requests', function (Blueprint $table) {
            $table->unsignedBigInteger('approval_workflow_id');
            $table->string('workflow_key', 60);
            $table->string('subject_type', 60);
            $table->unsignedBigInteger('subject_id');
            $table->char('subject_fingerprint', 64);
            $table->string('title', 200);
            $table->jsonb('payload');
            $table->decimal('amount', 14, 2)->nullable();
            $table->jsonb('steps');
            $table->string('status', 12)->default('pending');
            $table->unsignedSmallInteger('current_step')->nullable();
            $table->foreignId('current_role_id')->nullable()->constrained('roles');
            $table->foreignId('current_user_id')->nullable()->constrained('users');
            $table->foreignId('escalated_to_role_id')->nullable()->constrained('roles');
            $table->timestampTz('step_started_at')->nullable();
            $table->foreignId('requested_by')->constrained('users');
            $table->timestampTz('requested_at');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['school_id', 'approval_workflow_id'])->references(['school_id', 'id'])->on('approval_workflows');
            $table->index(['school_id', 'status']);
            $table->index(['current_role_id', 'status']);
            $table->index(['current_user_id', 'status']);
            $table->index(['requested_by', 'status']);
            $table->index(['subject_type', 'subject_id']);
        });

        DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_requests_status_check CHECK (status IN ('pending', 'approved', 'rejected', 'cancelled', 'expired'))");
        DB::statement("ALTER TABLE approval_requests ADD CONSTRAINT approval_requests_pending_check CHECK ((status = 'pending') = (current_step IS NOT NULL) AND (status = 'pending') = (decided_at IS NULL))");
        DB::statement('ALTER TABLE approval_requests ADD CONSTRAINT approval_requests_amount_check CHECK (amount IS NULL OR amount >= 0)');
        // One open request per record and action: asking twice is refused, not queued.
        DB::statement("CREATE UNIQUE INDEX approval_requests_one_pending ON approval_requests (school_id, workflow_key, subject_type, subject_id) WHERE status = 'pending'");

        TenantSchema::tenantTable('approval_actions', function (Blueprint $table) {
            $table->unsignedBigInteger('approval_request_id');
            $table->unsignedSmallInteger('step_no')->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users');
            $table->foreignId('on_behalf_of')->nullable()->constrained('users');
            $table->string('decision', 15);
            $table->text('comment')->nullable();
            $table->timestampTz('acted_at');

            $table->foreign(['school_id', 'approval_request_id'])->references(['school_id', 'id'])->on('approval_requests');
            $table->index('approval_request_id');
        });

        DB::statement("ALTER TABLE approval_actions ADD CONSTRAINT approval_actions_decision_check CHECK (decision IN ('approved', 'rejected', 'cancelled', 'escalated', 'auto_approved', 'expired'))");

        TenantSchema::tenantTable('approval_delegations', function (Blueprint $table) {
            $table->foreignId('delegator_id')->constrained('users');
            $table->foreignId('delegate_id')->constrained('users');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->string('reason', 200)->nullable();
            $table->timestampsTz();

            $table->index(['delegate_id', 'starts_on', 'ends_on']);
            $table->index(['delegator_id', 'ends_on']);
        });

        DB::statement('ALTER TABLE approval_delegations ADD CONSTRAINT approval_delegations_dates_check CHECK (ends_on >= starts_on)');
        DB::statement('ALTER TABLE approval_delegations ADD CONSTRAINT approval_delegations_people_check CHECK (delegator_id <> delegate_id)');

        // Decisions are never changed; requests are closed, never deleted (CLAUDE.md, rule 7).
        TenantSchema::appendOnly('approval_actions');
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');
        DB::statement("REVOKE UPDATE, DELETE, TRUNCATE ON approval_actions FROM {$platform}");
        DB::statement("REVOKE DELETE, TRUNCATE ON approval_requests FROM {$app}, {$platform}");
    }

    public function down(): void
    {
        foreach (['approval_delegations', 'approval_actions', 'approval_requests', 'approval_steps', 'approval_workflows'] as $table) {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }
};
