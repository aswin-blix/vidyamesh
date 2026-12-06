<?php

namespace App\Modules\SchoolSetup\Structure;

/**
 * A ready-made plan of what each class takes under CBSE (decision 93), for a school with no
 * earlier year to copy from. Subjects are named as in UsualItems: the plain names up to Class 8,
 * CBSE's own from Class 9. A list with a group name is a choice, one subject each. The school
 * changes any class's list afterwards.
 */
final class CbsePlan
{
    /** Streams of Classes 11 and 12, by name in lower case. */
    public const STREAMS = ['science', 'commerce', 'humanities'];

    /**
     * The list of a class of this level, for the whole class.
     *
     * @return list<array{0: string, 1: ?string}> subject name, choice group
     */
    public static function forLevel(int $level): array
    {
        $second = [['Hindi', 'Second language'], ['Tamil', 'Second language']];

        return match (true) {
            $level <= 0 => [['English', null], ['Mathematics', null], ['Environmental Studies', null], ['Art Education', null]],
            $level <= 2 => [['English', null], ...$second, ['Mathematics', null], ['Art Education', null], ['Physical Education', null]],
            $level <= 5 => [['English', null], ...$second, ['Mathematics', null], ['Environmental Studies', null], ['Art Education', null], ['Physical Education', null]],
            $level <= 8 => [
                ['English', null], ...$second, ['Sanskrit', 'Third language'], ['French', 'Third language'],
                ['Mathematics', null], ['Science', null], ['Social Science', null],
                ['Art Education', null], ['Physical Education', null], ['Work Education', null],
            ],
            $level <= 10 => [
                ['English Language and Literature', null],
                ['Hindi Course A', 'Second language'], ['Hindi Course B', 'Second language'], ['Tamil', 'Second language'], ['Sanskrit', 'Second language'], ['French', 'Second language'],
                ['Mathematics Standard', 'Mathematics'], ['Mathematics Basic', 'Mathematics'],
                ['Science', null], ['Social Science', null],
                ['Computer Applications', 'Skill subject'], ['Information Technology', 'Skill subject'], ['Artificial Intelligence', 'Skill subject'],
                ['Art Education', null], ['Physical Education', null],
            ],
            default => [['English Core', null]],
        };
    }

    /**
     * A stream's own list in Classes 11 and 12, added to the class's.
     *
     * @return list<array{0: string, 1: ?string}>
     */
    public static function forStream(string $stream): array
    {
        return match (mb_strtolower($stream)) {
            'science' => [
                ['Physics', null], ['Chemistry', null], ['Mathematics', 'Elective'], ['Biology', 'Elective'],
                ['Computer Science', 'Fifth subject'], ['Informatics Practices', 'Fifth subject'], ['Physical Education', 'Fifth subject'], ['Biotechnology', 'Fifth subject'],
            ],
            'commerce' => [
                ['Accountancy', null], ['Business Studies', null], ['Economics', null],
                ['Mathematics', 'Fifth subject'], ['Applied Mathematics', 'Fifth subject'], ['Informatics Practices', 'Fifth subject'], ['Physical Education', 'Fifth subject'], ['Entrepreneurship', 'Fifth subject'],
            ],
            'humanities' => [
                ['History', null], ['Political Science', null], ['Geography', 'Elective'], ['Psychology', 'Elective'], ['Sociology', 'Elective'],
                ['Economics', 'Fifth subject'], ['Physical Education', 'Fifth subject'], ['Informatics Practices', 'Fifth subject'],
            ],
            default => [],
        };
    }

    /**
     * How a subject of the plan is added when the school does not have it: the plain usual item,
     * given CBSE's code where CBSE has one of that name; else CBSE's.
     *
     * @return ?array<string, mixed> the subject list's fields
     */
    public static function subject(string $name): ?array
    {
        $find = fn (string $set) => collect(UsualItems::for('subjects', $set))->first(fn (array $i) => mb_strtolower($i['name']) === mb_strtolower($name));
        $plain = $find('general');
        $cbse = $find('cbse');
        $item = $plain === null ? $cbse : [...$plain, 'board_code' => $cbse['board_code'] ?? null];

        return $item === null ? null : array_diff_key($item, array_flip(UsualItems::NOT_FIELDS));
    }
}
