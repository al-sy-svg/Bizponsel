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

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API (OTP) — doc51 P1-1
    |--------------------------------------------------------------------------
    | Isi kredensial di `.env` produksi. Template harus sudah disetujui Meta
    | (kategori utility, bahasa id) dengan dua variabel: {{1}} kode, {{2}} TTL.
    */
    'whatsapp' => [
        'base_url'        => env('WHATSAPP_BASE_URL', 'https://graph.facebook.com'),
        'api_version'     => env('WHATSAPP_API_VERSION', 'v21.0'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        'token'           => env('WHATSAPP_TOKEN'),
        'template'        => env('WHATSAPP_OTP_TEMPLATE', 'otp_bizponsel'),
        'language'        => env('WHATSAPP_OTP_LANGUAGE', 'id'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
