<?php

/*
| Approval workflows. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, "Number series, templates, workflows": Principal VE,
| Vice Principal V, School Admin VCED. Workflows are declared by modules, so
| there is nothing to create or delete. Deciding a request needs no permission
| of its own: the step names who may decide it.
*/

return [
    'approvals.workflow.view' => [
        'levels' => ['school'],
    ],
    'approvals.workflow.edit' => [
        'levels' => ['school'],
    ],
];
