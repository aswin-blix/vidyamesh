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
    'aadhaar_last4' => 'Give the last four digits of the Aadhaar number.',
    // Decision 105: staff from a spreadsheet.
    'import' => [
        'title' => 'Staff',
        'not_future' => 'This date cannot be after today.',
        'classification_dropped' => 'A classification is kept only for teaching staff: it is left out for this row.',
        'code_invalid' => 'An employee number has letters, digits and / - _ . only.',
        'same_as_row' => 'The same as row :row of this file.',
        'aadhaar_invalid' => 'Give the last four digits of the Aadhaar number, or the whole 12-digit number: only the last four are kept.',
        'same_mobile_as_row' => 'The same mobile number as row :row: check it is not the same person twice.',
        'same_email_as_row' => 'The same email as row :row: check it is not the same person twice.',
        'same_mobile_here' => ':name on the staff already has this mobile number: check it is not the same person.',
        'same_email_here' => ':name on the staff already has this email: check it is not the same person.',
        'columns' => [
            'employee_code' => 'Employee number', 'full_name' => 'Full name', 'name_local' => 'Name in the regional language', 'gender' => 'Gender',
            'date_of_birth' => 'Date of birth', 'mobile' => 'Mobile number', 'email' => 'Email', 'staff_type' => 'Teaching or not',
            'classification' => 'Classification', 'designation' => 'Designation', 'department' => 'Department', 'joined_on' => 'Joined on',
            'confirmed_on' => 'Confirmed on', 'police_verified_on' => 'Police verification', 'aadhaar' => 'Aadhaar', 'address_line' => 'Address',
            'city' => 'Town or city', 'state' => 'State', 'pin_code' => 'PIN code',
        ],
    ],
    // Decision 103.
    'sign_in' => [
        'contact_needed' => 'Give :name a mobile number or email first: the sign-in uses it.',
        'roles_needed' => 'Choose at least one role of this school.',
        'two_people' => 'The mobile number of :name is one person\'s and the email another\'s. Correct one of them.',
        'linked_elsewhere' => 'This person already signs in here as another member of staff.',
        'none' => ':name has no sign-in here.',
    ],
    // Decision 102.
    'allocation' => [
        'subject_not_taught' => 'Choose subjects on the list of :section.',
        'teacher_unknown' => 'Choose a teacher on the staff now.',
        'not_teaching' => ':name is not teaching staff.',
        'batch_archived' => 'Batch :batch is archived. Bring it back to give it a teacher.',
        'year_closed' => 'Academic year :year is closed. Who taught in it no longer changes.',
        'year_unknown' => 'Choose academic years from the list.',
        'copy_same' => 'Choose another academic year to copy from.',
        'audit' => [
            'class_teacher' => 'class teacher of :section',
            'subject' => ':subject in :section',
            'batch' => 'batch :batch',
        ],
    ],
    // Decision 101.
    'records' => [
        'file_invalid' => 'Upload the file again: it was not found or is not a staff document.',
        'removed' => 'This was removed. It no longer changes.',
        'reason_needed' => 'Say why it is removed.',
    ],
    'financial' => [
        'ifsc_needed' => 'Give the IFSC of the account\'s branch.',
        'pan_taken' => 'Another member of staff already has this PAN.',
        'pan_invalid' => 'A PAN has five letters, four digits and a letter, such as ABCDE1234F.',
        'account_invalid' => 'An account number has 9 to 18 digits.',
        'ifsc_invalid' => 'An IFSC has 11 characters, such as SBIN0001234.',
    ],
    'lists' => [
        'archived' => 'This is archived. Bring it back to change it.',
        'taken' => '“:name” is already in the list.',
        'not_usual' => 'Choose from the usual list.',
    ],
];
