<?php

/*
| Guardians (decision 94). Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, Sections 5 and 6, rows "Guardians": the roles that see every guardian get
| `view`; roles limited to their class group, section or subjects get it with staff allocation
| (Phase 2 M3), and the office and operations roles with their own modules. Ending a link is the
| matrix's D, the School Admin's alone.
*/

return [
    'guardians.profile.view' => ['levels' => ['school']],
    'guardians.profile.create' => ['levels' => ['school']],
    'guardians.profile.edit' => ['levels' => ['school']],
    'guardians.link.end' => ['levels' => ['school']],
    // Decision 103: the guardians of the class teacher's own sections (document 08, "V sec").
    'guardians.own.view' => ['levels' => ['school']],
];
