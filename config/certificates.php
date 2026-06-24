<?php

return [
    'disk' => env('CERTIFICATE_STORAGE_DISK', env('FILESYSTEM_DISK', 'local')),

    'path_prefix' => env('CERTIFICATE_STORAGE_PATH_PREFIX', 'certificates'),
];
