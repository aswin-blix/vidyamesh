<?php

namespace App\Platform\Tenancy\Enums;

/** What a tenant-owned table is scoped to. Decides its columns and its row-level security policy. */
enum TableKind
{
    case Organization;
    case School;
    /** An organization's row that may belong to one of its schools (school_id null: organization-wide). A school sees its own rows and the organization-wide ones. */
    case OrganizationOrSchool;
}
