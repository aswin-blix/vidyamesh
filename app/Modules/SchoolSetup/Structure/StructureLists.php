<?php

namespace App\Modules\SchoolSetup\Structure;

/** The school's structure lists by key (decision 85). */
final class StructureLists
{
    /** @return array<string, StructureList> */
    public static function all(): array
    {
        $lists = [new ClassList, new StreamList, new ShiftList, new HouseList, new RoomList, new SubjectList];

        return array_combine(array_map(fn (StructureList $l) => $l->key(), $lists), $lists);
    }

    public static function get(string $key): StructureList
    {
        return self::all()[$key] ?? abort(404);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::all());
    }
}
