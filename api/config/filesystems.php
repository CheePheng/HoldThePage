<?php

return [
    'default' => 'local',
    // Without "throw", a file that can't be written is only a "false" that somebody has to look at.
    'disks' => ['local' => ['driver' => 'local', 'root' => storage_path('app/private'), 'serve' => false, 'throw' => true]],
];
