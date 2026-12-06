<?php

return [
    'company' => 'Company',
    'companies' => 'Companies',
    'register' => 'Create your company',
    'profile' => 'Company settings',
    'suspend' => 'Suspend',
    'unsuspend' => 'Reactivate',

    'sections' => [
        'details' => 'Details',
        'regional' => 'Region and language',
        'security' => 'Security',
    ],

    'fields' => [
        'name' => 'Company name',
        'slug' => 'URL slug',
        'country' => 'Country',
        'base_currency' => 'Base currency',
        'timezone' => 'Timezone',
        'default_locale' => 'Default language',
        'logo' => 'Logo',
        'email' => 'Email',
        'phone' => 'Phone',
        'address' => 'Address',
        'tax_number' => 'Tax / VAT number',
        'billing_gateway' => 'Billing gateway',
        'members' => 'Members',
        'active' => 'Active',
        'created_at' => 'Created',
        'suspended_at' => 'Suspended',
        'require_mfa_for_admins' => 'Require two-factor authentication for owners and admins',
    ],

    'help' => [
        'base_currency' => 'Reports and stock values use this currency. It cannot be changed later.',
        'billing_gateway' => 'SSLCommerz for Bangladeshi companies billed in BDT, Stripe for everyone else.',
        'require_mfa_for_admins' => 'Owners and admins without an authenticator app or email codes are asked to set one up before continuing.',
    ],
];
