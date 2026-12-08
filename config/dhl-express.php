<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Connections
    |--------------------------------------------------------------------------
    |
    | Every connection is one set of MyDHL API credentials (API key and
    | secret, sent with HTTP Basic authentication) issued by DHL Express
    | together with the DHL Express customer account number. "sandbox"
    | switches to the test environment (express.api.dhl.com/mydhlapi/test),
    | which allows 500 calls a day per set of credentials.
    |
    | Use DhlExpress::connection('name') for another account and
    | DhlExpress::using([...]) for credentials stored at runtime. Options
    | outside "connections" are shared and can be overridden per connection.
    |
    */

    'default' => env('DHL_EXPRESS_CONNECTION', 'default'),

    'connections' => [

        'default' => [
            'username' => env('DHL_EXPRESS_USERNAME'),
            'password' => env('DHL_EXPRESS_PASSWORD'),
            'account_number' => env('DHL_EXPRESS_ACCOUNT_NUMBER'),
            'sandbox' => env('DHL_EXPRESS_SANDBOX', false),

            // Default shipper printed on labels and used for pickups.
            'shipper' => [
                'name' => env('DHL_EXPRESS_SHIPPER_NAME'),
                'company' => env('DHL_EXPRESS_SHIPPER_COMPANY'),
                'phone' => env('DHL_EXPRESS_SHIPPER_PHONE'),
                'email' => env('DHL_EXPRESS_SHIPPER_EMAIL'),
                'address' => env('DHL_EXPRESS_SHIPPER_ADDRESS'),
                'city' => env('DHL_EXPRESS_SHIPPER_CITY'),
                'postal_code' => env('DHL_EXPRESS_SHIPPER_POSTAL_CODE'),
                'country_code' => env('DHL_EXPRESS_SHIPPER_COUNTRY', 'PL'),
                'vat_number' => env('DHL_EXPRESS_SHIPPER_VAT'),
                'eori' => env('DHL_EXPRESS_SHIPPER_EORI'),
            ],
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Shipments
    |--------------------------------------------------------------------------
    |
    | "units": metric (kg, cm) or imperial (lb, in). "label_format": pdf,
    | zpl, epl or lp2; "label_template" selects the DHL label template
    | (ECOM26_84_001 by default on the DHL side). "timezone" is used for the
    | planned shipping time and for checkpoints without a GMT offset.
    | "language" (three letters) is sent with tracking calls.
    |
    */

    'units' => env('DHL_EXPRESS_UNITS', 'metric'),

    'label_format' => env('DHL_EXPRESS_LABEL_FORMAT', 'pdf'),

    'label_template' => env('DHL_EXPRESS_LABEL_TEMPLATE'),

    'timezone' => env('DHL_EXPRESS_TIMEZONE', 'Europe/Warsaw'),

    'language' => env('DHL_EXPRESS_LANGUAGE', 'eng'),

    /*
    |--------------------------------------------------------------------------
    | Transport
    |--------------------------------------------------------------------------
    |
    | "api_version" is sent in the x-version header. Read-only calls
    | (rates, products, tracking, proof of delivery, address validation,
    | reference data) are retried on connection errors, HTTP 429 and 5xx
    | with an exponential delay: "attempts" is the total number of tries
    | (1 disables retrying), "sleep" the first delay in milliseconds.
    | Shipments and pickups are never retried.
    |
    | Set a log channel to record the method, URL, status and duration of
    | every request. Bodies, headers and credentials are never logged.
    |
    */

    'api_version' => env('DHL_EXPRESS_API_VERSION', '3.4.1'),

    'timeout' => (int) env('DHL_EXPRESS_TIMEOUT', 30),

    'retry' => [
        'attempts' => (int) env('DHL_EXPRESS_RETRY_ATTEMPTS', 3),
        'sleep' => (int) env('DHL_EXPRESS_RETRY_SLEEP', 200),
    ],

    'log' => [
        'channel' => env('DHL_EXPRESS_LOG_CHANNEL'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Status tracking
    |--------------------------------------------------------------------------
    |
    | "php artisan dhl-express:track" tracks the given numbers (up to 200
    | per request), or the numbers returned by the resolver when none are
    | given, and dispatches ShipmentStatusChanged when a status differs
    | from the last one seen. The resolver is an invokable class resolved
    | from the container that returns an iterable of tracking numbers, for
    | example the shipments of undelivered orders. The last status of every
    | number is kept in the given cache store for "ttl" seconds (30 days).
    |
    */

    'tracking' => [
        'resolver' => env('DHL_EXPRESS_TRACKING_RESOLVER'),
        'cache_store' => env('DHL_EXPRESS_TRACKING_CACHE_STORE'),
        'ttl' => (int) env('DHL_EXPRESS_TRACKING_TTL', 60 * 60 * 24 * 30),
    ],

];
