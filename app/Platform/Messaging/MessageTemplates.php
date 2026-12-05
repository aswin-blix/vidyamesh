<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Models\MessageTemplate;
use App\Platform\Modules\Ownership;
use Illuminate\Support\Facades\Lang;
use InvalidArgumentException;

/** The messages modules declare, and the text each school sends for them. */
final class MessageTemplates
{
    public const LANGUAGES = ['en', 'ta', 'hi'];

    /** A module's messages are left out, and not sent, while the module is off (decision 80). */
    public const KIND = 'message_template';

    /** @var array<string, TemplateDefinition> */
    private static array $definitions = [];

    public static function define(TemplateDefinition $definition): void
    {
        self::$definitions[$definition->key] = $definition;
        Ownership::record(self::KIND, $definition->key);
    }

    public static function definition(string $key): TemplateDefinition
    {
        $definition = self::declared($key);
        Ownership::require(self::KIND, $key);

        return $definition;
    }

    /** The definition whether or not its module is on: the pipeline records why it did not send. */
    public static function declared(string $key): TemplateDefinition
    {
        return self::$definitions[$key] ?? throw new InvalidArgumentException("No message template [{$key}] is defined.");
    }

    public static function has(string $key): bool
    {
        return isset(self::$definitions[$key]) && Ownership::usable(self::KIND, $key);
    }

    /** @return array<string, TemplateDefinition> */
    public static function definitions(): array
    {
        return Ownership::only(self::KIND, self::$definitions);
    }

    /** The default text shipped in the language files, or null if there is none for this channel. */
    public static function defaultText(TemplateDefinition $definition, Channel $channel, string $language): ?ResolvedTemplate
    {
        $key = "message_templates.{$definition->key}.{$channel->value}";

        if (! Lang::hasForLocale($key.'.body', $language)) {
            return null;
        }

        $subject = Lang::hasForLocale($key.'.subject', $language) ? (string) Lang::get($key.'.subject', [], $language) : null;

        return new ResolvedTemplate($subject, (string) Lang::get($key.'.body', [], $language), $language, null, null);
    }

    /**
     * What this school sends on a channel in a language: its own row if it has one, else the
     * default. A paid channel needs the school's approved row (DLT or WhatsApp template).
     * Falls back to English when the language has no text.
     */
    public function resolve(TemplateDefinition $definition, Channel $channel, string $language): ?ResolvedTemplate
    {
        if (! $definition->allows($channel)) {
            return null;
        }

        if ($channel === Channel::Push) {
            return $this->resolve($definition, Channel::InApp, $language);
        }

        foreach (array_unique([$language, 'en']) as $candidate) {
            $row = MessageTemplate::query()
                ->where('template_key', $definition->key)->where('channel', $channel->value)->where('language', $candidate)
                ->first();

            if ($channel->isPaid()) {
                if ($row?->isApproved()) {
                    return new ResolvedTemplate($row->subject, $row->body, $candidate, $row->version,
                        $channel === Channel::WhatsApp ? $row->whatsapp_template_name : $row->dlt_template_id);
                }

                continue;
            }

            if ($row !== null) {
                return new ResolvedTemplate($row->subject, $row->body, $candidate, $row->version, null);
            }

            if (($default = self::defaultText($definition, $channel, $candidate)) !== null) {
                return $default;
            }
        }

        return null;
    }
}
