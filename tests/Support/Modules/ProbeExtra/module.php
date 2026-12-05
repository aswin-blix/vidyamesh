<?php

// A second test-only module that cannot be on without the first.
return ['key' => 'probe_extra', 'kind' => 'optional', 'requires' => ['probe'], 'works_with' => []];
