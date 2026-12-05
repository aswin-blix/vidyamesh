<?php

namespace App\Platform\Messaging\Actions;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Models\NotificationPreference;
use Illuminate\Support\Facades\DB;

/** Saves a person's message choices for this organization. In-app messages cannot be switched off. */
class SavePreferences
{
    /** @return list<MessageCategory> the categories a person may switch off */
    public static function categories(): array
    {
        return array_values(array_filter(MessageCategory::cases(), fn (MessageCategory $category) => $category->canOptOut()));
    }

    /** @return list<Channel> the channels a person chooses about */
    public static function channels(): array
    {
        return [Channel::Push, Channel::Email, Channel::WhatsApp, Channel::Sms, Channel::Voice];
    }

    /**
     * @param  array{from: string, to: string}  $quietHours
     * @param  list<array{category: string, channel: string, enabled: bool}>  $choices
     */
    public function handle(int $userId, array $quietHours, array $choices): void
    {
        DB::transaction(function () use ($userId, $quietHours, $choices): void {
            NotificationPreference::query()->updateOrCreate(
                ['user_id' => $userId, 'category' => null, 'channel' => null],
                ['enabled' => true, 'quiet_from' => $quietHours['from'], 'quiet_to' => $quietHours['to']],
            );

            foreach ($choices as $choice) {
                NotificationPreference::query()->updateOrCreate(
                    ['user_id' => $userId, 'category' => $choice['category'], 'channel' => $choice['channel']],
                    ['enabled' => $choice['enabled']],
                );
            }
        });
    }
}
