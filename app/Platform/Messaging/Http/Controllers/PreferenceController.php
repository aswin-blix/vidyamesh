<?php

namespace App\Platform\Messaging\Http\Controllers;

use App\Platform\Messaging\Actions\SavePreferences;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Http\Requests\SavePreferencesRequest;
use App\Platform\Messaging\Preferences;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;

/** The signed-in person's own message choices: what may reach them where, and their quiet hours. */
class PreferenceController
{
    public function __construct(private readonly Tenancy $tenancy, private readonly Preferences $preferences) {}

    public function show(): JsonResponse
    {
        return $this->respond();
    }

    public function update(SavePreferencesRequest $request, SavePreferences $action): JsonResponse
    {
        /** @var array{quiet_hours: array{from: string, to: string}, choices: list<array{category: string, channel: string, enabled: bool}>} $data */
        $data = $request->validated();
        $action->handle((int) $this->tenancy->require()->userId, $data['quiet_hours'], $data['choices']);

        return $this->respond();
    }

    private function respond(): JsonResponse
    {
        $userId = (int) $this->tenancy->require()->userId;
        $choices = [];

        foreach (SavePreferences::categories() as $category) {
            foreach (SavePreferences::channels() as $channel) {
                $choices[] = [
                    'category' => $category->value,
                    'channel' => $channel->value,
                    'enabled' => $this->preferences->allows($userId, $category, $channel),
                ];
            }
        }

        return response()->json(['data' => [
            'quiet_hours' => $this->preferences->quietHours($userId),
            'choices' => $choices,
            'locked_categories' => array_values(array_map(fn (MessageCategory $c) => $c->value, array_filter(MessageCategory::cases(), fn ($c) => ! $c->canOptOut()))),
            'channels' => array_map(fn (Channel $c) => $c->value, SavePreferences::channels()),
        ]]);
    }
}
