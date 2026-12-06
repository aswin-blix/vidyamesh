<?php

namespace App\Modules\SchoolSetup\Http\Requests;

use App\Modules\SchoolSetup\Structure\Mediums;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The rules adding and changing a section share (decision 85). */
final class SectionRules
{
    /** @return array<string, mixed> */
    public static function shared(): array
    {
        return [
            'stream_id' => ['nullable', 'string', 'ulid'],
            'shift_id' => ['nullable', 'string', 'ulid'],
            'medium' => ['required', 'string', Rule::in(Mediums::CODES)],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:200'],
            'room_id' => ['nullable', 'string', 'ulid'],
        ];
    }

    /** @return array<string, mixed> empty strings as null */
    public static function clean(Request $request): array
    {
        return array_map(fn ($v) => $v === '' ? null : $v, $request->only(['stream_id', 'shift_id', 'medium', 'capacity', 'room_id']));
    }
}
