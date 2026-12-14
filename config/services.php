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

    'mediamtx' => [
        // API internal (dipanggil server) vs HLS publik (dimuat browser hls.js).
        'api_url' => env('MEDIAMTX_API_URL'),
        'hls_url' => env('MEDIAMTX_HLS_URL'),
    ],

    'poppler' => [
        'pdftoppm' => env('PDFTOPPM_BINARY', 'pdftoppm'),
        'pdfinfo' => env('PDFINFO_BINARY', 'pdfinfo'),
        'pdftotext' => env('PDFTOTEXT_BINARY', 'pdftotext'),
        'pdfseparate' => env('PDFSEPARATE_BINARY', 'pdfseparate'),
        'pdfunite' => env('PDFUNITE_BINARY', 'pdfunite'),
        'max_pages' => 200,
    ],

    'libreoffice' => [
        // Fallback engine DOCX→PDF saat MS Word COM tidak tersedia (Linux).
        'binary' => env('SOFFICE_BINARY', 'soffice'),
    ],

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

    'recaptcha' => [
        'enabled' => env('RECAPTCHA_ENABLED', false),
        'site_key' => env('RECAPTCHA_SITE_KEY'),
        'secret_key' => env('RECAPTCHA_SECRET_KEY'),
    ],

    'sso' => [
        'enabled' => env('IS_USING_SSO', false),
        'client_id' => env('SSO_CLIENT_ID'),
        'client_secret' => env('SSO_CLIENT_SECRET'),
        'base_url' => env('SSO_BASE_URL', 'http://localhost:8111'),
        'redirect_uri' => env('SSO_REDIRECT_URI', 'http://localhost:8999/auth/callback'),
        'api_secret' => env('SSO_API_SECRET'),
        'verify_ssl' => env('SSO_VERIFY_SSL', true),
    ],

    'google' => [
        'enabled' => env('GOOGLE_AUTH_ENABLED', false),
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
    ],

];
