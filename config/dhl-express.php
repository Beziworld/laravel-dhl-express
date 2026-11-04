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
    | "api_version" is sent in the x-version header. Read-only calls are
    | retried "retries" times on connection errors and HTTP 5xx, waiting
    | "retry_delay" milliseconds; shipments and pickups are never retried.
    |
    */

    'api_version' => env('DHL_EXPRESS_API_VERSION', '3.4.1'),

    'timeout' => (int) env('DHL_EXPRESS_TIMEOUT', 30),

    'retries' => (int) env('DHL_EXPRESS_RETRIES', 2),

    'retry_delay' => (int) env('DHL_EXPRESS_RETRY_DELAY', 500),

];
