<?php

/* The import and export engine (decision 84). */

return [
    'file_not_yours' => 'Upload the file for this import again.',
    'file_unreadable' => 'This file cannot be read. Save it as .xlsx or .csv and upload it again.',
    'file_empty' => 'This file has no header row. Put the column names in the first row.',
    'too_many_rows' => 'A file can have at most :max rows. Split it into smaller files.',
    'mapping_unknown' => 'The mapping names a header or column that is not part of this import.',
    'mapping_twice' => ':column is chosen for two headers. Choose it for one only.',
    'mapping_required' => 'Choose a header for each required column: :columns.',
    'wrong_step' => 'This import has moved on. Reload the page to see where it stands.',
    'confirm_totals' => 'Check the totals and confirm them before importing.',
    'nothing_to_import' => 'No row can be imported. Fix the errors and upload the file again.',
    'row_failed' => 'This row could not be saved. Try it again in a new file.',
    'in_use' => 'This import cannot be undone: records from rows :rows have been used since.',
    'module_off' => 'The module of this import is switched off.',
    'step_failed' => 'This import stopped unexpectedly. Start it again with the same file.',
    'export_too_large' => 'An export can have at most :max rows. Narrow the list with the filters first.',

    'value' => [
        'required' => 'This is required.',
        'too_long' => 'At most :max characters.',
        'integer' => 'Enter a whole number.',
        'decimal' => 'Enter an amount, such as 12500 or 12500.50.',
        'decimal_places' => 'An amount has at most two decimal places.',
        'date' => 'Enter a date as DD/MM/YYYY.',
        'mobile' => 'Enter a ten-digit mobile number.',
        'email' => 'Enter a valid email address.',
        'yes_no' => 'Enter Yes or No.',
        'choice' => 'Choose one of: :choices.',
        'not_found' => 'Nothing matches ":value".',
    ],

    'types' => [
        'text' => 'Text',
        'integer' => 'A whole number',
        'decimal' => 'An amount, up to two decimal places',
        'date' => 'A date, DD/MM/YYYY',
        'mobile' => 'A ten-digit mobile number',
        'email' => 'An email address',
        'yes_no' => 'Yes or No',
        'choice' => 'One of',
        'lookup' => 'The name as the school has it',
    ],

    'template' => [
        'data_sheet' => 'Data',
        'help_sheet' => 'Columns',
        'column' => 'Column',
        'required' => 'Required',
        'what' => 'What to enter',
        'example' => 'Example',
        'yes' => 'Yes',
        'no' => 'No',
    ],

    'error_file' => [
        'sheet' => 'Rows to fix',
        'row' => 'Row in your file',
        'fix' => 'What to fix',
    ],
];
