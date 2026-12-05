<?php

// The audit log's permissions, declared here so that the test module owns something real
// people hold: the audit log then stands in for a module's screen.
return [
    'audit.log.view' => ['levels' => ['platform', 'organization', 'school']],
];
