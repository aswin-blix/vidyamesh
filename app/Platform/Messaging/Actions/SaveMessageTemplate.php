<?php

namespace App\Platform\Messaging\Actions;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Models\MessageTemplate;
use App\Platform\Messaging\TemplateDefinition;
use App\Platform\Messaging\TemplateText;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a school's wording for one message, channel and language. The text may use only the
 * placeholders the module provides. A change of wording is a new version, so the log shows
 * which text each message was sent with.
 */
class SaveMessageTemplate
{
    /** @param array{subject?: ?string, body: string, dlt_template_id?: ?string, whatsapp_template_name?: ?string, provider_status?: ?string} $data */
    public function handle(TemplateDefinition $definition, Channel $channel, string $language, array $data): MessageTemplate
    {
        if (! $definition->allows($channel)) {
            throw ValidationException::withMessages(['channel' => __('messaging.template_channel')]);
        }

        $subject = $channel === Channel::Email || $channel === Channel::InApp ? ($data['subject'] ?? null) : null;
        $unknown = array_diff(TemplateText::placeholders($data['body'].' '.$subject), $definition->variables);

        if ($unknown !== []) {
            throw ValidationException::withMessages(['body' => __('messaging.template_placeholders', [
                'names' => implode(' }}, {{ ', $unknown),
                'allowed' => $definition->variables === [] ? '—' : implode(', ', array_map(fn ($name) => "{{ {$name} }}", $definition->variables)),
            ])]);
        }

        return DB::transaction(function () use ($definition, $channel, $language, $data, $subject) {
            $row = MessageTemplate::query()
                ->where('template_key', $definition->key)->where('channel', $channel->value)->where('language', $language)
                ->lockForUpdate()->first() ?? new MessageTemplate(['template_key' => $definition->key, 'channel' => $channel, 'language' => $language, 'version' => 0]);

            $textChanged = ! $row->exists || $row->body !== $data['body'] || $row->subject !== $subject;

            $row->fill([
                'subject' => $subject,
                'body' => $data['body'],
                'dlt_template_id' => $channel === Channel::Sms || $channel === Channel::Voice ? ($data['dlt_template_id'] ?? null) : null,
                'whatsapp_template_name' => $channel === Channel::WhatsApp ? ($data['whatsapp_template_name'] ?? null) : null,
                'provider_status' => $channel->isPaid() ? ($data['provider_status'] ?? 'draft') : 'draft',
                'version' => $textChanged ? $row->version + 1 : $row->version,
            ])->save();

            return $row;
        });
    }
}
