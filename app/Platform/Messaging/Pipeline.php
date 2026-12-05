<?php

namespace App\Platform\Messaging;

use App\Platform\Access\PermissionHolders;
use App\Platform\Messaging\Contracts\MessageRecipient;
use App\Platform\Messaging\Drivers\InAppDriver;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageStatus;
use App\Platform\Messaging\Enums\Priority;
use App\Platform\Messaging\Events\AddressReportedInvalid;
use App\Platform\Messaging\Models\CreditTransaction;
use App\Platform\Messaging\Models\Message;
use App\Platform\Messaging\Models\MessageBatch;
use App\Platform\Modules\Ownership;
use App\Platform\Plans\Entitlements;
use App\Platform\Tenancy\Support\TenantCache;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * What happens to one person's message (docs/architecture/11, section 7; decision 65):
 * duplicate check, language, in-app at once, quiet hours, opt-outs, then the ordered
 * channels until one is accepted. Every attempt, and every channel skipped for a reason,
 * is a row in `messages`.
 */
final class Pipeline
{
    public function __construct(
        private readonly MessageTemplates $templates,
        private readonly ChannelDrivers $drivers,
        private readonly Wallets $wallets,
        private readonly Preferences $preferences,
        private readonly TenantCache $cache,
    ) {}

    /**
     * Deliver a batch's message to one person. Returns when to try again if quiet hours
     * hold the rest; the in-app message has gone by then.
     */
    public function deliver(MessageBatch $batch, string $recipientType, int $recipientId, bool $afterQuietHours = false): ?CarbonImmutable
    {
        $recipient = Recipients::find($recipientType, $recipientId);

        if ($recipient === null) {
            return null;
        }

        $language = $this->language($recipient);

        if (! $afterQuietHours) {
            if (! $this->claim($batch, $recipient)) {
                $this->skipped($batch, $recipient, Channel::InApp, $language, 'duplicate');

                return null;
            }

            $this->attempt($batch, $recipient, $language, Channel::InApp);

            $quietUntil = $batch->priority->ignoresQuietHours() ? null : $this->preferences->quietUntil($recipient->userId(), CarbonImmutable::now());
            if ($quietUntil !== null) {
                return $quietUntil;
            }
        }

        // Push goes with in-app, but waits out quiet hours with the rest (decision 67).
        $this->attempt($batch, $recipient, $language, Channel::Push);

        if ($batch->priority === Priority::Emergency) {
            foreach ($this->order($batch) as $channel) {
                $this->attempt($batch, $recipient, $language, $channel);
            }

            return null;
        }

        $this->next($batch, $recipient, $language, after: null);

        return null;
    }

    /** A message failed or got no receipt: try the person's next channel. */
    public function fallBackFrom(Message $message): void
    {
        $batch = $message->batch;
        $recipient = Recipients::find($message->recipient_type, $message->recipient_id);

        if ($recipient !== null && $batch->priority !== Priority::Emergency) {
            $this->next($batch, $recipient, $message->language, after: $message->channel, fallbackOf: $message->id);
        }
    }

    /** The first ordered channel after $after that is accepted. */
    private function next(MessageBatch $batch, MessageRecipient $recipient, string $language, ?Channel $after, ?int $fallbackOf = null): void
    {
        $order = $this->order($batch);
        $start = $after === null ? 0 : (int) array_search($after, $order, true) + 1;

        foreach (array_slice($order, $start) as $channel) {
            $message = $this->attempt($batch, $recipient, $language, $channel, $fallbackOf);

            if ($message !== null && in_array($message->status, [MessageStatus::Sent, MessageStatus::Delivered], true)) {
                return;
            }

            $fallbackOf = $message?->status === MessageStatus::Failed ? $message->id : $fallbackOf;
        }
    }

