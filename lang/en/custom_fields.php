<?php

return [
    'unknown_field' => 'This school has no such field.',
    'field_removed' => ':field has been removed and cannot be changed.',
    'required' => ':field is required.',
    'invalid' => [
        'text' => ':field must be text.',
        'one_line' => ':field must be on one line.',
        'too_long' => ':field must be at most :max characters.',
        'number' => ':field must be a number.',
        'number_range' => ':field must be below one lakh crore, with at most 4 decimal places.',
        'date' => ':field must be a date.',
        'yes_no' => ':field must be yes or no.',
        'choice' => 'Choose :field from the list.',
        'file' => 'The file for :field was not found, or is not yours to attach.',
    ],
    'key_format' => 'The key starts with a small letter and uses only small letters, digits and underscores (at most 40).',
    'key_taken' => 'Another field here, possibly a removed one, already uses this key.',
    'fixed_once_used' => 'Records already hold values for this field, so its key and type cannot change.',
    'option_in_use' => 'Records already hold the choice “:option”, so it cannot be removed.',
    'option_repeated' => 'Two choices have the same value.',
    'options_needed' => 'Add at least one choice.',
    'order_mismatch' => 'The list of fields has changed. Reload the page and try again.',
    'limit' => 'A form can have at most :limit fields. Remove one first.',
];
