<?php

namespace App\Modules\Staff\Support;

/**
 * The departments and designations most Indian schools have, to tick instead of typing
 * (decision 100, as decision 91 does for houses and subjects).
 */
final class UsualLists
{
    /** @return list<string> */
    public static function of(string $list): array
    {
        return match ($list) {
            'departments' => [
                'Languages', 'Mathematics', 'Science', 'Social Science', 'Computer Science', 'Pre-primary', 'Physical Education',
                'Arts and Music', 'Special Education', 'Administration', 'Accounts', 'Library', 'Transport', 'Maintenance', 'Security',
            ],
            default => [
                'Principal', 'Vice Principal', 'Headmistress', 'Academic Coordinator', 'PGT', 'TGT', 'PRT', 'NTT',
                'Physical Education Teacher', 'Art Teacher', 'Music Teacher', 'Special Educator', 'Counsellor', 'Librarian',
                'Lab Assistant', 'Office Superintendent', 'Accountant', 'Office Assistant', 'Receptionist', 'Nurse', 'Driver',
                'Bus Attendant', 'Attender', 'Housekeeping Staff', 'Security Guard', 'Electrician',
            ],
        };
    }
}
