<?php

/*
| Students (decision 90).
*/

return [
    'title' => 'Students',
    'admission_series' => 'Admission numbers',
    'admission_no_taken' => 'Admission number :number is already given to another student.',
    'admission_no_full' => 'No free admission number was found. Check the series on Settings → Number series.',
    'year_closed' => 'Academic year :year is closed. Students are admitted into a year that is not closed.',
    'section_unknown' => 'Choose a section of this academic year.',
    'section_archived' => 'Section :section is archived. Choose another.',
    'admitted_after_year' => 'The admission date is after academic year :year ends.',
    'photo_invalid' => 'Upload the photo again: the file was not found or is not a picture for a student.',
    'single_girl_child' => 'Only a girl is recorded as a single girl child.',
    'state_unknown' => 'Choose a state from the list.',
    'digits' => [
        'aadhaar_last4' => 'Give the last four digits of the Aadhaar number.',
        'apaar_id' => 'An APAAR ID has 12 digits.',
        'pen' => 'A PEN has 11 digits.',
        'pin_code' => 'A PIN code has 6 digits and does not start with 0.',
    ],
    'born_before_admission' => 'The date of birth must be before the admission date.',
    'taken' => [
        'admission_no' => 'This admission number was just given to another student. Save again with another.',
        'apaar_id' => 'Another student already has this APAAR ID.',
        'pen' => 'Another student already has this PEN.',
    ],
];
