<?php

return [
    'directory' => env('RESORT_BACKUP_DIRECTORY', storage_path('app/backups')),
    'password' => env('RESORT_BACKUP_PASSWORD', env('APP_KEY')),
    'mirror_directory' => env('RESORT_BACKUP_MIRROR_DIRECTORY'),
    'mirror_independent' => (bool) env('RESORT_BACKUP_MIRROR_INDEPENDENT', false),
    'maximum_age_hours' => 26,
];
