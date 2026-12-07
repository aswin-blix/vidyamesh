<?php

/*
| Books (decision 110), named accounting.* as the matrix's accounting rows. Labels are in lang/{locale}/permissions.php. Document 08, rows
| "Chart of accounts, vouchers, statements" (Accountant VCEX), "Finance reports and books"
| (Principal V), "Period lock, year-end closing" (Accountant C, the Principal approves) and, for
| the organization, "Books of account across entities" (Chairman, Group Admin V).
*/

return [
    'accounting.books.view' => ['levels' => ['school', 'organization']],
    // Setting up an entity's books, its chart of accounts and its fiscal years.
    'accounting.books.manage' => ['levels' => ['school']],
    // Asking to lock a month of the books; the Principal approves (workflow books.period_lock).
    'accounting.period.lock' => ['levels' => ['school']],
];
