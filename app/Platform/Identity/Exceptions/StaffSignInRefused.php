<?php

namespace App\Platform\Identity\Exceptions;

use RuntimeException;

/** Why a member of staff cannot be given a sign-in (decision 103). */
final class StaffSignInRefused extends RuntimeException
{
    /** The mobile number is one person's and the email another's. */
    public const TWO_PEOPLE = 'two_people';

    /** The person's staff membership of this school is linked to another staff record. */
    public const LINKED_ELSEWHERE = 'linked_elsewhere';

    public function __construct(public readonly string $reason)
    {
        parent::__construct("A staff sign-in was refused: {$reason}.");
    }
}
