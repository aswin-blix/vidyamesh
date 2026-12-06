<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\SubjectKind;
use App\Modules\SchoolSetup\Models\Subject;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use LogicException;

/** The subjects the school teaches (decision 85). */
final class SubjectList extends StructureList
{
    public function key(): string
    {
        return 'subjects';
    }

    public function auditName(): string
    {
        return 'subject';
    }

    public function model(): string
    {
        return Subject::class;
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'name_local' => ['nullable', 'string', 'max:80'],
            'code' => ['nullable', 'string', 'max:10'],
            'board_code' => ['nullable', 'string', 'max:10'],
            'kind' => ['required', Rule::enum(SubjectKind::class)],
        ];
    }

    public function unique(): array
    {
        return ['name', 'code'];
    }

    public function attributes(array $data, Model $item): array
    {
        return [
            'name' => $data['name'], 'name_local' => $data['name_local'] ?? null, 'code' => $data['code'] ?? null,
            'board_code' => $data['board_code'] ?? null, 'kind' => $data['kind'],
        ];
    }

    public function present(Model $item): array
    {
        $item instanceof Subject || throw new LogicException('Not a Subject.');

        return ['name' => $item->name, 'name_local' => $item->name_local, 'code' => $item->code, 'board_code' => $item->board_code, 'kind' => $item->kind->value];
    }

    public function inUse(Model $item): ?string
    {
        $item instanceof Subject || throw new LogicException('Not a Subject.');

        return StructureUse::reason('subject_id', $item->id);
    }
}
