<?php

// Only what differs from Livewire's own config; the rest comes from the package.
return [
    'temporary_file_upload' => [
        // Never the default disk: that one is public, and an upload lands here
        // before it is checked. Use a shared private disk (s3) when the app
        // runs on several servers.
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', 'local'),
        'rules' => null,
        'directory' => null,
        'middleware' => null,
        // The pictures the app accepts (see ImageUpload).
        'preview_mimes' => ['png', 'jpg', 'jpeg', 'webp', 'gif'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],
];
