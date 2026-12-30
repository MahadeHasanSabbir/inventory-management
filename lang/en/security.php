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

    'blocked_ips' => [
        'title' => 'Blocked addresses',
        'title_singular' => 'blocked address',
        'block' => 'Block address',
        'blocked' => 'The address is blocked.',
        'unblock' => 'Unblock',
        'unblock_heading' => 'Unblock :address?',
        'unblocked' => 'The address can get in again.',
        'automatic' => 'Automatic',
        'ended' => 'Ended',
        'active_only' => 'Blocked now',
        'refused' => 'Access from your network is blocked for now. Try again later, or contact support.',

        'fields' => [
            'address' => 'IP address',
            'reason' => 'Reason',
            'duration' => 'For how long',
            'until' => 'Ends',
            'note' => 'Note',
            'by' => 'Blocked by',
            'since' => 'Blocked on',
        ],

        'help' => [
            'address' => 'One address, or a range such as 203.0.113.0/24. Everyone using it is shut out, signed in or not.',
        ],

        'durations' => [
            'hour' => '1 hour',
            'day' => '1 day',
            'week' => '7 days',
            'month' => '30 days',
            'forever' => 'Until unblocked',
        ],

        'reasons' => [
            'manual' => 'Blocked by an admin',
            'login' => 'Failed sign-ins',
            'api' => 'Invalid API tokens',
            'probe' => 'Vulnerability scan',
        ],

        'errors' => [
            'invalid' => 'Enter an IP address or a range such as 203.0.113.0/24.',
            'too_wide' => 'This range is too wide. Use /:bits or narrower.',
            'own' => 'This is your own address: you would lock yourself out.',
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
