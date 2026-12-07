<?php

namespace Database\Seeders\Demo;

use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Models\Account;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Books (decision 110, Phase 4a M1 part A): the books of Sri Vidya Educational Trust are set up
 * from the template with its two bank accounts, for 2027-28, the year its books start. Nothing is
 * posted: the posting rules come with part B. The transport company's books are left for setting
 * up by hand (and for the browser journey). Bharathi has no legal entity yet.
 */
class DemoBooksSeeder extends Seeder
{
    public function run(Tenancy $tenancy, SetUpBooks $books): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();

        $tenancy->run(TenantContext::school($trust->id, $chennai->id), function () use ($books) {
            $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
            if (! Account::query()->where('legal_entity_id', $entity->id)->exists()) {
                $books->run($entity);
            }
        });
    }
}
