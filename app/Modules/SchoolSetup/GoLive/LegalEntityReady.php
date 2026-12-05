<?php

namespace App\Modules\SchoolSetup\GoLive;

use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Console\Implementation\GoLiveCheck;

/** Document 16, Section 3: at least one legal entity with a bank account and an accounting basis. */
final class LegalEntityReady implements GoLiveCheck
{
    public function passes(): bool
    {
        return LegalEntity::query()->where('is_active', true)->whereNotNull('accounting_basis')
            ->whereHas('bankAccounts', fn ($q) => $q->where('is_active', true))
            ->exists();
    }
}
