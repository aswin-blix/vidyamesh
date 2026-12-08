<?php

namespace App\Modules\Guardians;

use App\Modules\Guardians\Contracts\StudentGuardians;
use App\Modules\Guardians\Messaging\GuardianRecipient;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\Guardians\Models\PickupPerson;
use App\Modules\Guardians\Policies\PickupPersonPolicy;
use App\Modules\Guardians\Search\GuardianSearch;
use App\Modules\Guardians\Support\GuardiansForStudents;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Files\FileCategories;
use App\Platform\Files\FileCategory;
use App\Platform\Messaging\Recipients;
use App\Platform\Modules\ModuleServiceProvider;
use App\Platform\Search\Search;
use App\Platform\Search\SearchSource;
use Illuminate\Support\Facades\Gate;

/** Guardians (decision 94): a student's parents and guardians, their links, siblings and the family view. */
class GuardiansServiceProvider extends ModuleServiceProvider
{
    /** Pickup persons' photos, for the student's page and the gate (decision 95). */
    public const PICKUP_PHOTOS = 'guardians.pickup_photo';

    protected function declarations(): void
    {
        $this->routes(__DIR__.'/routes.php');
        Gate::policy(PickupPerson::class, PickupPersonPolicy::class);
        FileCategories::define(new FileCategory(self::PICKUP_PHOTOS, ['image/png' => ['png'], 'image/jpeg' => ['jpg', 'jpeg'], 'image/webp' => ['webp']], 2 * 1024 * 1024, 'guardians.profile.edit', thumbnails: true));
        AuditSubjects::register('pickup_person', PickupPerson::class);
        AuditSubjects::register('guardian', Guardian::class);
        AuditSubjects::register('guardian_link', GuardianLink::class);
        // Guardians for students another module adds, such as the student importer (decision 104). Core: always on.
        $this->contract(StudentGuardians::class, GuardiansForStudents::class, whenOff: GuardiansForStudents::class);
        Search::define(new SearchSource('guardians', ['guardians.profile.view'], GuardianSearch::class, order: 20));
        // Guardians as message recipients, for receipts and later every message to families (decision 121).
        Recipients::register(GuardianRecipient::TYPE, fn (int $id) => GuardianRecipient::find($id));
    }
}
