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
];
