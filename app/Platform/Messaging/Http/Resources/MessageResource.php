<?php

namespace App\Platform\Messaging\Http\Resources;

use App\Platform\Messaging\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Message */
class MessageResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'template' => $this->template_key,
            'recipient' => $this->recipient_name,
            'channel' => $this->channel->value,
            'to' => $this->maskedAddress(),
            'language' => $this->language,
            'subject' => $this->subject,
            'body' => $this->body,
            'status' => $this->status->value,
            'reason' => $this->skip_reason ?? $this->error_code,
            'is_fallback' => $this->fallback_of_id !== null,
            'units' => $this->units,
            'cost' => $this->cost,
            'created_at' => $this->created_at->toIso8601String(),
            'sent_at' => $this->sent_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
        ];
    }

    /** Numbers and addresses are shown in part: the log is for checking delivery, not for finding people. */
    private function maskedAddress(): ?string
    {
        $to = $this->to_address;

        if ($to === null || $this->channel->value === 'in_app') {
            return null;
        }

        if (str_contains($to, '@')) {
            [$name, $domain] = explode('@', $to, 2);

            return mb_substr($name, 0, 2).'•••@'.$domain;
        }

        return strlen($to) > 4 ? str_repeat('•', strlen($to) - 4).substr($to, -4) : $to;
    }
}
