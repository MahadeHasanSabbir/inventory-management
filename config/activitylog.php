<?php

use App\Models\Activity;

/*
| spatie/laravel-activitylog: only what differs from the package defaults
| (which are merged in). Entries are written by App\Models\Concerns\RecordsActivity.
*/

return [
    'enabled' => env('ACTIVITYLOG_ENABLED', true),

    // Entries older than this are deleted by the daily model:prune run
    // (App\Models\Activity::prunable).
    'clean_after_days' => 365,

    'activity_model' => Activity::class,

    // Never logged for any model. Secrets are left out per model through
    // their hidden attributes (RecordsActivity).
    'default_except_attributes' => ['created_at', 'updated_at'],
];
