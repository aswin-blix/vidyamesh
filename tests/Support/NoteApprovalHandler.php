<?php

namespace Tests\Support;

use App\Platform\Approvals\Contracts\ApprovalHandler;
use App\Platform\Approvals\Models\ApprovalRequest;
use RuntimeException;

/** Plays the part of a module: writes the outcome onto the note waiting for approval. */
class NoteApprovalHandler implements ApprovalHandler
{
    public function approved(ApprovalRequest $request): void
    {
        $note = ProbeNote::query()->findOrFail($request->subject_id);

        if ($note->body === 'explode') {
            throw new RuntimeException('The module could not finish the action.');
        }

        $note->update(['body' => 'approved']);
    }

    public function rejected(ApprovalRequest $request): void
    {
        ProbeNote::query()->findOrFail($request->subject_id)->update(['body' => 'closed:'.$request->status->value]);
    }
}