    /** One try on one channel. Null when the person cannot be reached on it at all. */
    private function attempt(MessageBatch $batch, MessageRecipient $recipient, string $language, Channel $channel, ?int $fallbackOf = null): ?Message
    {
        $definition = MessageTemplates::declared($batch->template_key);
        $address = $recipient->addressFor($channel);

        if (! $definition->allows($channel) || $address === null || $address === '') {
            return null;
        }

        // Asked for while the module was on, or by something that should not have (decision 80).
        if (! Ownership::usable(MessageTemplates::KIND, $definition->key)) {
            return $this->skipped($batch, $recipient, $channel, $language, 'module_off');
        }

        $feature = $channel->planFeature();
        if ($feature !== null && ! app(Entitlements::class)->allows($feature)) {
            return $this->skipped($batch, $recipient, $channel, $language, 'not_in_plan');
        }

        $userId = $recipient->userId();
        if ($userId !== null && $batch->priority !== Priority::Emergency && ! $this->preferences->allows($userId, $batch->category, $channel)) {
            return $this->skipped($batch, $recipient, $channel, $language, 'opted_out');
        }

        $template = $this->templates->resolve($definition, $channel, $language);
        if ($template === null) {
            return $channel->isPaid() ? $this->skipped($batch, $recipient, $channel, $language, 'template_not_approved') : null;
        }

        $subject = $template->subject === null ? null : TemplateText::render($template->subject, $batch->variables);
        $body = TemplateText::render($template->body, $batch->variables);

        $message = $this->record($batch, $recipient, $channel, $template->language, [
            'to_address' => $address,
            'subject' => $subject,
            'body' => $body,
            'template_version' => $template->version,
            'status' => MessageStatus::Queued,
            'fallback_of_id' => $fallbackOf,
        ]);

        $charge = null;
        if ($channel->isPaid()) {
            $units = $channel === Channel::Sms ? SmsUnits::count($body) : 1;
            $charge = $this->wallets->charge($channel, Wallets::price($channel, $units), $units, $batch->id, $message->id);

            if ($charge === null) {
                $message->forceFill(['status' => MessageStatus::Skipped, 'skip_reason' => 'no_credit'])->save();
                $this->tellWalletHolders($channel);

                return $message;
            }
        }

        $data = ['type' => $batch->template_key, 'message' => $message->ulid, 'about_type' => $batch->about_type, 'about_id' => $batch->about_id];
        $driver = match ($channel) {
            Channel::InApp => (new InAppDriver)->withData($data),
            default => $this->drivers->for($channel),
        };

        try {
            $result = $driver->send(new OutgoingMessage($message->ulid, $channel, $address, $subject, $body, $template->language, $template->providerTemplate, $batch->variables, $batch->priority, $data));
        } catch (Throwable $exception) {
            report($exception);
            $result = SendResult::failed('driver_error');
        }

        if (! $result->accepted) {
            $this->refund($charge, $message);
            $message->forceFill(['status' => MessageStatus::Failed, 'provider' => $driver->provider(), 'error_code' => $result->error])->save();

            if ($result->invalidAddress) {
                event(new AddressReportedInvalid($recipient->recipientType(), $recipient->recipientId(), $channel));
            }

            return $message;
        }

        $now = CarbonImmutable::now();
        $message->forceFill([
            'status' => $result->delivered ? MessageStatus::Delivered : MessageStatus::Sent,
            'provider' => $driver->provider(),
            'provider_message_id' => $result->providerMessageId,
            'units' => $charge->units ?? $result->units,
            'cost' => $charge === null ? '0.00' : ltrim($charge->amount, '-'),
            'sent_at' => $now,
            'delivered_at' => $result->delivered ? $now : null,
        ])->save();

        if ($charge !== null) {
            $this->addToBatchCost($batch, Money::of($charge->amount, 'INR')->abs());
        }

        return $message;
    }

    private function addToBatchCost(MessageBatch $batch, Money $amount): void
    {
        DB::transaction(function () use ($batch, $amount): void {
            $locked = MessageBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $locked->forceFill(['cost' => (string) Money::of($locked->cost, 'INR')->plus($amount)->getAmount()])->save();
        });
    }

    /** @return list<Channel> the batch's channels, in order */
    private function order(MessageBatch $batch): array
    {
        return array_values(array_filter(array_map(fn (string $channel) => Channel::tryFrom($channel), $batch->channel_order)));
    }

    private function language(MessageRecipient $recipient): string
    {
        $language = $recipient->preferredLanguage();

        return in_array($language, MessageTemplates::LANGUAGES, true) ? $language : 'en';
    }

    /**
     * The same template to the same person about the same record goes once within the window.
     * A retried job of the same batch is not a duplicate.
     */
    private function claim(MessageBatch $batch, MessageRecipient $recipient): bool
    {
        $key = implode(':', ['messaging', 'sent', $batch->template_key, $recipient->recipientType(), $recipient->recipientId(), $batch->about_type ?? '-', $batch->about_id ?? '-']);
        $seconds = (int) config('messaging.dedupe_minutes', 10) * 60;

        return $this->cache->add($key, $batch->id, $seconds) || (int) $this->cache->get($key) === $batch->id;
    }

    private function skipped(MessageBatch $batch, MessageRecipient $recipient, Channel $channel, string $language, string $reason): Message
    {
        return $this->record($batch, $recipient, $channel, $language, ['status' => MessageStatus::Skipped, 'skip_reason' => $reason]);
    }

    /** @param array<string, mixed> $attributes */
    private function record(MessageBatch $batch, MessageRecipient $recipient, Channel $channel, string $language, array $attributes): Message
    {
        return Message::query()->create([
            'message_batch_id' => $batch->id,
            'template_key' => $batch->template_key,
            'recipient_type' => $recipient->recipientType(),
            'recipient_id' => $recipient->recipientId(),
            'recipient_name' => mb_substr($recipient->displayName(), 0, 150),
            'user_id' => $recipient->userId(),
            'about_type' => $batch->about_type,
            'about_id' => $batch->about_id,
            'channel' => $channel,
            'language' => $language,
            ...$attributes,
        ]);
    }

    private function refund(?CreditTransaction $charge, Message $message): void
    {
        if ($charge !== null) {
            $this->wallets->refund($charge, $message->id);
        }
    }

    /** Out of credit: the school's wallet holders hear about it, at most once a day. */
    private function tellWalletHolders(Channel $channel): void
    {
        try {
            if ($this->wallets->claimLowBalanceNotice($channel)) {
                app(Messaging::class)->toMembers(app(PermissionHolders::class)->memberships('messaging.wallet.view'))
                    ->template('messaging.no_credit', ['channel' => (string) __("messaging.channel_names.{$channel->value}")])
                    ->send();
            }
        } catch (Throwable $exception) {
            Log::warning('Could not tell wallet holders that credit ran out.', ['channel' => $channel->value, 'error' => $exception->getMessage()]);
        }
    }
}
