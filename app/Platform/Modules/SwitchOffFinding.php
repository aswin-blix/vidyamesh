<?php

namespace App\Platform\Modules;

/**
 * One thing to clear, or to know, before a module is switched off (decision 80).
 *
 * @param  string  $message  a translation key; `:count` is filled in
 * @param  ?string  $link  the screen where it can be cleared, such as /approvals?box=all
 */
final readonly class SwitchOffFinding
{
    public function __construct(public string $message, public int $count = 1, public ?string $link = null) {}

    /** @return array{message: string, count: int, link: ?string} */
    public function toArray(): array
    {
        return ['message' => (string) trans_choice($this->message, $this->count, ['count' => $this->count]), 'count' => $this->count, 'link' => $this->link];
    }
}
