<?php

namespace App\Platform\Console\SignUps\Enums;

/** The three documents a sign-up needs before it can be sent for review (decision 74). */
enum DocumentKind: string
{
    /** Registration of the trust, society or company. */
    case Registration = 'registration';
    /** Recognition or affiliation letter of the school. */
    case Recognition = 'recognition';
    /** Letter authorising the contact person to act for the organization. */
    case Authorisation = 'authorisation';

    public const MAX_BYTES = 5 * 1024 * 1024;

    public const TYPES = ['application/pdf', 'image/jpeg', 'image/png'];
}
