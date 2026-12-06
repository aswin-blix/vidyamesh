<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\SubjectKind;

/**
 * The usual items of the school's lists, which a school ticks to add in one step (decision 91), as
 * it adds the usual classes (decision 85). Each is saved as the list's own form would save it, so
 * a school renames or changes any afterwards. Only what is the same in every school is here:
 * no board codes, no shift times.
 */
final class UsualItems
{
    /** @return list<array<string, mixed>> each with a `key` and the list's own fields */
    public static function for(string $list): array
    {
        return match ($list) {
            'streams' => self::streams(),
            'houses' => self::houses(),
            'subjects' => self::subjects(),
            default => [],
        };
    }

    /** @return list<string> the lists that have usual items */
    public static function lists(): array
    {
        return ['streams', 'houses', 'subjects'];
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
}
