<?php

namespace App\Platform\Documents\Policies;

use App\Platform\Access\Policies\Policy;
use App\Platform\Documents\DocumentTypes;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Identity\Models\User;

/**
 * An issued document is seen with its type's view permission and cancelled with its issue
 * permission, unless its module cancels it itself (a TC, after approval, decision 107).
 */
class GeneratedDocumentPolicy extends Policy
{
    public function view(User $user, GeneratedDocument $document): bool
    {
        return DocumentTypes::has($document->type_key) && $this->holds($user, DocumentTypes::get($document->type_key)->viewPermission);
    }

    public function cancel(User $user, GeneratedDocument $document): bool
    {
        if (! DocumentTypes::has($document->type_key)) {
            return false;
        }
        $type = DocumentTypes::get($document->type_key);

        return ! $type->cancelledByModule && $this->holds($user, $type->issuePermission);
    }
}
