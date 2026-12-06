<?php

namespace App\Modules\SchoolSetup\Enums;

/** What a batch is for (decision 85). Language and elective batches are of a subject. */
enum BatchKind: string
{
    case Language = 'language';
    case Elective = 'elective';
    case Club = 'club';
    case Remedial = 'remedial';
    case Foundation = 'foundation';

    public function needsSubject(): bool
    {
        return in_array($this, [self::Language, self::Elective], true);
    }
}
