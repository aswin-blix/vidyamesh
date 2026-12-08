<?php

namespace App\Modules\Fees\Support;

use App\Modules\Fees\Enums\FeeHeadKind;

/**
 * The fee heads most Indian schools use (decision 111), for "Add the usual fee heads": each with
 * its group, kind, whether it is optional or charged for part of the year, its priority among
 * demands due the same day, and the account of the books' template it is posted to (document 10, Section 4).
 */
final class UsualFeeHeads
{
    /** @return array<string, array{name: string, group: string, kind: FeeHeadKind, optional: bool, pro_rated: bool, priority: int, account: string}> */
    public static function all(): array
    {
        $head = fn (string $name, string $group, FeeHeadKind $kind, string $account, int $priority, bool $optional = false, bool $proRated = false) => [
            'name' => $name, 'group' => $group, 'kind' => $kind, 'optional' => $optional, 'pro_rated' => $proRated, 'priority' => $priority, 'account' => $account,
        ];

        return [
            'admission' => $head('Admission Fee', 'Admission', FeeHeadKind::OneTime, '4120', 10),
            'caution_deposit' => $head('Caution Deposit', 'Deposits', FeeHeadKind::Deposit, '2130', 15),
            'tuition' => $head('Tuition Fee', 'Tuition', FeeHeadKind::Recurring, '4110', 20, proRated: true),
            'term' => $head('Term Fee', 'Tuition', FeeHeadKind::Recurring, '4190', 30, proRated: true),
            'exam' => $head('Examination Fee', 'Tuition', FeeHeadKind::Recurring, '4190', 40),
            'computer' => $head('Computer Fee', 'Activities', FeeHeadKind::Recurring, '4190', 50, proRated: true),
            'activity' => $head('Activity Fee', 'Activities', FeeHeadKind::Recurring, '4190', 60, optional: true),
            'transport' => $head('Transport Fee', 'Transport', FeeHeadKind::Recurring, '4130', 70, optional: true, proRated: true),
            'late_fee' => $head('Late Fee', 'Fines', FeeHeadKind::Fine, '4210', 90),
            'cheque_bounce' => $head('Cheque Bounce Charge', 'Fines', FeeHeadKind::Fine, '4310', 95),
        ];
    }
}
