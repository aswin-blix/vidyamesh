<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Models\Stream;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class StreamList extends StructureList
{
    public function key(): string
    {
        return 'streams';
    }

    public function auditName(): string
    {
        return 'stream';
    }

    public function model(): string
    {
        return Stream::class;
    }

    public function rules(): array
    {
        return ['name' => ['required', 'string', 'max:50'], 'code' => ['nullable', 'string', 'max:10']];
    }

    public function attributes(array $data, Model $item): array
    {
        $item instanceof Stream || throw new LogicException('Not a Stream.');

        return ['name' => $data['name'], 'code' => $data['code'] ?? null];
    }

    public function present(Model $item): array
    {
        $item instanceof Stream || throw new LogicException('Not a Stream.');

        return ['name' => $item->name, 'code' => $item->code];
    }

    public function inUse(Model $item): ?string
    {
        $item instanceof Stream || throw new LogicException('Not a Stream.');

        return StructureUse::reason('stream_id', $item->id);
    }
}
