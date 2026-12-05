<?php

namespace App\Platform\Tenancy;

use App\Platform\Tenancy\Exceptions\MissingTenantContext;
use Closure;
use Illuminate\Database\DatabaseManager;
use Illuminate\Support\Facades\Context;
use Throwable;

/**
 * Holds the current tenant context and keeps the database session in step with it.
 *
 * Every change is written to the PostgreSQL session as well, because the
 * row-level security policies read their values from there. The application
 * scopes are the first layer; the database is the second, and does not depend
 * on any developer remembering anything.
 *
 * Only the tenancy middleware and the queue bridge start and end a context.
 */
final class Tenancy
{
    public const TENANT_CONNECTION = 'tenant';

    private ?TenantContext $current = null;

    public function __construct(private readonly DatabaseManager $db) {}

    public function current(): ?TenantContext
    {
        return $this->current;
    }

    public function require(): TenantContext
    {
        return $this->current ?? throw MissingTenantContext::general();
    }

    public function begin(TenantContext $context): void
    {
        // The database first: if it cannot be told, the context is not set at all.
        $this->writeSession($context);
        $this->current = $context;

        Context::add('tenant', [
            'scope' => $context->scope->value,
            'organization_id' => $context->organizationId,
            'school_id' => $context->schoolId,
        ]);
    }

    public function end(): void
    {
        $this->current = null;
        Context::forget('tenant');

        try {
            $this->writeSession(null);
        } catch (Throwable $e) {
            $connection = $this->db->connection(self::TENANT_CONNECTION);

            // Inside a failed transaction the statement cannot run, but rolling back
            // restores the settings the session had before the transaction began.
            // Otherwise drop the connection: a new one starts with nothing set.
            if ($connection->transactionLevel() === 0) {
                $connection->disconnect();
            }

            report($e);
        }
    }

    /**
     * Run a callback inside a context, then return to whatever was set before.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(TenantContext $context, Closure $callback): mixed
    {
        $previous = $this->current;
        $this->begin($context);

        try {
            return $callback();
        } finally {
            $this->restore($previous);
        }
    }

    public function restore(?TenantContext $previous): void
    {
        $previous === null ? $this->end() : $this->begin($previous);
    }

    private function writeSession(?TenantContext $context): void
    {
        $this->db->connection(self::TENANT_CONNECTION)->statement(
            "select set_config('app.scope', ?, false), set_config('app.organization_id', ?, false), "
            ."set_config('app.school_id', ?, false), set_config('app.user_id', ?, false)",
            [
                $context === null ? '' : $context->scope->value,
                (string) $context?->organizationId,
                (string) $context?->schoolId,
                (string) $context?->userId,
            ],
        );
    }
}
