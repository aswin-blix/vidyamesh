<?php

/*
| Books (decision 110): each legal entity's books of account: fiscal years and months, the chart
| of accounts and the journal, with the service that posts to it. Core, so that every receipt
| reaches the books from the first day (decision 4) whether or not a school uses the optional
| Accounting module (vouchers, statements, reconciliation, closing; document 05, Section 5).
| It reads School setup's legal entities and bank accounts, as a core module's models may be read.
*/

return [
    'key' => 'books',
    'kind' => 'core',
    'requires' => [],
    'works_with' => [],
];
