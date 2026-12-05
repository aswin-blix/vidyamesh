<?php

namespace App\Platform\Console\Implementation\Enums;

/** Where one item of a school's implementation tracker stands (decision 75). */
enum ItemStatus: string
{
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    // Waiting on someone outside the school and Vidyamesh: a gateway, the DLT operator, Meta.
    case Waiting = 'waiting';
    case Done = 'done';
    case NotNeeded = 'not_needed';

    /** Nothing more to do: it counts as finished. */
    public function isClosed(): bool
    {
        return $this === self::Done || $this === self::NotNeeded;
    }

    /** @return list<string> */
    public static function openValues(): array
    {
        return [self::NotStarted->value, self::InProgress->value, self::Waiting->value];
    }
}
