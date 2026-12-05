<?php

/*
| Document templates. Labels are in lang/{locale}/permissions.php.
| docs/architecture/08, "Number series, templates, workflows": Principal VE, Vice Principal V,
| School Admin VCED. Document types are declared by modules; a school changes only its layout.
| Seeing and issuing documents use each type's own permissions, from its module.
*/

return [
    'documents.template.view' => ['levels' => ['school']],
    'documents.template.edit' => ['levels' => ['school']],
];
