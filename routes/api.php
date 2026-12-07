<?php

use App\Platform\Access\Http\Controllers\MemberController;
use App\Platform\Access\Http\Controllers\PermissionController;
use App\Platform\Access\Http\Controllers\RoleController;
use App\Platform\Access\Models\Role;
use App\Platform\Approvals\Http\Controllers\ApprovalController;
use App\Platform\Approvals\Http\Controllers\DelegationController;
use App\Platform\Approvals\Http\Controllers\WorkflowController;
use App\Platform\Audit\Http\Controllers\AuditLogController;
use App\Platform\Console\Http\Controllers\DashboardController;
use App\Platform\Console\Http\Controllers\DomainController;
use App\Platform\Console\Http\Controllers\ImpersonationController;
use App\Platform\Console\Http\Controllers\ImplementationController;
use App\Platform\Console\Http\Controllers\OrganizationController;
use App\Platform\Console\Http\Controllers\PlanController;
use App\Platform\Console\Http\Controllers\PublicSignUpController;
use App\Platform\Console\Http\Controllers\SchoolController;
use App\Platform\Console\Http\Controllers\SignUpController;
use App\Platform\Console\Http\Controllers\SubscriptionController;
use App\Platform\Console\Http\Middleware\OnlyOnAppHost;
use App\Platform\CustomFields\Http\Controllers\CustomFieldController;
use App\Platform\Documents\Http\Controllers\DocumentTemplateController;
use App\Platform\Documents\Http\Controllers\GeneratedDocumentController;
use App\Platform\Documents\Http\Controllers\VerificationController;
use App\Platform\Files\Http\Controllers\FileController;
use App\Platform\Identity\Http\Controllers\DeviceController;
use App\Platform\Identity\Http\Controllers\LoginController;
use App\Platform\Identity\Http\Controllers\MeController;
use App\Platform\Identity\Http\Controllers\PasswordController;
use App\Platform\Identity\Http\Controllers\SupportSessionController;
use App\Platform\Identity\Http\Controllers\TwoFactorController;
use App\Platform\Imports\Http\Controllers\ImportController;
use App\Platform\Messaging\Http\Controllers\MessageLogController;
use App\Platform\Messaging\Http\Controllers\MessageTemplateController;
use App\Platform\Messaging\Http\Controllers\NotificationController;
use App\Platform\Messaging\Http\Controllers\PreferenceController;
use App\Platform\Messaging\Http\Controllers\RealtimeController;
use App\Platform\Messaging\Http\Controllers\WalletController;
use App\Platform\Modules\Http\Controllers\ModuleController;
use App\Platform\Plans\Http\Controllers\OwnSubscriptionController;
use App\Platform\Search\Http\SearchController;
use App\Platform\Sequences\Http\Controllers\NumberSeriesController;
use App\Platform\System\Http\Controllers\HealthController;
use App\Platform\Tenancy\Http\Controllers\WorkspaceController;
use Illuminate\Broadcasting\BroadcastController;
use Illuminate\Support\Facades\Route;

/*
| Every route here is served under /api/v1.
| A business module's routes are in app/Modules/<Module>/routes.php, loaded by its provider
| under `module:<key>`, never here (decision 80). The architecture test refuses one here.
|
| Middleware:
|   tenant           the workspace comes from the request host
|   auth:sanctum     a session cookie (web) or a token (mobile app)
|   member           the person must belong to this workspace; sets the tenant context
|   member:personal  also works on the app's address before a school is chosen
|   member:setup     also works on the console before two-step sign-in is set up
*/

// Belongs to no tenant: answered on every host.
Route::get('/health', HealthController::class)->name('health');

