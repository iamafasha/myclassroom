<?php

return [

    /*
    | The gateway new checkouts go through. Payments already started keep the gateway
    | they were made with, so switching this never strands a payment in flight.
    */
    'default' => env('PAYMENT_PROVIDER', 'flutterwave'),

    /*
    | Currency a class is priced in when its owner doesn't pick one.
    */
    'currency' => env('PAYMENT_CURRENCY', 'USD'),

    /*
    | Currencies a class owner may price in. Must be ones the active gateway accepts.
    */
    'currencies' => array_map('trim', explode(',', env('PAYMENT_CURRENCIES', 'USD,KES,UGX,TZS,RWF,NGN,GHS,ZAR'))),

    /*
    | Every gateway the app knows. To add one, implement App\Payments\PaymentGateway
    | and list it here with its settings.
    */
    'gateways' => [
        'flutterwave' => [
            'class' => App\Payments\Gateways\FlutterwaveGateway::class,
            'secret_key' => env('FLUTTERWAVE_SECRET_KEY'),
            // Not used by the hosted checkout; kept for an inline (client-side) checkout later.
            'public_key' => env('FLUTTERWAVE_PUBLIC_KEY'),
            // Set the same value as "Secret hash" in the Flutterwave dashboard's webhook settings.
            'webhook_hash' => env('FLUTTERWAVE_WEBHOOK_HASH'),
            'base_url' => env('FLUTTERWAVE_BASE_URL', 'https://api.flutterwave.com/v3'),
        ],
    ],

];
