<?php

namespace Database\Seeders\Demo;

use App\Modules\Fees\Actions\AddUsualFeeHeads;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Fees (decision 111, Phase 4a M2 part A): Sri Vidya Chennai has the Fees module on and the usual
 * fee heads, collected for the trust into its SBI account. Madurai keeps Fees off; Bharathi's plan
 * does not include it.
 */
class DemoFeesSeeder extends Seeder
{
    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();
        $chennai = School::on('platform')->where('slug', 'sri-vidya-chennai')->firstOrFail();

        $tenancy->run(TenantContext::school($trust->id, $chennai->id), function () {
            $modules = app(Modules::class);
            if (! $modules->enabled('fees')) {
                $modules->switchOn('fees');
            }

            if (FeeHead::query()->exists()) {
                return;
            }

            $entity = LegalEntity::query()->where('name', 'Sri Vidya Educational Trust')->firstOrFail();
            $sbi = BankAccount::query()->where('legal_entity_id', $entity->id)->where('bank_name', 'like', 'State Bank%')->firstOrFail();
            app(AddUsualFeeHeads::class)->add($entity->ulid, $sbi->ulid, array_keys(UsualFeeHeads::all()));
        });
    }
}
