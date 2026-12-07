<?php

/*
| Parts of Students a school switches by itself in Settings → Modules (decisions 80, 96).
| Labels are under plans.features.<key> in en.js, ta.js and hi.js.
*/

return [
    // The full Aadhaar number, encrypted and seen whole only by those who may, each look logged.
    // Without it only the last four digits are kept (SPEC, Compliance). In every plan; the school chooses.
    'full_aadhaar' => ['kind' => 'flag', 'default' => true, 'school' => true],
];
