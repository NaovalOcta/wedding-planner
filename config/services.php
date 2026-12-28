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

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'guzzle' => [
            'connect_timeout' => 5,
            'timeout' => 10,
            'allow_redirects' => false,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | WhatsApp Cloud API (Meta)
    |--------------------------------------------------------------------------
    |
    | Environment-backed configuration for the development-compatible Meta
    | transports. All values are required for the adapter to become available;
    | missing or invalid configuration fails closed and no message is sent.
    | The version must match a current Graph API release (e.g. "v23.0").
    | The OTP template must declare exactly one body parameter which carries
    | the six digit code; the removal template receives one body parameter
    | with the approved safe reason message.
    | Never commit production credentials. Live delivery requires separate
    | developer authorization.
    */

    'whatsapp' => [
        'version' => env('GUEST_RSVP_META_API_VERSION'),
        'phone_number_id' => env('GUEST_RSVP_META_PHONE_NUMBER_ID'),
        'access_token' => env('GUEST_RSVP_META_ACCESS_TOKEN'),
        'language_code' => env('GUEST_RSVP_META_LANGUAGE_CODE', 'id'),
        'otp_template' => env('GUEST_RSVP_META_OTP_TEMPLATE'),
        'removal_template' => env('GUEST_RSVP_META_REMOVAL_TEMPLATE'),
        'timeout_seconds' => (int) env('GUEST_RSVP_META_TIMEOUT_SECONDS', 10),
    ],

    // Lets an external scheduler run the periodic tasks on hosts without cron.
    'cron' => [
        'secret' => env('CRON_SECRET'),
    ],

    // Optional: keeps a free Supabase project that only stores files from pausing.
    'supabase_keepalive' => [
        'url' => env('SUPABASE_KEEPALIVE_URL'),
        'key' => env('SUPABASE_PUBLISHABLE_KEY'),
    ],

];
