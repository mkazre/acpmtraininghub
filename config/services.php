<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'payfast' => [
        'merchant_id' => env('PAYFAST_MERCHANT_ID'),
        'merchant_key' => env('PAYFAST_MERCHANT_KEY'),
        'passphrase' => env('PAYFAST_PASSPHRASE'),
        'sandbox' => env('PAYFAST_SANDBOX', true),
    ],

    'yoco' => [
        'secret_key' => env('YOCO_SECRET_KEY'),
        'webhook_secret' => env('YOCO_WEBHOOK_SECRET'),
    ],

    'paystack' => [
        'secret_key' => env('PAYSTACK_SECRET_KEY'),
    ],

    'privyseal' => [
        'driver' => env('CERTIFICATE_SIGNER', 'local'), // local|privyseal
        'base_url' => env('PRIVYSEAL_BASE_URL'),
        'api_key' => env('PRIVYSEAL_API_KEY'),
    ],

    'glueup' => [
        'base_url' => env('GLUEUP_BASE_URL', 'https://api-services.glueup.com/v2'),
        'portal_url' => env('GLUEUP_PORTAL_URL', 'https://acpm.glueup.com'),
        'renewal_url' => env('GLUEUP_RENEWAL_URL', 'https://acpm.glueup.com/'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
