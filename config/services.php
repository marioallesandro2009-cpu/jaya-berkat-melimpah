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

    /*
    | Drafts of translations in the admin ("Buat draf terjemahan"). Driver: deepl,
    | google or anthropic (Claude); empty = the buttons explain how to switch it on. TRANSLATION_API_URL is optional
    | (e.g. a DeepL Pro endpoint or a proxy).
    */
    'translation' => [
        'driver' => env('TRANSLATION_DRIVER'),
        'key' => env('TRANSLATION_API_KEY'),
        'url' => env('TRANSLATION_API_URL'),
        // anthropic only: the Claude model (default claude-haiku-4-5-20251001, fast and inexpensive)
        'model' => env('TRANSLATION_MODEL'),
    ],

    /*
    | The lead history in a Google Sheet (Apps Script web app, see docs/google-sheet-leads.md). Empty webhook = off.
    | view_url is the address of the sheet, for the "Open Google Sheet" button in the email (docs.google.com only).
    */
    'google_sheets' => [
        'webhook_url' => env('GOOGLE_SHEETS_WEBHOOK_URL'),
        'secret' => env('GOOGLE_SHEETS_SECRET'),
        'view_url' => env('GOOGLE_SHEETS_VIEW_URL'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
