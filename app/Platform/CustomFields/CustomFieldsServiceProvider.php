<?php

namespace App\Platform\CustomFields;

use App\Platform\Audit\AuditSubjects;
use App\Platform\CustomFields\Models\CustomFieldDefinition;
use Illuminate\Support\ServiceProvider;

/** Modules register their entities with CustomFields::entity() in their own providers. */
class CustomFieldsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        AuditSubjects::register('custom_field', CustomFieldDefinition::class);
    }
}
