<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\SubjectKind;

/**
 * The usual items of the school's lists, which a school ticks to add in one step (decision 91), as
 * it adds the usual classes (decision 85). Each is saved as the list's own form would save it, so
 * a school renames or changes any afterwards. A list may have more than one set: subjects come
 * plain, or as CBSE names them with its subject codes.
 */
final class UsualItems
{
    /** Keys of an item that are not fields of the list: its key, and the stage it is grouped under. */
    public const NOT_FIELDS = ['key', 'stage'];

    /**
     * @return list<array<string, mixed>> each with a `key` and the list's own fields, and maybe a
     *                                    `stage` to group it under; empty for an unknown set
     */
    public static function for(string $list, string $set = 'general'): array
    {
        return self::sets($list)[$set] ?? [];
    }

    /** @return array<string, list<array<string, mixed>>> the list's sets, by key */
    public static function sets(string $list): array
    {
        return match ($list) {
            'streams' => ['general' => self::streams()],
            'shifts' => ['general' => self::shifts()],
            'houses' => ['general' => self::houses()],
            'subjects' => ['general' => self::subjects(), 'cbse' => self::cbseSubjects()],
            default => [],
        };
    }

    /** @return list<string> the lists that have usual items */
    public static function lists(): array
    {
        return ['streams', 'shifts', 'houses', 'subjects'];
    }

