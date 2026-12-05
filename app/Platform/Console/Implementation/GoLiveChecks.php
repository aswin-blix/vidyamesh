<?php

namespace App\Platform\Console\Implementation;

use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use LogicException;

/**
 * The automatic go-live checks the modules declared (decision 79). The console shows each as
 * pass or fail on a school's checklist; H2 is still marked by hand.
 */
final class GoLiveChecks
{
    /** @var array<string, class-string<GoLiveCheck>> */
    private static array $checks = [];

    /** @param  class-string<GoLiveCheck>  $class */
    public static function define(string $key, string $class): void
    {
        if (isset(self::$checks[$key]) && self::$checks[$key] !== $class) {
            throw new LogicException("Go-live check [{$key}] is already defined.");
        }
        self::$checks[$key] = $class;
    }

    /** @return array<string, class-string<GoLiveCheck>> */
    public static function all(): array
    {
        return self::$checks;
    }

    public function __construct(private readonly Tenancy $tenancy) {}

    /** @return list<array{key: string, passes: bool}> */
    public function results(School $school): array
    {
        $context = TenantContext::school($school->organization_id, $school->id);
        $results = [];
        foreach (self::$checks as $key => $class) {
            $results[] = ['key' => $key, 'passes' => (bool) $this->tenancy->run($context, fn () => app($class)->passes())];
        }

        return $results;
    }
}
