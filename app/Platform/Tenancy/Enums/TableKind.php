<?php

namespace App\Platform\Tenancy\Enums;

/** What a tenant-owned table is scoped to. Decides its columns and its row-level security policy. */
enum TableKind
{
    case Organization;
    case School;
}