    /**
     * Common school timings. The attendance cut-off is left for the school to set.
     *
     * @return list<array<string, mixed>>
     */
    private static function shifts(): array
    {
        $shift = fn (string $key, string $name, string $from, string $to) => ['key' => $key, 'name' => $name, 'starts_at' => $from, 'ends_at' => $to, 'attendance_cutoff_at' => null];

        return [
            $shift('regular', 'Regular', '09:00', '15:30'),
            $shift('full_day', 'Full day', '09:00', '16:20'),
            $shift('early', 'Early', '08:00', '14:30'),
            $shift('kindergarten', 'Kindergarten', '09:00', '12:30'),
            $shift('morning', 'Morning', '07:30', '12:30'),
            $shift('afternoon', 'Afternoon', '12:30', '17:30'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function streams(): array
    {
        return [
            ['key' => 'science', 'name' => 'Science', 'code' => 'SCI'],
            ['key' => 'commerce', 'name' => 'Commerce', 'code' => 'COM'],
            ['key' => 'humanities', 'name' => 'Humanities', 'code' => 'HUM'],
            ['key' => 'vocational', 'name' => 'Vocational', 'code' => 'VOC'],
        ];
    }

    /** @return list<array<string, mixed>> the colour houses, and houses named after great Indians */
    private static function houses(): array
    {
        return [
            ['key' => 'red', 'name' => 'Red House', 'colour' => '#c62828'],
            ['key' => 'blue', 'name' => 'Blue House', 'colour' => '#1565c0'],
            ['key' => 'green', 'name' => 'Green House', 'colour' => '#2e7d32'],
            ['key' => 'yellow', 'name' => 'Yellow House', 'colour' => '#f9a825'],
            ['key' => 'tagore', 'name' => 'Tagore', 'colour' => '#6a1b9a'],
            ['key' => 'raman', 'name' => 'Raman', 'colour' => '#00838f'],
            ['key' => 'shivaji', 'name' => 'Shivaji', 'colour' => '#ef6c00'],
            ['key' => 'ashoka', 'name' => 'Ashoka', 'colour' => '#4e342e'],
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function subjects(): array
    {
        $subject = fn (string $key, string $name, string $code, SubjectKind $kind) => ['key' => $key, 'name' => $name, 'code' => $code, 'kind' => $kind->value];
        $language = SubjectKind::Language;
        $scholastic = SubjectKind::Scholastic;
        $co = SubjectKind::CoScholastic;

        return [
            $subject('english', 'English', 'ENG', $language),
            $subject('tamil', 'Tamil', 'TAM', $language),
            $subject('hindi', 'Hindi', 'HIN', $language),
            $subject('sanskrit', 'Sanskrit', 'SAN', $language),
            $subject('telugu', 'Telugu', 'TEL', $language),
            $subject('malayalam', 'Malayalam', 'MAL', $language),
            $subject('kannada', 'Kannada', 'KAN', $language),
            $subject('french', 'French', 'FRE', $language),
            $subject('mathematics', 'Mathematics', 'MAT', $scholastic),
            $subject('evs', 'Environmental Studies', 'EVS', $scholastic),
            $subject('science', 'Science', 'SCI', $scholastic),
            $subject('social_science', 'Social Science', 'SST', $scholastic),
            $subject('computer_science', 'Computer Science', 'CS', $scholastic),
            $subject('physics', 'Physics', 'PHY', $scholastic),
            $subject('chemistry', 'Chemistry', 'CHE', $scholastic),
            $subject('biology', 'Biology', 'BIO', $scholastic),
            $subject('botany', 'Botany', 'BOT', $scholastic),
            $subject('zoology', 'Zoology', 'ZOO', $scholastic),
            $subject('accountancy', 'Accountancy', 'ACC', $scholastic),
            $subject('business_studies', 'Business Studies', 'BST', $scholastic),
            $subject('commerce', 'Commerce', 'COMM', $scholastic),
            $subject('economics', 'Economics', 'ECO', $scholastic),
            $subject('history', 'History', 'HIS', $scholastic),
            $subject('geography', 'Geography', 'GEO', $scholastic),
            $subject('political_science', 'Political Science', 'POL', $scholastic),
            $subject('informatics_practices', 'Informatics Practices', 'IP', $scholastic),
            $subject('physical_education', 'Physical Education', 'PE', $co),
            $subject('art_education', 'Art Education', 'ART', $co),
            $subject('music', 'Music', 'MUS', $co),
            $subject('work_education', 'Work Education', 'WE', $co),
            $subject('value_education', 'Value Education', 'VE', $co),
        ];
    }

    /**
     * The common CBSE subjects with CBSE's own names and subject codes (checked 06/12/2026 against
     * published lists; the school can change any). CBSE gives Class 10 and Class 12 different codes
     * and names (English Language and Literature 184, English Core 301); Tamil keeps its name, so
     * the senior one says which classes it is for.
     *
     * @return list<array<string, mixed>>
     */
    private static function cbseSubjects(): array
    {
        $language = SubjectKind::Language;
        $scholastic = SubjectKind::Scholastic;
        $subject = fn (string $stage, string $key, string $name, string $code, string $board, SubjectKind $kind) => [
            'key' => "cbse_{$key}", 'stage' => $stage, 'name' => $name, 'code' => $code, 'board_code' => $board, 'kind' => $kind->value,
        ];
        $ten = fn (string $key, string $name, string $code, string $board, SubjectKind $kind) => $subject('secondary', $key, $name, $code, $board, $kind);
        $twelve = fn (string $key, string $name, string $code, string $board, SubjectKind $kind) => $subject('senior_secondary', $key, $name, $code, $board, $kind);

        return [
            $ten('english_ll', 'English Language and Literature', 'ELL', '184', $language),
            $ten('hindi_a', 'Hindi Course A', 'HIN-A', '002', $language),
            $ten('hindi_b', 'Hindi Course B', 'HIN-B', '085', $language),
            $ten('tamil', 'Tamil', 'TAM', '006', $language),
            $ten('telugu', 'Telugu', 'TEL', '007', $language),
            $ten('malayalam', 'Malayalam', 'MAL', '012', $language),
            $ten('kannada', 'Kannada', 'KAN', '015', $language),
            $ten('sanskrit', 'Sanskrit', 'SAN', '122', $language),
            $ten('french', 'French', 'FRE', '018', $language),
            $ten('maths_standard', 'Mathematics Standard', 'MAT-S', '041', $scholastic),
            $ten('maths_basic', 'Mathematics Basic', 'MAT-B', '241', $scholastic),
            $ten('science', 'Science', 'SCI', '086', $scholastic),
            $ten('social_science', 'Social Science', 'SST', '087', $scholastic),
            $ten('computer_applications', 'Computer Applications', 'CA', '165', $scholastic),
            $ten('information_technology', 'Information Technology', 'IT', '402', $scholastic),
            $ten('artificial_intelligence', 'Artificial Intelligence', 'AI', '417', $scholastic),
            $twelve('english_core', 'English Core', 'ENG-C', '301', $language),
            $twelve('english_elective', 'English Elective', 'ENG-E', '001', $language),
            $twelve('hindi_core', 'Hindi Core', 'HIN-C', '302', $language),
            $twelve('hindi_elective', 'Hindi Elective', 'HIN-E', '002', $language),
            $twelve('tamil_senior', 'Tamil (Classes 11 and 12)', 'TAM-12', '106', $language),
            $twelve('sanskrit_core', 'Sanskrit Core', 'SAN-C', '322', $language),
            $twelve('mathematics', 'Mathematics', 'MAT', '041', $scholastic),
            $twelve('applied_mathematics', 'Applied Mathematics', 'MAT-A', '241', $scholastic),
            $twelve('physics', 'Physics', 'PHY', '042', $scholastic),
            $twelve('chemistry', 'Chemistry', 'CHE', '043', $scholastic),
            $twelve('biology', 'Biology', 'BIO', '044', $scholastic),
            $twelve('biotechnology', 'Biotechnology', 'BT', '045', $scholastic),
            $twelve('accountancy', 'Accountancy', 'ACC', '055', $scholastic),
            $twelve('business_studies', 'Business Studies', 'BST', '054', $scholastic),
            $twelve('economics', 'Economics', 'ECO', '030', $scholastic),
            $twelve('entrepreneurship', 'Entrepreneurship', 'ENT', '066', $scholastic),
            $twelve('history', 'History', 'HIS', '027', $scholastic),
            $twelve('geography', 'Geography', 'GEO', '029', $scholastic),
            $twelve('political_science', 'Political Science', 'POL', '028', $scholastic),
            $twelve('psychology', 'Psychology', 'PSY', '037', $scholastic),
            $twelve('sociology', 'Sociology', 'SOC', '039', $scholastic),
            $twelve('computer_science', 'Computer Science', 'CS', '083', $scholastic),
            $twelve('informatics_practices', 'Informatics Practices', 'IP', '065', $scholastic),
            $twelve('physical_education', 'Physical Education', 'PE', '048', $scholastic),
        ];
    }
}
