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
    'supabase' => [
        'recovery_link_minutes' => max(1, (int) env('SUPABASE_RECOVERY_LINK_MINUTES', 60)),
        'local_mailbox_url' => env('SUPABASE_LOCAL_MAILBOX_URL'),
        'password_reset_url' => env('SUPABASE_PASSWORD_RESET_URL', rtrim(env('RENDER_EXTERNAL_URL', env('APP_URL', 'http://localhost')), '/').'/restablecer-contrasena'),
        'mfa_phone_enabled' => env('SUPABASE_MFA_PHONE_ENABLED', false),
        'url' => env('SUPABASE_URL'),
        'key' => env('SUPABASE_PUBLISHABLE_KEY'),
    ],
    'payment_simulation' => ['enabled' => env('PAYMENT_SIMULATION_ENABLED', true)],
    'student_pin' => [
        // Si no se configura, se usa APP_KEY, que debe permanecer estable.
        'pepper' => env('STUDENT_PIN_PEPPER'),
    ],

];
