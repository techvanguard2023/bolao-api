<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    'waha' => [
        'url' => env('WAHA_URL'),
        'key' => env('WAHA_API_KEY'),
    ],

    'bot' => [
        'token' => env('BOT_TOKEN'),
    ],

    'loterias_caixa' => [
        'url' => env('LOTERIAS_CAIXA_URL', 'https://servicebus2.caixa.gov.br/portaldeloterias/api'),
        // API pública usada quando a Caixa recusa o servidor. Vazio desliga.
        'url_reserva' => env('LOTERIAS_RESERVA_URL', 'https://loteriascaixa-api.herokuapp.com/api'),
    ],

];
