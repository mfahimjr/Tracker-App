<?php

use App\Support\NullScanner;

// tracker-2-phase4-directories. Files live on a private disk and are only served through the API.
return [
    // The private disk. Pointing this at an S3 compatible disk needs no code change.
    'disk' => env('DIRECTORIES_DISK', 'local'),

    // Requirement 3.3. The web server (php.ini upload_max_filesize and post_max_size) must allow this too.
    'max_size_kb' => (int) env('DIRECTORIES_MAX_SIZE_KB', 25 * 1024),
    'max_batch' => (int) env('DIRECTORIES_MAX_BATCH', 20),

    // Requirement 4.3 and 10.4.
    'versions_keep' => 20,
    'trash_days' => 30,

    // Requirement 1.4: nesting depth of folders, the root counting as level 1.
    'max_depth' => 10,

    // Requirement 3.7: a class implementing App\Support\FileScanner. The default accepts everything.
    'scanner' => env('DIRECTORIES_SCANNER', NullScanner::class),

    // Allow list (requirement 3.3). `mime` is stored and served, so the Content-Type never comes from the
    // client. `sniff` lists the types content detection may report for a genuine file of that extension.
    'allowed' => [
        'pdf' => ['mime' => 'application/pdf', 'sniff' => ['application/pdf']],
        'png' => ['mime' => 'image/png', 'sniff' => ['image/png']],
        'jpg' => ['mime' => 'image/jpeg', 'sniff' => ['image/jpeg']],
        'jpeg' => ['mime' => 'image/jpeg', 'sniff' => ['image/jpeg']],
        'webp' => ['mime' => 'image/webp', 'sniff' => ['image/webp']],
        'gif' => ['mime' => 'image/gif', 'sniff' => ['image/gif']],
        'txt' => ['mime' => 'text/plain', 'sniff' => ['text/plain']],
        'md' => ['mime' => 'text/markdown', 'sniff' => ['text/plain', 'text/markdown', 'text/x-markdown']],
        'csv' => ['mime' => 'text/csv', 'sniff' => ['text/csv', 'application/csv', 'text/plain']],
        'docx' => ['mime' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'sniff' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip'], 'ooxml' => 'word/'],
        'xlsx' => ['mime' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'sniff' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'], 'ooxml' => 'xl/'],
        'pptx' => ['mime' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            'sniff' => ['application/vnd.openxmlformats-officedocument.presentationml.presentation', 'application/zip'], 'ooxml' => 'ppt/'],
        'zip' => ['mime' => 'application/zip', 'sniff' => ['application/zip']],
    ],

    // Requirement 8.2: the types shown inline by the preview endpoint. Everything else is a download.
    'inline' => ['image/png', 'image/jpeg', 'image/webp', 'image/gif', 'application/pdf', 'text/plain', 'text/markdown', 'text/csv'],

    // Requirement 7.1: filter groups for `type`.
    'type_groups' => [
        'image' => ['image/png', 'image/jpeg', 'image/webp', 'image/gif'],
        'pdf' => ['application/pdf'],
        'text' => ['text/plain', 'text/markdown', 'text/csv'],
        'office' => [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        ],
        'archive' => ['application/zip'],
    ],
];
