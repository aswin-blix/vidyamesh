<?php

namespace App\Modules\Staff\Contracts;

/**
 * What the signed-in member of staff teaches (decision 103), for other modules to narrow what
 * they show a class teacher or subject teacher (document 08's "sec" and "sub"). Read from the
 * current teaching allocations of years not closed (decision 102).
 */
interface TeachingScope
{
    /** The staff record the signed-in person's membership is linked to, if any. */
    public function staffId(): ?int;

    /**
     * Sections they are class teacher of.
     *
     * @return list<int>
     */
    public function classTeacherSections(): array;

    /**
     * Sections they are class teacher of or teach a subject in.
     *
     * @return list<int>
     */
    public function sectionsTaught(): array;

    /**
     * Batches they teach.
     *
     * @return list<int>
     */
    public function batchesTaught(): array;
}
