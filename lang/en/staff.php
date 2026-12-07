<?php

/*
| Staff (decision 100).
*/

return [
    'title' => 'Staff',
    'employee_series' => 'Employee numbers',
    'relieved_unchanged' => ':name has been relieved. The record no longer changes.',
    'mobile_invalid' => 'Give a 10-digit Indian mobile number.',
    'department_unknown' => 'Choose a department from the list.',
    'designation_unknown' => 'Choose a designation from the list.',
    'manager_unknown' => 'Choose someone on the staff now.',
    'manager_loop' => 'This person cannot report to someone who reports to them.',
    'state_unknown' => 'Choose a state from the list.',
    'employee_code_full' => 'No free employee number was found. Check the series on Settings → Number series.',
    'employee_code_taken' => 'Employee number :code is already given to someone else.',
    'employee_code_raced' => 'This employee number was just given to someone else. Save again.',
    'photo_invalid' => 'Upload the photo again: the file was not found or is not a picture for a member of staff.',
    'relieved_before_joining' => 'The last working day cannot be before the joining date.',
    'born_before_joining' => 'The date of birth must be before the joining date.',
    'confirmed_after_joining' => 'The confirmation date cannot be before the joining date.',
    'pin_code' => 'A PIN code has 6 digits and does not start with 0.',
    'filter_unknown' => 'Choose a filter from the list.',
    'lists' => [
        'archived' => 'This is archived. Bring it back to change it.',
        'taken' => '“:name” is already in the list.',
        'not_usual' => 'Choose from the usual list.',
    ],
];
