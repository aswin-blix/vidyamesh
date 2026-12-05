<?php

namespace App\Platform\Messaging;

use App\Platform\Audit\AuditSubjects;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;
use App\Platform\Messaging\Jobs\DeliverMessage;
use App\Platform\Messaging\Models\MessageBatch;
use App\Platform\Messaging\Models\MessageTemplate;
use App\Platform\Messaging\Realtime\PersonalChannel;
use App\Platform\Messaging\Recipients\MemberRecipient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

/** Modules declare their messages with MessageTemplates::define() in their own providers. */
class MessagingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ChannelDrivers::class);
    }

    public function boot(): void
    {
        AuditSubjects::register('message_template', MessageTemplate::class);

        self::registerChannels();

        Recipients::register(MemberRecipient::TYPE, fn (int $id) => MemberRecipient::find($id));

        MessageTemplates::define(new TemplateDefinition('messaging.no_credit', MessageCategory::Service, ['channel'], [Channel::InApp, Channel::Email]));

        // Providers take so many messages a minute; the slowest channel a batch may use sets its pace.
        RateLimiter::for('messaging', function (DeliverMessage $job) {
            /** @var array<string, int> $limits */
            $limits = config('messaging.throttle_per_minute');
            $order = MessageBatch::query()->whereKey($job->batchId)->value('channel_order');
            $channels = is_string($order) ? (array) json_decode($order, true) : [];
            $perMinute = min([$limits['push'] ?? 1200, ...array_map(fn ($channel) => $limits[$channel] ?? 600, $channels)]);

            return Limit::perMinute($perMinute)->by('messaging:'.implode(',', $channels));
        });
    }

    /** The live channels people may listen to, on the current broadcaster (decision 68). */
    public static function registerChannels(): void
    {
        Broadcast::channel(PersonalChannel::PATTERN, fn ($user, string $school, string $person) => app(PersonalChannel::class)->allows($school, $person));
    }
}
