<?php

/*
| Students (decision 90).
*/

return [
    'title' => 'Students',
    'admission_series' => 'Admission numbers',
    'tc_series' => 'Transfer certificate numbers',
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
        'aadhaar' => 'Another student of this school already has this Aadhaar number.',
    ],
    // Decision 106: leaving and coming back.
    'leaving' => [
        'status_unknown' => 'Choose withdrawn or struck off.',
        'not_studying' => ':name is not studying here now.',
        'not_enrolled' => ':name is not in a section of a year that is open.',
        'date_outside' => 'Give a date from :from to :to.',
        'not_left' => ':name is studying here: there is nothing to re-admit.',
        'date_in_year' => 'Give a date within :year.',
        'back_after_leaving' => 'Give a date after they left, :date.',
    ],
    // Decision 108: promotion into the next year.
    'promotion' => [
        'no_next_year' => 'Add the academic year after :year first, on Settings → Academic years.',
        'not_waiting' => 'A student in the list has already been decided or has left. Open the section again.',
        'already_in_year' => ':name is already in :year.',
        'not_last_class' => ':name is in :class, which goes up to :next: promote or keep them back.',
        'no_next_class' => ':class has no next class, so :name passes out or is kept back.',
        'choose_section' => 'Choose a section of :class in :year for :name.',
        'nothing_chosen' => 'Choose what happens to at least one student.',
        'passed_out_reason' => 'Passed out of :class',
        'already_undone' => 'This promotion has already been taken back.',
        'in_use' => 'The students have been given roll numbers, batches or other changes in :year, so this promotion can no longer be taken back.',
        'undone_reason' => 'Promotion taken back: :reason',
    ],
    // Decision 107: transfer certificates.
    'tc' => [
        'document' => 'Transfer certificate',
        'workflow' => 'Transfer certificate',
        'cancel_workflow' => 'Cancelling a transfer certificate',
        'request_title' => 'Transfer certificate for :name (:number)',
        'cancel_title' => 'Cancel TC :number of :name',
        'last_day_needed' => 'Give the last day the student attended.',
        'applied_outside' => 'Give a date from the admission, :from, to today.',
        'already_waiting' => 'A transfer certificate for :name is already waiting for approval.',
        'already_issued' => ':name already has transfer certificate :number. Cancel it first to issue a corrected one.',
        'not_possible' => 'A transfer certificate is issued to a student studying here or who has left: :name is neither.',
        'not_issued' => 'Only an issued transfer certificate can be cancelled.',
        'filter_unknown' => 'Choose which transfer certificates to show.',
        'languages' => ['en' => 'English', 'ta' => 'Tamil', 'hi' => 'Hindi'],
        // What a template may print, for Settings → Document templates.
        'fields' => [
            'student' => [
                'full_name' => 'Name of the student', 'name_local' => 'Name in the regional script', 'admission_no' => 'Admission number',
                'admission_date' => 'Date of admission', 'admitted_class' => 'Class admitted into', 'date_of_birth' => 'Date of birth',
                'date_of_birth_words' => 'Date of birth in words', 'gender' => 'Gender', 'father_name' => 'Father\'s name', 'mother_name' => 'Mother\'s name',
                'guardian_name' => 'Guardian\'s name', 'nationality' => 'Nationality', 'religion' => 'Religion', 'category' => 'Category',
                'community' => 'Community or caste', 'mother_tongue' => 'Mother tongue', 'emis' => 'State student ID (EMIS)', 'pen' => 'PEN', 'apaar_id' => 'APAAR ID',
            ],
            'tc' => [
                'last_class' => 'Class last studied in', 'last_class_level' => 'Class last studied in, as a number', 'section' => 'Section',
                'medium' => 'Medium of instruction', 'subjects' => 'Subjects studied (a list)', 'last_attended_on' => 'Last day attended',
                'applied_on' => 'Date of application', 'reason' => 'Reason for leaving', 'going_to' => 'School or place going to', 'conduct' => 'Conduct and character',
                'promotion' => 'Qualified for promotion', 'working_days' => 'Working days', 'days_present' => 'Days present', 'remarks' => 'Remarks',
            ],
        ],
        // The words printed on a TC in English; lang/ta and lang/hi have the same in Tamil and Hindi.
        'words' => [
            'gender' => ['male' => 'Male', 'female' => 'Female', 'transgender' => 'Transgender'],
            'religion' => ['hindu' => 'Hindu', 'muslim' => 'Muslim', 'christian' => 'Christian', 'sikh' => 'Sikh', 'buddhist' => 'Buddhist', 'jain' => 'Jain', 'parsi' => 'Parsi', 'other' => 'Other'],
            'category' => ['general' => 'General', 'obc' => 'OBC', 'sc' => 'SC', 'st' => 'ST', 'ews' => 'EWS'],
            'promotion' => ['yes' => 'Yes', 'no' => 'No', 'results_awaited' => 'Results awaited'],
            'medium' => ['en' => 'English', 'ta' => 'Tamil', 'hi' => 'Hindi', 'te' => 'Telugu', 'kn' => 'Kannada', 'ml' => 'Malayalam', 'mr' => 'Marathi', 'bn' => 'Bengali', 'gu' => 'Gujarati', 'pa' => 'Punjabi', 'or' => 'Odia', 'ur' => 'Urdu'],
        ],
    ],
    // Decision 104: students with their parents, from a spreadsheet.
    'import' => [
        'title' => 'Students with parents',
        'no_year' => 'The school has no current academic year. Make one current on Academic years first.',
        'section_unknown' => 'There is no section ":section" of this class in :year. Add it on Sections, or give the stream where two streams share it.',
        'admission_no_invalid' => 'An admission number has letters, digits and / - _ . only.',
        'same_as_row' => 'The same as row :row of this file.',
        'aadhaar_invalid' => 'Give the last four digits of the Aadhaar number, or the whole 12-digit number as on the card.',
        'guardian_name_needed' => 'Give the name with the mobile number.',
        'guardian_number_shared' => ':other already has this mobile number. :name will be added as another guardian with it.',
        'same_student_as_row' => 'The same name and date of birth as row :row: check it is not the same student twice.',
        'same_student_here' => 'A student of this name and date of birth is already in the school: check it is not the same student.',
        'rolled_back' => 'The import was rolled back',
        'columns' => [
            'admission_no' => 'Admission number', 'admission_date' => 'Admission date', 'class' => 'Class', 'section' => 'Section', 'stream' => 'Stream',
            'full_name' => 'Full name', 'name_local' => 'Name in the regional language', 'date_of_birth' => 'Date of birth', 'gender' => 'Gender',
            'blood_group' => 'Blood group', 'category' => 'Category', 'community' => 'Community', 'religion' => 'Religion', 'mother_tongue' => 'Mother tongue',
            'nationality' => 'Nationality', 'aadhaar' => 'Aadhaar', 'apaar_id' => 'APAAR ID', 'pen' => 'PEN', 'state_student_id' => 'EMIS or state student ID',
            'is_rte' => 'Admitted under RTE', 'address_line' => 'Address', 'city' => 'Town or city', 'state' => 'State', 'pin_code' => 'PIN code',
            'previous_school' => 'Previous school', 'father_name' => "Father's name", 'father_mobile' => "Father's mobile", 'father_email' => "Father's email",
            'father_occupation' => "Father's occupation", 'mother_name' => "Mother's name", 'mother_mobile' => "Mother's mobile", 'mother_email' => "Mother's email",
            'mother_occupation' => "Mother's occupation", 'guardian_name' => "Guardian's name", 'guardian_mobile' => "Guardian's mobile",
        ],
    ],
    // Decision 98: corrections to name, date of birth and category, which the Principal approves.
    'correction' => [
        'workflow' => 'Correct a student\'s name, date of birth or category',
        'title' => 'Correct the details of :name (:number)',
        'reason_needed' => 'Say why the name, date of birth or category is corrected, such as the certificate it follows.',
        'already_waiting' => 'A correction of this student is already waiting for approval. Wait for the decision, or withdraw it in Approvals.',
        'none' => 'none',
    ],
    'bulk' => [
        'field_unknown' => 'Choose what to change from the list.',
        'students_unknown' => 'Some of the chosen students were not found in this year. Open the list again.',
        'too_many' => 'Change at most :max students at a time.',
        'reason' => 'Changed for several students at once',
    ],
    // Decision 97: the list's filters and its export.
    'list' => [
        'filter_unknown' => 'Choose a filter from the list.',
    ],
    'export' => [
        'title' => 'Students :year',
        'attached' => 'Attached',
        'columns' => [
            'admission_no' => 'Admission number', 'name' => 'Name', 'name_local' => 'Name in the regional language', 'section' => 'Class and section',
            'roll_no' => 'Roll number', 'house' => 'House', 'gender' => 'Gender', 'date_of_birth' => 'Date of birth', 'admission_date' => 'Admission date',
            'blood_group' => 'Blood group', 'category' => 'Category', 'community' => 'Community', 'religion' => 'Religion', 'mother_tongue' => 'Mother tongue',
            'aadhaar' => 'Aadhaar', 'apaar_id' => 'APAAR ID', 'pen' => 'PEN', 'state_student_id' => 'State student ID', 'is_rte' => 'RTE',
            'cwsn' => 'Disability', 'address' => 'Address',
        ],
        'genders' => ['male' => 'Boy', 'female' => 'Girl', 'transgender' => 'Transgender'],
        'categories' => ['general' => 'General', 'obc' => 'OBC', 'sc' => 'SC', 'st' => 'ST', 'ews' => 'EWS'],
        'religions' => ['hindu' => 'Hindu', 'muslim' => 'Muslim', 'christian' => 'Christian', 'sikh' => 'Sikh', 'buddhist' => 'Buddhist', 'jain' => 'Jain', 'parsi' => 'Parsi', 'other' => 'Other'],
        'cwsn' => [
            'blindness' => 'Blindness', 'low_vision' => 'Low vision', 'leprosy_cured' => 'Leprosy cured', 'hearing' => 'Hearing impairment', 'locomotor' => 'Locomotor disability',
            'dwarfism' => 'Dwarfism', 'intellectual' => 'Intellectual disability', 'mental_illness' => 'Mental illness', 'autism' => 'Autism spectrum disorder',
            'cerebral_palsy' => 'Cerebral palsy', 'muscular_dystrophy' => 'Muscular dystrophy', 'chronic_neurological' => 'Chronic neurological condition',
            'specific_learning' => 'Specific learning disability', 'multiple_sclerosis' => 'Multiple sclerosis', 'speech_language' => 'Speech and language disability',
            'thalassemia' => 'Thalassemia', 'haemophilia' => 'Haemophilia', 'sickle_cell' => 'Sickle cell disease', 'multiple' => 'Multiple disabilities',
            'acid_attack' => 'Acid attack victim', 'parkinsons' => 'Parkinson\'s disease',
        ],
    ],
    // Decision 96: the full number, where the school keeps it.
    'aadhaar' => [
        'invalid' => 'This is not an Aadhaar number. Check the 12 digits on the card.',
        'not_kept' => 'This school keeps only the last four digits of Aadhaar. Switch on “Full Aadhaar number” in Settings → Modules to keep the whole number.',
    ],
    'enrollment' => [
        'house_unknown' => 'Choose a house from the list.',
        'section_unknown' => 'Choose a section from the list.',
        'section_same' => 'The student is already in this section.',
        'section_other_class' => 'Choose another section of :class in this academic year.',
        'moved_outside' => 'Give a date from :from to :to.',
        'roll_taken' => 'Roll number :roll is already :name\'s in this section.',
        'choice_invalid' => 'Choose one of the subjects of the group “:group” for :class.',
        'batch_unknown' => 'Choose batches from the list.',
        'batch_other_year' => 'Batch :batch is not one of this year\'s open batches.',
        'batch_subject' => ':name does not take :subject, so cannot join :batch.',
        'year_closed' => 'Academic year :year is closed. Its class lists do not change.',
        'not_enrolled' => ':name is not enrolled in this year.',
        'not_in_section' => 'A student in the list is not in this section. Open the section again.',
        'student_unknown' => 'Choose students of this academic year.',
        'no_houses' => 'The school has no houses. Add them on Settings → Classes and rooms.',
        'houses_reason' => 'Houses filled in for the section',
        'roll_reason' => [
            'name' => 'Section numbered by name',
            'girls_first' => 'Section numbered girls first',
            'boys_first' => 'Section numbered boys first',
            'admission_no' => 'Section numbered by admission number',
        ],
    ],
    'batches' => [
        'no_subject' => 'Batch :batch has no subject, so add its students by name.',
        'not_member' => 'That student is not in this batch.',
        'archived' => 'Batch :batch is archived. Bring it back to change its students.',
    ],
    'documents' => [
        'file_invalid' => 'Upload the file again: it was not found or is not a student document.',
        'title_needed' => 'Say what the document is.',
        'reason_needed' => 'Say why the document is removed (at most 300 characters).',
        'removed' => 'This document was removed, so it no longer changes.',
    ],
    // Decision 109: the Admission and Withdrawal Register and the TC register on paper.
    'registers' => [
        'admission_document' => 'Admission and Withdrawal Register',
        'tc_document' => 'TC register',
        // What a register template may print, for Settings → Document templates.
        'fields' => [
            'register' => ['from' => 'Printed from (date)', 'to' => 'Printed to (date)', 'count' => 'How many lines'],
            'entries' => 'The students admitted in the period, by admission number (a list)',
            'tcs' => 'The TCs issued in the period, by number (a list)',
        ],
        // The words printed on a register in English; lang/ta and lang/hi have the same in Tamil and Hindi.
        'words' => [
            'standing' => ['active' => 'Studying', 'withdrawn' => 'Withdrawn', 'struck_off' => 'Struck off the rolls', 'transferred' => 'Transferred with a TC', 'alumni' => 'Passed out', 'cancelled' => 'Admission cancelled'],
            'steps' => [
                'withdrawn' => 'Withdrawn', 'struck_off' => 'Struck off the rolls', 'transferred' => 'Transferred with a TC', 'tc_after_leaving' => 'TC issued after leaving',
                'readmitted' => 'Re-admitted', 'passed_out' => 'Passed out', 'passing_out_undone' => 'Passing out taken back',
            ],
            'fields' => [
                'admission_no' => 'Admission number', 'admission_date' => 'Date of admission', 'admitted_class_id' => 'Class admitted into', 'full_name' => 'Name',
                'name_local' => 'Name in the regional script', 'date_of_birth' => 'Date of birth', 'gender' => 'Gender', 'religion' => 'Religion', 'category' => 'Category',
                'community' => 'Community', 'mother_tongue' => 'Mother tongue', 'nationality' => 'Nationality', 'previous_school' => 'Previous school',
            ],
            'tc_status' => ['issued' => 'Issued', 'cancelled' => 'Cancelled'],
        ],
    ],
];
