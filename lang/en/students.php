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
        'aadhaar' => 'Another student of this school already has this Aadhaar number.',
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
];
