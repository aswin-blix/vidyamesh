<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Structure\StructureList;
use App\Platform\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Archives an item of a structure list, or brings it back (decision 85). Nothing in these lists
 * is deleted. An item still in use is not archived; one whose name has since been taken is not
 * brought back.
 */
final class ArchiveStructureItem
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveStructureItem $save) {}

    public function archive(StructureList $list, Model $item): Model
    {
        if ($item->getAttribute('archived_at') !== null) {
            return $item;
        }
        if (($reason = $list->inUse($item)) !== null) {
            throw ValidationException::withMessages(['item' => $reason]);
        }

        $item->forceFill(['archived_at' => now()])->save();
        $this->audit->record("school.{$list->auditName()}_archived", $item, label: (string) $item->getAttribute('name'));

        return $item;
    }

    public function restore(StructureList $list, Model $item): Model
    {
        if ($item->getAttribute('archived_at') === null) {
            return $item;
        }
        $this->save->assertUnique($list, $item, $item->getAttributes());

        $item->forceFill(['archived_at' => null])->save();
        $this->audit->record("school.{$list->auditName()}_restored", $item, label: (string) $item->getAttribute('name'));

        return $item;
    }
}
