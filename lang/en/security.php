<?php

return [
    'login_events' => [
        'title' => 'Sign-in log',
        'title_singular' => 'sign-in event',

        'fields' => [
            'when' => 'When',
            'event' => 'Event',
            'email' => 'Email',
            'ip' => 'IP address',
            'device' => 'Device',
        ],

        'types' => [
            'login' => 'Signed in',
            'failed' => 'Failed',
            'logout' => 'Signed out',
            'lockout' => 'Locked out',
        ],
    ],

    'sessions' => [
        'title' => 'Browser sessions',
        'description' => 'Where you are signed in. If you don\'t recognise a device, sign out of the others and change your password.',
        'device' => ':browser on :platform',
        'unknown_device' => 'Unknown device',
        'this_device' => 'This device',
        'last_active' => 'Last active :time',
        'logout_others' => 'Sign out other browsers',
        'logout_others_help' => 'Enter your password to sign out of every other browser and device.',
        'password' => 'Current password',
        'logged_out' => 'Other browsers have been signed out.',
    ],
];
