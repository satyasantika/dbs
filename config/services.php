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

    'mailgun' => [
        'domain' => env('MAILGUN_DOMAIN'),
        'secret' => env('MAILGUN_SECRET'),
        'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'),
        'scheme' => 'https',
    ],

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI') ?: '/auth/google/callback',
        'aktif' => (bool) env('GOOGLE_LOGIN_ENABLED', false),
    ],

    'sintesys' => [
        'url' => env('SINTESYS_URL', 'https://api-sintesys.unsil.io/api/akademik/tugas_akhir'),
        'kode_prodi' => env('SINTESYS_KODE_PRODI', '2151'),
        'token' => env('SINTESYS_TOKEN'),
        'timeout' => (int) env('SINTESYS_TIMEOUT', 120),
    ],

    'google_drive' => [
        'key_path' => env('GOOGLE_DRIVE_KEY_PATH'),
        'registrasi_folder_id' => env('GOOGLE_DRIVE_REGISTRASI_FOLDER_ID'),
        'link_for_anyone' => env('GOOGLE_DRIVE_LINK_FOR_ANYONE', true),
    ],

];
