<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\ClassStage;

/**
 * The usual classes of an Indian school, Pre-KG to Class 12 (decision 85). A school adds a run
 * of them in one step and renames any it calls differently.
 */
final class ClassPresets
{
    /** @return list<array{code: string, name: string, stage: ClassStage, level: int}> */
    public static function all(): array
    {
        $classes = [
            ['code' => 'PKG', 'name' => 'Pre-KG', 'stage' => ClassStage::PrePrimary, 'level' => -2],
            ['code' => 'LKG', 'name' => 'LKG', 'stage' => ClassStage::PrePrimary, 'level' => -1],
            ['code' => 'UKG', 'name' => 'UKG', 'stage' => ClassStage::PrePrimary, 'level' => 0],
        ];
        foreach (range(1, 12) as $n) {
            $classes[] = ['code' => (string) $n, 'name' => "Class {$n}", 'stage' => match (true) {
                $n <= 5 => ClassStage::Primary,
                $n <= 8 => ClassStage::Middle,
                $n <= 10 => ClassStage::Secondary,
                default => ClassStage::SeniorSecondary,
            }, 'level' => $n];
        }

        return $classes;
    }

    /** @return list<string> */
    public static function codes(): array
    {
        return array_column(self::all(), 'code');
    }
}
