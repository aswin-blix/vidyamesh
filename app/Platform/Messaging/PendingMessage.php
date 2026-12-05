<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Priority;
use App\Platform\Messaging\Jobs\DeliverMessage;
use App\Platform\Messaging\Models\MessageBatch;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/** A message being put together; send() queues one job per person. */
final class PendingMessage
{
    private ?Model $about = null;

    private ?string $template = null;

    /** @var array<string, string> */
    private array $variables = [];

    private Priority $priority = Priority::Normal;

    /** @param list<array{0: string, 1: int}> $recipients */
    public function __construct(private readonly array $recipients) {}

    /** The record the message is about, for the log and the duplicate check. */
    public function about(Model $record): self
    {
        $this->about = $record;

        return $this;
    }

    /** @param array<string, string|int> $variables */
    public function template(string $key, array $variables = []): self
    {
        $this->template = $key;
        $this->variables = array_map(fn ($value) => (string) $value, $variables);

        return $this;
    }

    public function priority(Priority $priority): self
    {
        $this->priority = $priority;

        return $this;
    }

    public function send(): MessageBatch
    {
        $context = app(Tenancy::class)->require();

        if (! $context->isSchool()) {
            throw new LogicException('Messages are sent from a school.');
        }

        if ($this->template === null) {
            throw new LogicException('Choose a template before sending.');
        }

        $definition = MessageTemplates::definition($this->template);

        $missing = array_diff($definition->variables, array_keys($this->variables));
        if ($missing !== []) {
            throw new InvalidArgumentException("The message [{$definition->key}] needs: ".implode(', ', $missing).'.');
        }

        /** @var list<string> $configured */
        $configured = $this->priority === Priority::Emergency
            ? config('messaging.emergency_channels')
            : config("messaging.channel_order.{$definition->category->value}", []);

        $order = array_values(array_filter($configured, fn (string $channel) => $definition->allows(Enums\Channel::from($channel))));

        $batch = MessageBatch::query()->create([
            'template_key' => $definition->key,
            'category' => $definition->category,
            'priority' => $this->priority,
            'channel_order' => $order,
            'variables' => array_intersect_key($this->variables, array_flip($definition->variables)),
            'about_type' => $this->about?->getMorphClass(),
            'about_id' => $this->about?->getKey(),
            'total' => count($this->recipients),
            'requested_by' => $context->userId,
        ]);

        foreach ($this->recipients as [$type, $id]) {
            DeliverMessage::dispatch($batch->id, $type, $id)->onQueue($this->priority->queue())->afterCommit();
        }

        return $batch;
    }
}
