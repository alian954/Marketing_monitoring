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

    /*
     * Fall back to the server-wide OAuth app above when a workspace has not stored its own credential.
     * Turn off once the platform system status page lists no workspace relying on it.
     */
    'oauth_legacy_credential_fallback' => (bool) env('OAUTH_LEGACY_CREDENTIAL_FALLBACK', true),

    'google_analytics' => [
        'client_id' => env('GOOGLE_ANALYTICS_CLIENT_ID'),
        'client_secret' => env('GOOGLE_ANALYTICS_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_ANALYTICS_REDIRECT_URI'),
    ],

    'google_search_console' => [
        'client_id' => env('GOOGLE_SEARCH_CONSOLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_SEARCH_CONSOLE_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_SEARCH_CONSOLE_REDIRECT_URI'),
    ],

    'meta_marketing' => [
        'client_id' => env('META_MARKETING_CLIENT_ID'),
        'client_secret' => env('META_MARKETING_CLIENT_SECRET'),
        'redirect_uri' => env('META_MARKETING_REDIRECT_URI'),
        'api_version' => env('META_MARKETING_API_VERSION', 'v27.0'),
    ],

    'google_ads' => [
        'client_id' => env('GOOGLE_ADS_CLIENT_ID'),
        'client_secret' => env('GOOGLE_ADS_CLIENT_SECRET'),
        'redirect_uri' => env('GOOGLE_ADS_REDIRECT_URI'),
        'api_version' => env('GOOGLE_ADS_API_VERSION', 'v26'),
    ],

    'data_api' => [
        // Requests per workspace per Taipei calendar day across all API tokens; 0 disables the quota.
        'daily_request_limit' => (int) env('DATA_API_DAILY_REQUEST_LIMIT', 20000),
    ],

    'pagespeed' => [
        'api_key' => env('PAGESPEED_API_KEY'),
        'max_monitors_per_run' => (int) env('PAGESPEED_MAX_MONITORS_PER_RUN', 200),
    ],

    'anthropic' => [
        'api_key' => env('ANTHROPIC_API_KEY'),
        'insight_model' => env('ANTHROPIC_INSIGHT_MODEL', 'claude-opus-5-5'),
        'monthly_automatic_insight_limit' => (int) env('ANTHROPIC_MONTHLY_AUTOMATIC_INSIGHT_LIMIT', 50),
        'insight_effort' => env('ANTHROPIC_INSIGHT_EFFORT', 'medium'),
        'monthly_ai_request_limit' => (int) env('ANTHROPIC_MONTHLY_AI_REQUEST_LIMIT', 300),
    ],

];
