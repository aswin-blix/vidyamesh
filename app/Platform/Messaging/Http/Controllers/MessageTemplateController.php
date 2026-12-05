<?php

namespace App\Platform\Messaging\Http\Controllers;

use App\Platform\Messaging\Actions\SaveMessageTemplate;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Http\Requests\SaveMessageTemplateRequest;
use App\Platform\Messaging\MessageTemplates;
use App\Platform\Messaging\Models\MessageTemplate;
use App\Platform\Messaging\TemplateDefinition;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;

/**
 * The messages modules send, and this school's wording for each channel and language.
 * Without a row of its own the school sends the default text; a paid channel sends nothing
 * until the school's own approved template is entered.
 */
class MessageTemplateController
{
    public function index(): JsonResponse
    {
        $rows = MessageTemplate::query()->get()->keyBy(fn (MessageTemplate $row) => "{$row->template_key}|{$row->channel->value}|{$row->language}");
        $definitions = MessageTemplates::definitions();
        ksort($definitions);

        $data = [];
        foreach ($definitions as $definition) {
            $texts = [];
            foreach ($definition->channels as $channel) {
                foreach (MessageTemplates::LANGUAGES as $language) {
                    $texts[] = $this->text($definition, $channel, $language, $rows->get("{$definition->key}|{$channel->value}|{$language}"));
                }
            }

            $data[] = [
                'key' => $definition->key,
                'name' => __("messaging.template_names.{$definition->key}"),
                'category' => $definition->category->value,
                'variables' => $definition->variables,
                'channels' => array_map(fn (Channel $channel) => $channel->value, $definition->channels),
                'texts' => $texts,
            ];
        }

        return response()->json(['data' => $data]);
    }

    public function update(SaveMessageTemplateRequest $request, string $key, string $channel, string $language, SaveMessageTemplate $action): JsonResponse
    {
        try {
            $definition = MessageTemplates::definition($key);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        $channelCase = Channel::tryFrom($channel);
        abort_if($channelCase === null || ! in_array($language, MessageTemplates::LANGUAGES, true), 404);

        /** @var array{subject?: ?string, body: string, dlt_template_id?: ?string, whatsapp_template_name?: ?string, provider_status?: ?string} $data */
        $data = $request->validated();
        $row = $action->handle($definition, $channelCase, $language, $data);

        return response()->json(['data' => $this->text($definition, $channelCase, $language, $row)]);
    }

    /** @return array<string, mixed> */
    private function text(TemplateDefinition $definition, Channel $channel, string $language, ?MessageTemplate $row): array
    {
        $default = MessageTemplates::defaultText($definition, $channel, $language);

        return [
            'channel' => $channel->value,
            'language' => $language,
            'customised' => $row !== null,
            'subject' => $row !== null ? $row->subject : $default?->subject,
            'body' => $row !== null ? $row->body : $default?->body,
            'dlt_template_id' => $row?->dlt_template_id,
            'whatsapp_template_name' => $row?->whatsapp_template_name,
            'needs_approval' => $channel->isPaid(),
            'provider_status' => $channel->isPaid() ? ($row->provider_status ?? 'draft') : null,
            'version' => $row?->version,
        ];
    }
}
