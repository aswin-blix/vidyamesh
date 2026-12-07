<?php

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Staff;
use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\PasswordConfirmation;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * A member of staff's PAN and bank account (decision 101), for salary and TDS later: changed only
 * after the person's password is asked again, shown whole only on request, and each showing logged.
 */
final class SaveFinancial
{
    public function __construct(private readonly PasswordConfirmation $passwords, private readonly AuditLogger $audit) {}

    /**
     * A PAN or account number left out keeps the one saved; sent empty, it is cleared.
     *
     * @param  array{password: string, pan?: ?string, bank_account_no?: ?string, bank_ifsc?: ?string, bank_name?: ?string}  $data
     */
    public function save(Staff $staff, array $data, User $by): Staff
    {
        $this->passwords->confirm($by, $data['password']);
        if ($staff->status === StaffStatus::Relieved) {
            throw ValidationException::withMessages(['staff' => __('staff.relieved_unchanged', ['name' => $staff->full_name])]);
        }
        $account = array_key_exists('bank_account_no', $data) ? ($data['bank_account_no'] ?? null) : $staff->bank_account_no;
        $ifsc = $data['bank_ifsc'] ?? null;
        if ($account !== null && $ifsc === null) {
            throw ValidationException::withMessages(['bank_ifsc' => __('staff.financial.ifsc_needed')]);
        }
        $pan = array_key_exists('pan', $data) ? ($data['pan'] ?? null) : $staff->pan;
        $staff->setFinancial($pan, $account, $ifsc, $data['bank_name'] ?? null);
        try {
            $staff->save();
        } catch (PDOException $e) {
            if (str_contains($e->getMessage(), 'staff_pan_unique')) {
                throw ValidationException::withMessages(['pan' => __('staff.financial.pan_taken')]);
            }
            throw $e;
        }

        return $staff;
    }

    /**
     * The PAN and account number whole, logging that this person saw them.
     *
     * @return array{pan: ?string, bank_account_no: ?string}
     */
    public function show(Staff $staff): array
    {
        $this->audit->record('staff.financial_viewed', $staff, label: $staff->auditLabel());

        return ['pan' => $staff->pan, 'bank_account_no' => $staff->bank_account_no];
    }
}
