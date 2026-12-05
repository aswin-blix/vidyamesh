<?php

namespace App\Platform\Audit;

use App\Platform\Audit\Models\AuditLog;
use App\Platform\System\Http\Middleware\AssignRequestId;
use App\Platform\Tenancy\Tenancy;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Writes the audit log (docs/architecture/11, section 10).
 *
 * The scope, the user and any impersonator come from the tenant context; the IP and
 * the request ID from the request. Nothing comes from what the caller was sent.
 * Values of sensitive fields are replaced by a marker, so the log shows that they
 * changed but not what they were.
 *
 * Without a tenant context nothing is written: there is then no tenant data to change.
 * Sign-ins and other identity events have their own log, login_events.
 */
final class AuditLogger
{
    public const HIDDEN = '[hidden]';

    private ?string $reason = null;

    public function __construct(private readonly Tenancy $tenancy) {}

    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  list<string>  $sensitive  keys of $old and $new whose values must not be kept
     */
    public function record(
        string $event,
        ?Model $subject = null,
        ?array $old = null,
        ?array $new = null,
        ?string $reason = null,
        array $sensitive = [],
        ?string $label = null,
    ): ?AuditLog {
        $context = $this->tenancy->current();

        if ($context === null) {
            return null;
        }

        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : app(Request::class);

        $entry = new AuditLog([
            'organization_id' => $context->organizationId,
            'school_id' => $context->isSchool() ? $context->schoolId : null,
            'user_id' => $context->userId,
            'impersonator_id' => $context->impersonatorId,
            'event' => $event,
            'subject_type' => $subject === null ? null : self::subjectType($subject),
            'subject_id' => $subject?->getKey(),
            'subject_label' => $label === null ? null : mb_substr($label, 0, 255),
            'old_values' => $old === null ? null : self::mask($old, $sensitive),
            'new_values' => $new === null ? null : self::mask($new, $sensitive),
            'reason' => $reason ?? $this->reason,
            'ip' => $request?->ip(),
            'request_id' => $request?->headers->get(AssignRequestId::HEADER),
            'occurred_at' => now(),
        ]);
        $entry->save();

        return $entry;
    }

    /**
     * Every entry written inside the callback carries this reason: a cancellation,
     * a correction, an impersonation.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function because(string $reason, Closure $callback): mixed
    {
        $previous = $this->reason;
        $this->reason = $reason;

        try {
            return $callback();
        } finally {
            $this->reason = $previous;
        }
    }

    /** The short name a model is logged under: Role → role, FeeReceipt → fee_receipt. */
    public static function subjectType(Model $model): string
    {
        if (method_exists($model, 'auditSubjectType')) {
            return (string) $model->auditSubjectType();
        }

        return Str::snake(class_basename($model));
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $sensitive
     * @return array<string, mixed>
     */
    private static function mask(array $values, array $sensitive): array
    {
        foreach ($sensitive as $key) {
            if (array_key_exists($key, $values)) {
                $values[$key] = self::HIDDEN;
            }
        }

        return $values;
    }
}
