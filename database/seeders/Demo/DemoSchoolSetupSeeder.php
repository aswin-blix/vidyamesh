<?php

namespace Database\Seeders\Demo;

use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Sri Vidya's legal entities and bank accounts (decision 79): the trust that runs the schools,
 * with its accounts, and its transport company, still waiting for its accounting basis.
 * Bharathi has none, so its checklist shows the go-live check failing.
 */
class DemoSchoolSetupSeeder extends Seeder
{
    public function run(Tenancy $tenancy): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The demo data must never be loaded in production.');
        }

        $trust = Organization::on('platform')->where('slug', 'sri-vidya-trust')->firstOrFail();

        $tenancy->run(TenantContext::organization($trust->id), function (): void {
            if (LegalEntity::query()->exists()) {
                return;
            }

            $educational = LegalEntity::query()->create([
                'name' => 'Sri Vidya Educational Trust',
                'kind' => LegalEntityKind::Trust,
                'pan' => 'AAATS1234F',
                'tan' => 'CHES12345A',
                'gstin' => '33AAATS1234F1Z0',
                'registration_no' => 'BK-IV 112/2004, Sub-Registrar, T. Nagar',
                'address' => '14, Bazaar Street, T. Nagar, Chennai 600017',
                'accounting_basis' => AccountingBasis::Accrual,
                'books_start_on' => CarbonImmutable::parse('2027-04-01'),
            ]);
            $this->account($educational, 'State Bank of India', 'T. Nagar', '30214567890', 'SBIN0001234', BankAccountType::Current);
            $this->account($educational, 'Indian Bank', 'Madurai Main', '6123452468', 'IDIB000M012', BankAccountType::Current);

            LegalEntity::query()->create([
                'name' => 'Sri Vidya Transport Services Private Limited',
                'kind' => LegalEntityKind::Company,
                'pan' => 'AAJCS5678K',
                'gstin' => '33AAJCS5678K1ZR',
                'address' => '3, Rajaji Road, Madurai 625001',
            ]);
        });
    }

    private function account(LegalEntity $entity, string $bank, string $branch, string $number, string $ifsc, BankAccountType $type): void
    {
        $account = new BankAccount(['legal_entity_id' => $entity->id, 'bank_name' => $bank, 'branch' => $branch, 'ifsc' => $ifsc, 'account_type' => $type]);
        $account->setNumber($number);
        $account->save();
    }
}
