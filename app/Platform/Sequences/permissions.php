<?php

/*
| Number series. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, "Number series, templates, workflows": Principal VE,
| Vice Principal V, School Admin VCED. Series are declared by modules and never
| deleted, so there is nothing to create or delete here.
*/

return [
    'sequences.series.view' => [
        'levels' => ['school'],
    ],
    'sequences.series.edit' => [
        'levels' => ['school'],
    ],
];
