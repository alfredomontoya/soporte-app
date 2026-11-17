<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Business defaults
    |--------------------------------------------------------------------------
    |
    | Amounts are stored as decimal strings in the database. The currency is
    | copied into every quotation so historical totals keep their meaning.
    */
    'currency' => env('SUPPORT_CURRENCY', 'BOB'),
    'locale' => env('SUPPORT_LOCALE', 'es'),

    'pricing' => [
        'rate_per_km' => env('TRANSPORT_RATE_PER_KM', 5),
        'minimum_transport' => env('TRANSPORT_MINIMUM', 20),
        'home_visit_charge' => env('HOME_VISIT_CHARGE', 30),
        'max_distance_km' => env('MAX_DISTANCE_KM', 100),
        'billable_trips' => env('BILLABLE_TRIPS', 2),
        'quotation_validity_days' => env('QUOTATION_VALIDITY_DAYS', 15),
    ],

    /*
    |--------------------------------------------------------------------------
    | External integrations
    |--------------------------------------------------------------------------
    |
    | "simulator" drivers keep every module testable without credentials.
    | Replace them with real drivers only when the tokens are configured.
    */
    'integrations' => [
        'whatsapp' => [
            'driver' => env('WHATSAPP_DRIVER', 'simulator'),
            'token' => env('WHATSAPP_TOKEN'),
            'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        ],
        'messenger' => [
            'driver' => env('MESSENGER_DRIVER', 'simulator'),
            'token' => env('MESSENGER_TOKEN'),
            'verify_token' => env('MESSENGER_VERIFY_TOKEN'),
            'page_id' => env('MESSENGER_PAGE_ID'),
        ],
        'maps' => [
            'driver' => env('MAPS_DRIVER', 'simulator'),
            'osrm_url' => env('OSRM_URL', 'http://router.project-osrm.org'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Backups
    |--------------------------------------------------------------------------
    |
    | The MySQL binaries are not on the system PATH. Absolute paths are read
    | from the environment and passed to Symfony Process as argument arrays.
    */
    'backup' => [
        'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH', ''),
        'mysql_path' => env('BACKUP_MYSQL_PATH', ''),
        'disk' => env('BACKUP_DISK', 'local'),
        'directory' => env('BACKUP_DIRECTORY', 'backups'),
        'retention_days' => env('BACKUP_RETENTION_DAYS', 30),
    ],
];
