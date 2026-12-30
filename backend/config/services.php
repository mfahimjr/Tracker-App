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

    // Phase 3 integrations. Each starts in a demo or simulator mode and only goes live when
    // configured: missing credentials never switch anything to live (master prompt section 20).

    // Bank Negara Malaysia exchange rates. No token is needed; demo mode uses labelled fixed rates.
    'bnm' => [
        'mode' => env('BNM_MODE', 'demo'), // demo | live
        'base_url' => env('BNM_BASE_URL', 'https://api.bnm.gov.my/public'),
        'timeout' => 10,
    ],

    // OpenDOSM / data.gov.my reference figures (consumer price index). Reference only, never expenses.
    'dosm' => [
        'mode' => env('DOSM_MODE', 'demo'), // demo | live
        'base_url' => env('DOSM_BASE_URL', 'https://api.data.gov.my'),
        'timeout' => 10,
    ],

    // Billplz payment links. "simulator" needs no account; "sandbox" and "live" need the keys below.
    'billplz' => [
        'mode' => env('BILLPLZ_MODE', 'simulator'), // simulator | sandbox | live
        'api_key' => env('BILLPLZ_API_KEY'),
        'collection_id' => env('BILLPLZ_COLLECTION_ID'),
        'x_signature_key' => env('BILLPLZ_X_SIGNATURE_KEY'),
        'sandbox_url' => 'https://www.billplz-sandbox.com/api/v3',
        'live_url' => 'https://www.billplz.com/api/v3',
        'timeout' => 15,
    ],

    // tracker-2-phase4-integrations. Same rule: demo or simulator until configured.

    // Reverse and forward geocoding. Nominatim needs a contact email (usage policy: identifying
    // User-Agent, at most 1 request per second); Google needs a key.
    'geocoding' => [
        'mode' => env('GEOCODING_MODE', 'demo'), // demo | live
        'provider' => env('GEOCODING_PROVIDER', 'nominatim'), // nominatim | google
        'base_url' => env('GEOCODING_BASE_URL'),
        'key' => env('GEOCODING_KEY'),
        'contact' => env('GEOCODING_CONTACT_EMAIL'),
        'timeout' => 10,
        'cache_days' => 30,
    ],

    // MET Malaysia warnings through data.gov.my (no token; 4 requests per minute, CC BY 4.0).
    'weather' => [
        'mode' => env('WEATHER_MODE', 'demo'), // demo | live
        'base_url' => env('WEATHER_BASE_URL', 'https://api.data.gov.my'),
        'timeout' => 15,
    ],

    // Flood notices. No licensed public endpoint is known, so live needs FLOOD_BASE_URL and stays demo otherwise.
    'flood' => [
        'mode' => env('FLOOD_MODE', 'demo'), // demo | live
        'base_url' => env('FLOOD_BASE_URL'),
        'timeout' => 15,
    ],

    // Send mail as the user through Gmail. "simulator" writes to the mail log and calls nothing.
    'gmail' => [
        'mode' => env('GMAIL_MODE', 'simulator'), // simulator | live
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect' => env('GOOGLE_REDIRECT_URI'),
        'daily_limit' => (int) env('GMAIL_DAILY_LIMIT', 50),
        'minute_limit' => (int) env('GMAIL_MINUTE_LIMIT', 10),
        'timeout' => 15,
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
