<?php

return [
    'accent_too_light' => 'This colour is too light to read on white. Choose a darker one.',
    'picture_invalid' => 'Upload this picture again.',

    // Legal entities and bank accounts (decision 79).
    'pan_invalid' => 'Enter a PAN like AAATS1234F: five letters, four digits, a letter.',
    'tan_invalid' => 'Enter a TAN like CHES12345A: four letters, five digits, a letter.',
    'gstin_invalid' => 'This is not a valid GSTIN. Check each character.',
    'gstin_state_unknown' => 'A GSTIN starts with a state code. These first two digits are not one.',
    'gstin_pan_mismatch' => 'The GSTIN does not contain this entity\'s PAN.',
    'entity_name_taken' => 'The organization already has a legal entity with this name.',
    'entity_gstin_taken' => 'Another legal entity already has this GSTIN.',
    'entity_inactive' => 'This legal entity is inactive. Make it active before adding a bank account.',
    'ifsc_invalid' => 'Enter an IFSC like SBIN0001234: four letters, a zero, then six letters or digits.',
    'account_no_invalid' => 'An account number has 9 to 18 digits.',
    'account_no_mismatch' => 'The two account numbers are not the same.',
    'account_no_taken' => 'This account number is already added to a legal entity.',

    // Academic years and terms (decision 81).
    'year_ends_before_start' => 'The year must end after it starts.',
    'year_too_long' => 'An academic year can be at most :months months long.',
    'year_name_taken' => 'The school already has an academic year with this name.',
    'year_overlaps' => 'These dates overlap the academic year :name.',
    'year_overlaps_other' => 'These dates overlap another academic year.',
    'year_closed' => 'This academic year is closed and cannot be changed.',
    'year_not_planned' => ':name is already active or closed.',
    'year_not_active' => ':name is not active.',
    'year_close_current' => 'This is the current year. Make another active year current before closing it.',
    'term_name_repeated' => 'Two terms have the same name.',
    'term_ends_before_start' => 'A term cannot end before it starts.',
    'term_unknown' => 'This term is not part of the year. Reload the page and try again.',
    'term_outside_year' => ':name must lie inside the academic year.',
    'term_overlaps' => ':name overlaps :other.',
    'term_remove_after_activation' => ':name cannot be removed once the year is active. Change its dates or name instead.',

    // The setup wizard (decision 82).
    'step_not_ready' => 'Some required parts of this step are still missing.',
    // Classes, streams, shifts, houses and rooms (decision 85).
    'structure' => [
        'archived' => 'This is archived. Bring it back before changing it.',
        'taken' => [
            'name' => 'Another one in this list is already called “:value”.',
            'code' => 'Another class already has the short code “:value”.',
        ],
        'next_class_invalid' => 'Choose a class the school has, other than this one, for promotion.',
        'class_promotes_here' => ':class is promoted to this class. Change that first.',
        'shift_ends_before_start' => 'The shift must end after it starts.',
        'cutoff_outside_shift' => 'The attendance cut-off must fall within the shift.',
        'colour_invalid' => 'Choose a colour.',
        'room_pattern' => 'Put one # where the number goes, as in Room #.',
        'too_many_rooms' => 'At most :max rooms at a time.',
    ],
    // The sections of each academic year (decision 85).
    'sections' => [
        'has_students' => 'Section :section has students. Move them to another section before archiving it.',
        'label' => ':section of :year',
        'unknown' => 'Choose one the school has and has not archived.',
        'name_taken' => ':section is already in this year.',
        'name_taken_now' => 'Someone has just added a section of this name. Look at the list again.',
        'name_repeated' => 'Each section name once.',
        'room_taken' => ':section already uses this room in the same shift.',
        'room_taken_now' => 'Someone has just given this room to another section. Look at the list again.',
        'room_one_at_a_time' => 'Give rooms one section at a time.',
        'stream_senior_only' => 'Streams are for the senior secondary classes.',
        'in_use' => ':section of :year uses it. Archive or change that section first.',
        'copy_same_year' => 'Choose another year to copy from.',
    ],
    // The subjects of each class in a year (decision 85).
    'subjects' => [
        'label' => ':class, :year',
        'repeated' => 'Each subject once.',
        'group_too_small' => 'The group “:group” has one subject. A group is a choice, so give it two or more, or leave the group empty.',
        'plan_year_closed' => 'Academic year :year is closed. Its subjects do not change.',
        'plan_no_classes' => 'Add the school\'s classes first; the plan gives each class its subjects.',
        'in_a_stream' => ':subject is already a stream subject of this class. Take it off the stream first.',
        'whole_class' => 'The whole class already takes :subject.',
        'in_use' => ':class takes :subject in :year. Take it off the class first.',
    ],
    // The batches of each academic year (decision 85).
    'batches' => [
        'subject_needed' => 'A language or elective batch needs its subject. Choose it.',
        'name_taken' => 'This year already has a batch called “:name”.',
        'in_use' => 'The batch :batch of :year is for this subject. Archive or change the batch first.',
    ],
    // The school calendar (decision 89).
    'calendar' => [
        'outside_year' => 'Choose dates inside the academic year, :from to :to.',
        'ends_before_start' => 'The last day cannot be before the first.',
        'unknown_class' => 'One of these classes is not in the school\'s list. Look at the list again.',
        'cancelled' => 'This entry is called off and cannot change.',
        'year_dates_used' => 'The calendar has “:title” outside these dates. Change or cancel it first.',
        'no_working_day' => 'At least one day of the week must be a working day.',
        'label' => ':title, :dates',
    ],
    // Decision 110: the books of an entity keep these once entries are posted.
    'books_in_use' => [
        'accounting_basis' => 'Entries are already posted this financial year. The accounting basis changes from the next year.',
        'books_start_on' => 'Entries are already posted. The date the books start from can no longer change.',
    ],
];
