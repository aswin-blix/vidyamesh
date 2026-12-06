<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\Room;
use App\Modules\SchoolSetup\Structure\RoomList;
use Illuminate\Support\Facades\DB;

/**
 * Adds a numbered run of rooms of one kind and size, such as Room 101 to Room 110 (decision 91),
 * named by a pattern with # for the number: "Room #".
 * A room the school already has by that name is left as it is.
 */
final class AddNumberedRooms
{
    public const MAX = 50;

    public function __construct(private readonly SaveStructureItem $save) {}

    /** @return list<Room> the rooms added */
    public function handle(string $pattern, int $from, int $to, string $kind, ?int $capacity): array
    {
        $list = new RoomList;

        return DB::transaction(function () use ($list, $pattern, $from, $to, $kind, $capacity) {
            $names = Room::query()->whereNull('archived_at')->pluck('name')->map(fn (string $n) => mb_strtolower($n))->all();
            $added = [];
            foreach (range(min($from, $to), max($from, $to)) as $number) {
                $name = str_replace('#', (string) $number, $pattern);
                if (in_array(mb_strtolower($name), $names, true)) {
                    continue;
                }
                $room = $this->save->handle($list, null, ['name' => $name, 'kind' => $kind, 'capacity' => $capacity]);
                if ($room instanceof Room) {
                    $added[] = $room;
                }
            }

            return $added;
        });
    }
}
