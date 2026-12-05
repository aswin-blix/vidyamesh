<?php

namespace App\Platform\Tenancy\Database;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Monthly partitions for large append-heavy tables (docs/DECISIONS.md, 24).
 * Runs as the owner role: in migrations and in the scheduled partitions:ensure command.
 */
final class Partitions
{
    /** Tables partitioned by month. Each migration that creates one adds it here. */
    public const MONTHLY = ['login_events', 'audit_logs', 'messages', 'notifications'];

    /** Create the partition for the given month and the following months, if missing. */
    public static function ensureMonthly(string $table, CarbonInterface $from, int $monthsAhead): int
    {
        $created = 0;
        $month = $from->copy()->startOfMonth();

        for ($i = 0; $i <= $monthsAhead; $i++) {
            $start = $month->copy()->addMonthsNoOverflow($i);
            $end = $start->copy()->addMonthNoOverflow();
            $name = $table.'_'.$start->format('Y_m');

            $exists = DB::selectOne('select to_regclass(?) as oid', ["public.{$name}"]);

            if ($exists->oid === null) {
                DB::statement(sprintf(
                    "CREATE TABLE %s PARTITION OF %s FOR VALUES FROM ('%s') TO ('%s')",
                    $name, $table, $start->format('Y-m-d'), $end->format('Y-m-d'),
                ));
                self::closeDirectAccess($name);
                $created++;
            }
        }

        return $created;
    }

    /**
     * Rows are reached only through the parent table, where the rights and the
     * row-level security policies are. Nobody reads or writes a partition directly.
     */
    public static function closeDirectAccess(string $partition): void
    {
        $app = config('tenancy.roles.app');
        $platform = config('tenancy.roles.platform');

        DB::statement("REVOKE ALL ON {$partition} FROM {$app}, {$platform}");
    }
}
