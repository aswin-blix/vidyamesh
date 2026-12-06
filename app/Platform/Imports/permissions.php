<?php

/*
| The import and export engine (decision 84). Labels are in lang/{locale}/permissions.php.
| imports.batch.run is needed for every import step, together with the importer's own
| permission. Support staff signed in as someone may import: Vidyamesh staff do the first
| migrations (document 01). data.export.personal: docs/architecture/08, Section 3.
*/

return [
    'imports.batch.run' => ['levels' => ['school']],
    'data.export.personal' => ['levels' => ['school'], 'sensitive' => true, 'impersonation' => false],
];
