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

    'vercel_blob' => [
        'token' => env('BLOB_READ_WRITE_TOKEN'),
    ],

    'blacklist' => [
        'api_token' => env('BLACKLIST_API_TOKEN'),
    ],

    'rentspace_media' => [
        'upload_url' => env('RENTSPACE_MEDIA_UPLOAD_URL'),
        'delete_url' => env('RENTSPACE_MEDIA_DELETE_URL'),
        'token' => env('RENTSPACE_MEDIA_TOKEN', env('BLACKLIST_API_TOKEN')),
        'direct_upload' => filter_var(env('RENTSPACE_MEDIA_DIRECT_UPLOAD', false), FILTER_VALIDATE_BOOL),
    ],

];
