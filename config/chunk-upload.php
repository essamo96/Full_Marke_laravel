<?php

/**
 * @see https://github.com/pionl/laravel-chunk-upload
 *
 * Stale parts are pruned by `library:prune-chunks` (resource_library.upload.stale_chunk_hours),
 * which also removes the empty directories the package leaves; the package's own hourly
 * `uploads:clear` is switched off so the two never disagree on the age limit.
 */
return [
    'storage' => [
        // storage/app/private/chunks on the "local" disk
        'chunks' => 'chunks',
        'disk' => 'local',
    ],
    'clear' => [
        // used only when `php artisan uploads:clear` is run by hand
        'timestamp' => '-24 HOURS',
        'schedule' => [
            'enabled' => false,
            'cron' => '25 * * * *',
        ],
    ],
    'chunk' => [
        'name' => [
            'use' => [
                // the parts of one upload belong to one login session; the uploader sends its cookie
                'session' => true,
                'browser' => false,
            ],
        ],
    ],
    'handlers' => [
        'custom' => [],
        'override' => [],
    ],
];
