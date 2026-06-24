<?php

return [
    'invitation_base_domain' => env('FLEXEE_INVITATION_BASE_DOMAIN', 'flexee.test'),
    'invitation_scheme' => env('FLEXEE_INVITATION_SCHEME', 'http'),
    'invitation_landing_rate_limit_per_hour' => env('FLEXEE_INVITATION_LANDING_RATE_LIMIT_PER_HOUR', 100),
    'invitation_registration_rate_limit_per_hour' => env('FLEXEE_INVITATION_REGISTRATION_RATE_LIMIT_PER_HOUR', 100),

    'product_hosts' => [
        'cf.flexee.org' => [
            'code' => 'CF',
            'subdomain' => 'cf',
            'admin' => false,
        ],
        'scm.flexee.org' => [
            'code' => 'SCM',
            'subdomain' => 'scm',
            'admin' => false,
        ],
        'admin.flexee.org' => [
            'code' => 'ADMIN',
            'subdomain' => 'admin',
            'admin' => true,
        ],
        'cf.flexee.test' => [
            'code' => 'CF',
            'subdomain' => 'cf',
            'admin' => false,
        ],
        'scm.flexee.test' => [
            'code' => 'SCM',
            'subdomain' => 'scm',
            'admin' => false,
        ],
        'admin.flexee.test' => [
            'code' => 'ADMIN',
            'subdomain' => 'admin',
            'admin' => true,
        ],
    ],

    'managed_domains' => [
        'flexee.org',
        'flexee.test',
    ],
];


