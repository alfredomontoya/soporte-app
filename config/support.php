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

    /*
     | Local artwork used by the public hero carousel. Services can still
     | override these defaults through their own image_path column.
     */
    'hero_services' => [
        'Mantenimiento de laptop' => '/images/services/laptop-maintenance.svg',
        'Limpieza interna de PC' => '/images/services/pc-cleaning.svg',
        'Configuracion de impresora' => '/images/services/printer-setup.svg',
    ],

    'pricing' => [
        'rate_per_km' => env('TRANSPORT_RATE_PER_KM', 5),
        'minimum_transport' => env('TRANSPORT_MINIMUM', 20),
        'home_visit_charge' => env('HOME_VISIT_CHARGE', 30),
        'max_distance_km' => env('MAX_DISTANCE_KM', 100),
        'billable_trips' => env('BILLABLE_TRIPS', 2),
        'pickup_return_included' => env('PICKUP_RETURN_INCLUDED', true),
        'quotation_validity_days' => env('QUOTATION_VALIDITY_DAYS', 15),
        'branch_latitude' => env('BRANCH_LATITUDE', -17.7833),
        'branch_longitude' => env('BRANCH_LONGITUDE', -63.1821),
        // Taxes remain disabled until the fiscal regime is confirmed by the business.
        'tax_rate' => env('TAX_RATE', 0),
        'discount_percent' => env('DISCOUNT_PERCENT', 0),
        'discount_fixed' => env('DISCOUNT_FIXED', 0),
        // Global ceiling for every accumulated discount (promotions, coupons and manual).
        'discount_max_percent' => env('DISCOUNT_MAX_PERCENT', 100),
        'discount_max_amount' => env('DISCOUNT_MAX_AMOUNT', 0),
    ],

    /*
    |--------------------------------------------------------------------------
    | Scheduling
    |--------------------------------------------------------------------------
    |
    | Visits are booked in fixed slots. The slot length is used to detect
    | overlapping assignments for the same technician.
    */
    'scheduling' => [
        'slot_minutes' => env('SCHEDULING_SLOT_MINUTES', 60),
        'max_daily_visits' => env('SCHEDULING_MAX_DAILY_VISITS', 0),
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
            'app_secret' => env('WHATSAPP_APP_SECRET'),
            'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
            'graph_version' => env('WHATSAPP_GRAPH_VERSION', 'v21.0'),
        ],
        'messenger' => [
            'driver' => env('MESSENGER_DRIVER', 'simulator'),
            'token' => env('MESSENGER_TOKEN'),
            'verify_token' => env('MESSENGER_VERIFY_TOKEN'),
            'app_secret' => env('MESSENGER_APP_SECRET'),
            'page_id' => env('MESSENGER_PAGE_ID'),
            'graph_version' => env('MESSENGER_GRAPH_VERSION', 'v21.0'),
        ],
        'maps' => [
            'driver' => env('MAPS_DRIVER', 'simulator'),
            'osrm_url' => env('OSRM_URL', 'http://router.project-osrm.org'),
            'simulated_distance_km' => env('MAPS_SIMULATED_DISTANCE_KM', 12),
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
        'timeout' => env('BACKUP_TIMEOUT', 600),
    ],
];
