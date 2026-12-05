<?php

/*
| Module switches (decision 80).
*/

return [
    'off' => 'This module is switched off for this school.',
    'refused' => [
        'not_in_plan' => 'The school\'s plan does not include this module.',
        'not_built' => 'This module is not available yet.',
        'needs' => 'Switch on the modules it needs first.',
        'needed_by' => 'Switch off the modules that need it first.',
        'blocked' => 'Finish or cancel the work listed first.',
    ],
    'findings' => [
        'approvals_waiting' => '{1} :count approval request is still waiting. Decide or withdraw it first.|[2,*] :count approval requests are still waiting. Decide or withdraw them first.',
    ],
];
