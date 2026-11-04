<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Default connection
    |--------------------------------------------------------------------------
    |
    | Connection used by the facade and by the injected client. Define more
    | accounts under "connections"; their options override the shared ones
    | below.
    |
    */

    'default' => env('GEIS_CONNECTION', 'default'),

    /*
    |--------------------------------------------------------------------------
    | Credentials and instance
    |--------------------------------------------------------------------------
    |
    | Customer code and password issued by the Geis business manager. The
    | country selects the instance: pl (gservice.geis.pl), cz or sk. The
    | sandbox uses the test host (gservicetest.geis.pl), which has its own
    | credentials. Language is sent as Accept-Language (pl-PL, cs-CZ, en-GB,
    | sk-SK); the instance language is used when empty. Read requests are
    | retried "read_retries" times on connection errors and HTTP 502/503/504.
    |
    */

    'customer_code' => env('GEIS_CUSTOMER_CODE'),

    'password' => env('GEIS_PASSWORD'),

    'country' => env('GEIS_COUNTRY', 'pl'),

    'sandbox' => (bool) env('GEIS_SANDBOX', false),

    'language' => env('GEIS_LANGUAGE'),

    'timeout' => (int) env('GEIS_TIMEOUT', 30),

    'read_retries' => (int) env('GEIS_READ_RETRIES', 2),

    /*
    |--------------------------------------------------------------------------
    | Labels
    |--------------------------------------------------------------------------
    |
    | Format: PDF, PDFO, ZPL, EPL or BMP. Position (first label on the sheet)
    | is used for PDF, resolution (200 or 300 dpi) for ZPL and EPL.
    |
    */

    'label' => [
        'format' => env('GEIS_LABEL_FORMAT', 'PDF'),
        'position' => (int) env('GEIS_LABEL_POSITION', 1),
        'resolution' => (int) env('GEIS_LABEL_RESOLUTION', 200),
    ],

    /*
    |--------------------------------------------------------------------------
    | Sender
    |--------------------------------------------------------------------------
    |
    | Default collection address of orders and the sender used for routing
    | lookups. Expeditions are always sent from the address of the customer
    | account. The contact is sent as SenderContact.
    |
    */

    'sender' => [
        'name' => env('GEIS_SENDER_NAME'),
        'street' => env('GEIS_SENDER_STREET'),
        'city' => env('GEIS_SENDER_CITY'),
        'zip_code' => env('GEIS_SENDER_ZIP_CODE'),
        'country' => env('GEIS_SENDER_COUNTRY', 'PL'),
        'contact' => [
            'name' => env('GEIS_SENDER_CONTACT_NAME'),
            'phone' => env('GEIS_SENDER_CONTACT_PHONE'),
            'email' => env('GEIS_SENDER_CONTACT_EMAIL'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Additional accounts, for example a second company or the Czech instance:
    |
    | 'cz' => [
    |     'customer_code' => env('GEIS_CZ_CUSTOMER_CODE'),
    |     'password' => env('GEIS_CZ_PASSWORD'),
    |     'country' => 'cz',
    | ],
    |
    */

    'connections' => [
        'default' => [],
    ],

];
