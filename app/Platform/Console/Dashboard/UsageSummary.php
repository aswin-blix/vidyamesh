<?php

namespace App\Platform\Console\Dashboard;

use App\Platform\Console\Dashboard\Models\PlatformUsageDay;
use App\Platform\Console\Subscriptions\OrganizationPlan;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Models\Message;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Messages per day and channel across the platform (decision 77). Summarised nightly from the
 * `messages` table into `platform_usage_days`, so the dashboard reads a few small rows.
 */
final class UsageSummary
{
    /** Days summarised again every night: receipts and retries keep changing them for a while. */
    public const RECENT_DAYS = 3;

    /** How far back a missing day is filled in. */
    public const CATCH_UP_DAYS = 62;

    private const SENT = ['sent', 'delivered', 'read'];

    /** Summarises the recent days, and any missing day in the catch-up window. @return int days summarised */
    public function run(?CarbonImmutable $today = null): int
    {
        $today ??= OrganizationPlan::today();
        $first = $today->subDays(self::CATCH_UP_DAYS);

        $done = PlatformUsageDay::query()->where('day', '>=', $first->toDateString())->distinct()->pluck('day')
            ->map(fn ($day) => substr((string) $day, 0, 10))->all();

        $count = 0;
        for ($day = $first; $day->lessThan($today); $day = $day->addDay()) {
            $recent = $day->greaterThanOrEqualTo($today->subDays(self::RECENT_DAYS));
            if ($recent || ! in_array($day->toDateString(), $done, true)) {
                $this->summarise($day);
                $count++;
            }
        }

        return $count;
    }

    /** Counts one day in India, by channel, and replaces that day's rows. */
    public function summarise(CarbonImmutable $day): void
    {
        $start = $day->setTimezone('Asia/Kolkata')->startOfDay();
        $date = $start->toDateString();
        $now = CarbonImmutable::now('UTC');

        // A row for every channel, even with nothing sent, so a summarised day is never mistaken for a missing one.
        $totals = [];
        foreach (Channel::cases() as $channel) {
            $totals[$channel->value] = ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'units' => 0, 'cost' => BigDecimal::zero()];
        }

        // Streamed a row at a time: a busy day has many messages, and the sums stay exact.
        $rows = Message::on('platform')->toBase()
            ->where('created_at', '>=', $start->utc())->where('created_at', '<', $start->addDay()->utc())
            ->select(['channel', 'status', 'units', 'cost'])->cursor();

        foreach ($rows as $row) {
            $channel = (string) $row->channel;
            $status = (string) $row->status;
            $totals[$channel] ??= ['sent' => 0, 'failed' => 0, 'skipped' => 0, 'units' => 0, 'cost' => BigDecimal::zero()];
            if (in_array($status, self::SENT, true)) {
                $totals[$channel]['sent']++;
            } elseif ($status === 'failed' || $status === 'skipped') {
                $totals[$channel][$status]++;
            }
            $totals[$channel]['units'] += (int) $row->units;
            $totals[$channel]['cost'] = $totals[$channel]['cost']->plus((string) $row->cost);
        }

        DB::connection('platform')->transaction(function () use ($totals, $date, $now) {
            PlatformUsageDay::query()->where('day', $date)->delete();
            foreach ($totals as $channel => $total) {
                PlatformUsageDay::query()->create([
                    'day' => $date,
                    'channel' => $channel,
                    'sent' => $total['sent'],
                    'failed' => $total['failed'],
                    'skipped' => $total['skipped'],
                    'units' => $total['units'],
                    'cost' => (string) $total['cost']->toScale(2),
                    'summarised_at' => $now,
                ]);
            }
        });
    }

    /**
     * Totals per channel from the first to the last day, inclusive.
     *
     * @return array<string, array{sent: int, failed: int, skipped: int, units: int, cost: string}>
     */
    public function totals(CarbonImmutable $first, CarbonImmutable $last): array
    {
        $result = [];
        $days = PlatformUsageDay::query()->whereBetween('day', [$first->toDateString(), $last->toDateString()])->orderBy('channel')->get();

        foreach ($days->groupBy('channel') as $channel => $rows) {
            $result[(string) $channel] = [
                'sent' => (int) $rows->sum('sent'),
                'failed' => (int) $rows->sum('failed'),
                'skipped' => (int) $rows->sum('skipped'),
                'units' => (int) $rows->sum('units'),
                'cost' => (string) $rows->reduce(fn (BigDecimal $sum, PlatformUsageDay $day) => $sum->plus($day->cost), BigDecimal::zero())->toScale(2),
            ];
        }

        return $result;
    }

    /** The latest day summarised, or null before the first night. */
    public function lastDay(): ?string
    {
        $day = PlatformUsageDay::query()->max('day');

        return $day === null ? null : substr((string) $day, 0, 10);
    }
}