Route::middleware('tenant')->group(function () {
    Route::get('/workspace', WorkspaceController::class)->name('workspace');

    // Signing in and managing one's own account work even when the workspace is read-only.
    Route::group(['prefix' => 'auth', 'allow_when_read_only' => true], function () {
        Route::middleware('throttle:sign-in')->group(function () {
            Route::post('/login', [LoginController::class, 'password'])->name('auth.login');
            Route::post('/otp/request', [LoginController::class, 'requestCode'])->name('auth.otp.request');
            Route::post('/otp/verify', [LoginController::class, 'verifyCode'])->name('auth.otp.verify');
            Route::post('/two-factor', [LoginController::class, 'twoFactor'])->name('auth.two-factor');
            Route::post('/handoff/redeem', [MeController::class, 'redeem'])->name('auth.handoff.redeem');
            Route::post('/impersonation/redeem', [SupportSessionController::class, 'redeem'])->name('auth.impersonation.redeem');
            Route::post('/password/forgot', [PasswordController::class, 'forgot'])->name('auth.password.forgot');
            Route::post('/password/reset', [PasswordController::class, 'reset'])->name('auth.password.reset');
        });

        Route::middleware(['auth:sanctum', 'member:personal,setup'])->group(function () {
            Route::post('/logout', [LoginController::class, 'logout'])->name('auth.logout');
            Route::put('/locale', [MeController::class, 'updateLocale'])->name('auth.locale');
            Route::get('/devices', [DeviceController::class, 'index'])->name('auth.devices');
            Route::put('/devices/current/push-token', [DeviceController::class, 'pushToken'])->name('auth.devices.push-token');

            // Not for support signed in as someone (decision 76).
            Route::middleware('not-impersonating')->group(function () {
                Route::post('/handoff', [MeController::class, 'handoff'])->name('auth.handoff');
                Route::put('/password', [PasswordController::class, 'change'])->name('auth.password.change');
                Route::delete('/devices/others', [DeviceController::class, 'destroyOthers'])->name('auth.devices.others');
                Route::delete('/devices/{device}', [DeviceController::class, 'destroy'])->name('auth.devices.destroy');
                Route::post('/2fa/enable', [TwoFactorController::class, 'enable'])->name('auth.2fa.enable');
                Route::post('/2fa/confirm', [TwoFactorController::class, 'confirm'])->name('auth.2fa.confirm');
                Route::post('/2fa/disable', [TwoFactorController::class, 'disable'])->name('auth.2fa.disable');
                Route::post('/2fa/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('auth.2fa.recovery-codes');
            });
        });

        Route::middleware(['auth:sanctum', 'member'])->group(function () {
            Route::post('/switch', [MeController::class, 'switch'])->middleware('not-impersonating')->name('auth.switch');
            Route::post('/impersonation/exit', [SupportSessionController::class, 'exit'])->name('auth.impersonation.exit');
        });
    });

    Route::middleware(['auth:sanctum', 'member:personal,setup'])->get('/me', [MeController::class, 'show'])->name('me');

    // Roles and who holds them (school and organization addresses).
    Route::middleware(['auth:sanctum', 'member'])->prefix('access')->name('access.')->group(function () {
        Route::get('/permissions', [PermissionController::class, 'index'])->middleware('can:access.role.view')->name('permissions');
        Route::get('/roles', [RoleController::class, 'index'])->can('viewAny', Role::class)->name('roles.index');
        Route::post('/roles', [RoleController::class, 'store'])->can('create', Role::class)->name('roles.store');
        Route::get('/roles/{role}', [RoleController::class, 'show'])->can('view', 'role')->name('roles.show');
        Route::put('/roles/{role}', [RoleController::class, 'update'])->can('update', 'role')->name('roles.update');
        Route::delete('/roles/{role}', [RoleController::class, 'destroy'])->can('delete', 'role')->name('roles.destroy');
        Route::get('/members', [MemberController::class, 'index'])->middleware('can:access.role.view')->name('members.index');
        Route::put('/members/{membership}/roles', [MemberController::class, 'updateRoles'])->middleware('can:access.role.manage')->name('members.roles');
        // When Vidyamesh support signed in as someone here (decision 76).
        Route::get('/support-sessions', [SupportSessionController::class, 'index'])->middleware('can:access.impersonation.view')->name('support-sessions');
    });

    // The organization's own subscription and what its plan includes (decision 73).
    Route::get('/subscription', OwnSubscriptionController::class)->middleware(['auth:sanctum', 'member', 'can:billing.subscription.view'])->name('subscription.show');

    // The audit log of this school, organization, or the platform.
    Route::middleware(['auth:sanctum', 'member', 'can:audit.log.view'])->prefix('audit-logs')->name('audit.')->group(function () {
        Route::get('/', [AuditLogController::class, 'index'])->name('index');
        Route::get('/people', [AuditLogController::class, 'people'])->name('people');
    });

    // Number series of this school: admission, receipt, TC numbers and the rest.
    Route::middleware(['auth:sanctum', 'member'])->prefix('number-series')->name('sequences.')->group(function () {
        Route::get('/', [NumberSeriesController::class, 'index'])->middleware('can:sequences.series.view')->name('index');
        Route::put('/{key}', [NumberSeriesController::class, 'update'])->middleware('can:sequences.series.edit')->name('update');
        Route::put('/{key}/periods/{period}', [NumberSeriesController::class, 'advance'])->middleware('can:sequences.series.edit')->name('advance');
    });

    // The import engine (decision 84). Each importer also checks its own permission.
    Route::middleware(['auth:sanctum', 'member', 'can:imports.batch.run'])->prefix('imports')->name('imports.')->group(function () {
        Route::get('/importers', [ImportController::class, 'importers'])->name('importers');
        Route::get('/importers/{importer}/template', [ImportController::class, 'template'])->name('template');
        Route::get('/', [ImportController::class, 'index'])->name('index');
        Route::post('/', [ImportController::class, 'store'])->middleware('throttle:20,1')->name('store');
        Route::get('/{batch}', [ImportController::class, 'show'])->name('show');
        Route::put('/{batch}/mapping', [ImportController::class, 'map'])->name('map');
        Route::post('/{batch}/run', [ImportController::class, 'run'])->name('run');
        Route::post('/{batch}/rollback', [ImportController::class, 'rollBack'])->name('rollback');
        Route::get('/{batch}/errors', [ImportController::class, 'errors'])->name('errors');
    });

    // "My Approvals": deciding needs no permission of its own; each step names who decides.
    // The search box across the school (decision 99). Each source checks its own permission.
    Route::get('/search', SearchController::class)->middleware(['auth:sanctum', 'member', 'throttle:120,1'])->name('search');

    Route::middleware(['auth:sanctum', 'member'])->prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', [ApprovalController::class, 'index'])->name('index');
        Route::get('/delegations', [DelegationController::class, 'index'])->name('delegations.index');
        Route::get('/delegations/candidates', [DelegationController::class, 'candidates'])->name('delegations.candidates');
        Route::post('/delegations', [DelegationController::class, 'store'])->name('delegations.store');
        Route::delete('/delegations/{delegation}', [DelegationController::class, 'destroy'])->name('delegations.destroy');
        Route::get('/{approval}', [ApprovalController::class, 'show'])->name('show');
        Route::post('/{approval}/approve', [ApprovalController::class, 'approve'])->name('approve');
        Route::post('/{approval}/reject', [ApprovalController::class, 'reject'])->name('reject');
        Route::post('/{approval}/cancel', [ApprovalController::class, 'cancel'])->name('cancel');
    });

    // Which modules this school uses (decision 80).
    Route::middleware(['auth:sanctum', 'member'])->prefix('school/modules')->name('modules.')->group(function () {
        Route::get('/', [ModuleController::class, 'index'])->middleware('can:school.module.view')->name('index');
        Route::middleware('can:school.module.manage')->group(function () {
            Route::get('/{key}/review', [ModuleController::class, 'review'])->name('review');
            Route::post('/{key}/on', [ModuleController::class, 'switchOn'])->name('on');
            Route::post('/{key}/off', [ModuleController::class, 'switchOff'])->name('off');
        });
    });

    // Who approves what in this school.
    Route::middleware(['auth:sanctum', 'member'])->prefix('approval-workflows')->name('approval-workflows.')->group(function () {
        Route::get('/', [WorkflowController::class, 'index'])->middleware('can:approvals.workflow.view')->name('index');
        Route::put('/{key}', [WorkflowController::class, 'update'])->middleware('can:approvals.workflow.edit')->name('update');
    });

    // Custom fields per entity. Forms read them with the entity's own view permission.
    Route::middleware(['auth:sanctum', 'member'])->prefix('custom-fields')->name('custom-fields.')->group(function () {
        Route::get('/', [CustomFieldController::class, 'entities'])->middleware('can:custom_fields.field.view')->name('entities');
        Route::get('/{entity}', [CustomFieldController::class, 'index'])->name('index');
        Route::middleware('can:custom_fields.field.manage')->group(function () {
            Route::post('/{entity}', [CustomFieldController::class, 'store'])->name('store');
            Route::put('/{entity}/order', [CustomFieldController::class, 'reorder'])->name('reorder');
            Route::put('/{entity}/{field}', [CustomFieldController::class, 'update'])->name('update');
            Route::post('/{entity}/{field}/archive', [CustomFieldController::class, 'archive'])->name('archive');
            Route::post('/{entity}/{field}/restore', [CustomFieldController::class, 'restore'])->name('restore');
        });
    });

    // Messaging: the person's own bell and choices, and the school's log, credit and wording.
    Route::middleware(['auth:sanctum', 'member'])->group(function () {
        Route::prefix('notifications')->name('notifications.')->group(function () {
            Route::get('/', [NotificationController::class, 'index'])->name('index');
            Route::get('/unread', [NotificationController::class, 'unread'])->name('unread');
            Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
            Route::post('/{notification}/read', [NotificationController::class, 'read'])->name('read');
        });
        // Live channels (decision 68): only the person's own channel in this school.
        Route::get('/realtime', RealtimeController::class)->name('realtime');
        Route::post('/broadcasting/auth', [BroadcastController::class, 'authenticate'])->name('broadcasting.auth');
        Route::get('/me/notification-preferences', [PreferenceController::class, 'show'])->name('preferences.show');
        Route::put('/me/notification-preferences', [PreferenceController::class, 'update'])->name('preferences.update');

        Route::prefix('messaging')->name('messaging.')->group(function () {
            Route::get('/messages', [MessageLogController::class, 'index'])->middleware('can:messaging.log.view')->name('messages');
            Route::get('/wallets', [WalletController::class, 'index'])->middleware('can:messaging.wallet.view')->name('wallets');
            Route::get('/wallets/transactions', [WalletController::class, 'transactions'])->middleware('can:messaging.wallet.view')->name('transactions');
            Route::get('/templates', [MessageTemplateController::class, 'index'])->middleware('can:messaging.template.view')->name('templates.index');
            Route::put('/templates/{key}/{channel}/{language}', [MessageTemplateController::class, 'update'])->middleware('can:messaging.template.edit')->name('templates.update');
        });
    });

    // Document templates of this school, and the documents it issued (decision 71).
    Route::middleware(['auth:sanctum', 'member'])->group(function () {
        Route::prefix('document-templates')->name('document-templates.')->group(function () {
            Route::get('/', [DocumentTemplateController::class, 'index'])->middleware('can:documents.template.view')->name('index');
            Route::get('/{key}/{language}', [DocumentTemplateController::class, 'show'])->middleware('can:documents.template.view')->name('show');
            Route::middleware('can:documents.template.edit')->group(function () {
                Route::post('/{key}/{language}/preview', [DocumentTemplateController::class, 'preview'])->middleware('throttle:document-preview')->name('preview');
                Route::post('/{key}/{language}', [DocumentTemplateController::class, 'publish'])->name('publish');
                Route::post('/{key}/{language}/reset', [DocumentTemplateController::class, 'reset'])->name('reset');
            });
        });
        Route::prefix('documents')->name('documents.')->group(function () {
            Route::get('/{document}', [GeneratedDocumentController::class, 'show'])->can('view', 'document')->name('show');
            Route::get('/{document}/pdf', [GeneratedDocumentController::class, 'pdf'])->can('view', 'document')->name('pdf');
            Route::post('/{document}/cancel', [GeneratedDocumentController::class, 'cancel'])->can('cancel', 'document')->name('cancel');
        });
    });

    // Anyone holding a printed document can check it, without signing in.
    Route::get('/verify/{code}', VerificationController::class)->middleware('throttle:verify')->name('documents.verify');

    // The Super Admin console (decision 72). Its permissions exist only at the platform scope, on the admin host.
    Route::middleware(['auth:sanctum', 'member'])->prefix('platform')->name('platform.')->group(function () {
        // The console's home page; each section checks its own permission (decision 77).
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::middleware('can:platform.organization.view')->group(function () {
            Route::get('/organizations', [OrganizationController::class, 'index'])->name('organizations.index');
            Route::get('/organizations/{organization}', [OrganizationController::class, 'show'])->name('organizations.show');
        });
        Route::middleware('can:platform.organization.manage')->group(function () {
            Route::post('/organizations', [OrganizationController::class, 'store'])->name('organizations.store');
            Route::put('/organizations/{organization}', [OrganizationController::class, 'update'])->name('organizations.update');
            Route::post('/organizations/{organization}/status', [OrganizationController::class, 'status'])->name('organizations.status');
            Route::post('/organizations/{organization}/schools', [SchoolController::class, 'store'])->name('schools.store');
            Route::put('/schools/{school}', [SchoolController::class, 'update'])->name('schools.update');
            Route::post('/schools/{school}/domains', [DomainController::class, 'store'])->name('domains.store');
            Route::post('/domains/{host}/verify', [DomainController::class, 'verify'])->name('domains.verify');
            Route::post('/domains/{host}/primary', [DomainController::class, 'primary'])->name('domains.primary');
            Route::delete('/domains/{host}', [DomainController::class, 'destroy'])->name('domains.destroy');
        });

        // Plans, subscriptions and feature overrides (decision 73).
        Route::get('/plans', [PlanController::class, 'index'])->middleware('can:platform.plan.view')->name('plans.index');
        Route::middleware('can:platform.plan.manage')->group(function () {
            Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
            Route::put('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');
            Route::delete('/plans/{plan}', [PlanController::class, 'destroy'])->name('plans.destroy');
        });
        Route::get('/organizations/{organization}/subscription', [SubscriptionController::class, 'show'])->middleware('can:platform.subscription.view')->name('subscriptions.show');
        Route::middleware('can:platform.subscription.manage')->prefix('/organizations/{organization}')->group(function () {
            Route::post('/subscription', [SubscriptionController::class, 'store'])->name('subscriptions.store');
            Route::put('/subscription', [SubscriptionController::class, 'update'])->name('subscriptions.update');
            Route::post('/subscription/renew', [SubscriptionController::class, 'renew'])->name('subscriptions.renew');
            Route::post('/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('subscriptions.cancel');
            Route::put('/overrides', [SubscriptionController::class, 'setOverride'])->name('overrides.set');
            Route::delete('/overrides', [SubscriptionController::class, 'removeOverride'])->name('overrides.remove');
        });

        // Sign-ups and the decision on each (decision 74).
        Route::middleware('can:platform.signup.view')->group(function () {
            Route::get('/signups', [SignUpController::class, 'index'])->name('signups.index');
            Route::get('/signups/{signup}', [SignUpController::class, 'show'])->name('signups.show');
            Route::get('/signups/{signup}/documents/{document}', [SignUpController::class, 'document'])->name('signups.document');
        });
        Route::middleware('can:platform.signup.approve')->group(function () {
            Route::post('/signups/{signup}/approve', [SignUpController::class, 'approve'])->name('signups.approve');
            Route::post('/signups/{signup}/request-changes', [SignUpController::class, 'requestChanges'])->name('signups.request-changes');
            Route::post('/signups/{signup}/reject', [SignUpController::class, 'reject'])->name('signups.reject');
        });

        // Each school's go-live checklist (decision 75).
        Route::middleware('can:platform.implementation.view')->group(function () {
            Route::get('/implementation', [ImplementationController::class, 'index'])->name('implementation.index');
            Route::get('/schools/{school}/implementation', [ImplementationController::class, 'show'])->name('implementation.show');
        });
        Route::put('/schools/{school}/implementation/{key}', [ImplementationController::class, 'update'])
            ->middleware('can:platform.implementation.manage')->where('key', '[a-z0-9_]+')->name('implementation.update');

        // Signing in as a school user for support (decision 76).
        Route::middleware('can:platform.impersonation.start')->group(function () {
            Route::get('/schools/{school}/people', [ImpersonationController::class, 'people'])->name('impersonations.people');
            Route::get('/impersonations', [ImpersonationController::class, 'index'])->name('impersonations.index');
            Route::post('/impersonations', [ImpersonationController::class, 'store'])->middleware('throttle:impersonations')->name('impersonations.store');
            Route::delete('/impersonations/{session}', [ImpersonationController::class, 'destroy'])->name('impersonations.destroy');
        });
    });

    // The public sign-up, only on the app address (decision 74). The private link's key comes in a header.
    Route::middleware(OnlyOnAppHost::class)->prefix('signups')->name('signups.')->group(function () {
        Route::get('/options', [PublicSignUpController::class, 'options'])->name('options');
        Route::post('/', [PublicSignUpController::class, 'store'])->middleware('throttle:signups')->name('store');
        Route::middleware('throttle:signup-steps')->group(function () {
            Route::get('/{signup}', [PublicSignUpController::class, 'show'])->name('show');
            Route::put('/{signup}', [PublicSignUpController::class, 'update'])->name('update');
            Route::post('/{signup}/mobile-code', [PublicSignUpController::class, 'sendCode'])->name('mobile-code');
            Route::post('/{signup}/mobile-verify', [PublicSignUpController::class, 'verifyCode'])->name('mobile-verify');
            Route::post('/{signup}/documents', [PublicSignUpController::class, 'startDocument'])->name('documents.store');
            Route::post('/{signup}/documents/{document}/confirm', [PublicSignUpController::class, 'confirmDocument'])->name('documents.confirm');
            Route::get('/{signup}/documents/{document}', [PublicSignUpController::class, 'downloadDocument'])->name('documents.show');
            Route::post('/{signup}/submit', [PublicSignUpController::class, 'submit'])->name('submit');
        });
    });

    // Files. Who may upload is set by each file category; who may read, by the record the file belongs to.
    Route::middleware(['auth:sanctum', 'member', 'throttle:uploads'])->prefix('files')->name('files.')->group(function () {
        Route::post('/', [FileController::class, 'store'])->name('store');
        Route::post('/{file}/confirm', [FileController::class, 'confirm'])->name('confirm');
        Route::get('/{file}', [FileController::class, 'show'])->name('show');
        Route::get('/{file}/download', [FileController::class, 'download'])->name('download');
    });
});
