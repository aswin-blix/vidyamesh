<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Models\NotificationPreference;
use Carbon\CarbonImmutable;

/** What a person has switched off, and when they do not want to be disturbed. */
final class Preferences
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function allows(int $userId, MessageCategory $category, Channel $channel): bool
    {
        if (! $category->canOptOut() || $channel === Channel::InApp) {
            return true;
        }

        $enabled = NotificationPreference::query()
            ->where('user_id', $userId)->where('category', $category->value)->where('channel', $channel->value)
            ->value('enabled');

        return $enabled === null || (bool) $enabled;
    }

    /** @return array{from: string, to: string} 'HH:MM' in IST */
    public function quietHours(?int $userId): array
    {
        $row = $userId === null ? null : NotificationPreference::query()
            ->where('user_id', $userId)->whereNull('category')->whereNull('channel')->first();

        if ($row !== null && $row->quiet_from !== null && $row->quiet_to !== null) {
            return ['from' => substr($row->quiet_from, 0, 5), 'to' => substr($row->quiet_to, 0, 5)];
        }

        /** @var array{from: string, to: string} $default */
        $default = config('messaging.quiet_hours');

        return $default;
    }

    /** When quiet hours end, if $now falls inside them; null otherwise. Windows may cross midnight. */
    public function quietUntil(?int $userId, CarbonImmutable $now): ?CarbonImmutable
    {
        ['from' => $from, 'to' => $to] = $this->quietHours($userId);

        if ($from === $to) {
            return null;
        }

        $local = $now->setTimezone(self::TIMEZONE);
        $time = $local->format('H:i');
        $inside = $from < $to ? ($time >= $from && $time < $to) : ($time >= $from || $time < $to);

        if (! $inside) {
            return null;
        }

        [$hour, $minute] = array_map('intval', explode(':', $to));
        $end = $local->setTime($hour, $minute);

        return ($end->lessThanOrEqualTo($local) ? $end->addDay() : $end)->utc();
    }
}
