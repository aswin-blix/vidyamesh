<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageCategory;

/**
 * A message a module sends, declared in its provider with MessageTemplates::define().
 * Default wording is in lang/{locale}/message_templates.php under the key, per channel:
 *   'approvals.waiting' => ['in_app' => ['subject' => '…', 'body' => 'Hello {{ name }}'], 'email' => [...]]
 * A school may change the wording; paid channels also need the school's approved provider template.
 */
final readonly class TemplateDefinition
{
    /**
     * @param  list<string>  $variables  the names the text may use, as {{ name }}
     * @param  list<Channel>  $channels  the channels this message may go on
     */
    public function __construct(
        public string $key,
        public MessageCategory $category,
        public array $variables,
        public array $channels,
    ) {}

    /** Push goes with every message that goes in-app, in the in-app wording (decision 67). */
    public function allows(Channel $channel): bool
    {
        if ($channel === Channel::Push) {
            return in_array(Channel::InApp, $this->channels, true);
        }

        return in_array($channel, $this->channels, true);
    }
}
