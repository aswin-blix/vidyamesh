<?php

namespace App\Modules\Guardians\Contracts;

use App\Modules\Students\Models\Student;

/**
 * Guardians for students added by another module, such as the student importer (decision 104).
 * One guardian per person in the organization: the same mobile number and the same name is the
 * same guardian, so brothers and sisters share their parents.
 */
interface StudentGuardians
{
    /**
     * The name of the organization's guardian with this mobile number and another name, if any,
     * so that a check can warn that a new guardian will be added beside them.
     */
    public function otherWithMobile(string $mobile, string $name): ?string;

    /**
     * Links a guardian to the student: the organization's guardian of the same mobile number and
     * name, or a new one. The first linked is the primary contact.
     *
     * @param  array{full_name: string, mobile: ?string, email?: ?string, occupation?: ?string}  $guardian
     * @param  string  $relation  father, mother, guardian or other
     */
    public function link(Student $student, array $guardian, string $relation): void;

    /**
     * The names of the student's father, mother and other guardian, as certificates print them
     * (a TC, decision 107): the current links, the primary contact first where two share a relation.
     *
     * @return array{father: ?string, mother: ?string, guardian: ?string}
     */
    public function parentNames(Student $student): array;

    /**
     * The same for many students at once, with the occupation of the first parent named, as a
     * register prints them (decision 109). Students without guardians are left out.
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{father: ?string, mother: ?string, guardian: ?string, occupation: ?string}> by student ID
     */
    public function parentsOf(array $studentIds): array;

    /** Ends every current link of the student, for a reason. The guardians stay. */
    public function endAll(Student $student, string $reason, int $userId): void;
}
