<?php

return [

    'company' => env('COMPANY_NAME', 'Northgate Rentals'),

    'intake_token' => env('INTAKE_TOKEN'),

    // Country code assumed when a phone number is submitted without one.
    'phone_country_code' => env('PHONE_COUNTRY_CODE', '1'),

    'duplicate_window_days' => (int) env('DUPLICATE_WINDOW_DAYS', 30),

    // Leads qualified below this confidence go to a person before anything else happens.
    'review_threshold' => (float) env('REVIEW_THRESHOLD', 0.6),

    // Listings slightly above budget are still worth showing.
    'budget_tolerance' => 0.10,

    'ai' => [
        'enabled' => (bool) env('AI_ENABLED', false),
        'provider' => env('AI_PROVIDER', 'openai'),
        'model' => env('AI_MODEL'),
        'timeout' => (int) env('AI_TIMEOUT', 45),

        // USD per million tokens, used for cost reporting only.
        'input_price' => (float) env('AI_INPUT_PRICE', 0),
        'output_price' => (float) env('AI_OUTPUT_PRICE', 0),
    ],

    'crm' => [
        'driver' => env('CRM_DRIVER', 'sandbox'),
        'hubspot' => [
            'token' => env('HUBSPOT_TOKEN'),
            'url' => env('HUBSPOT_URL', 'https://api.hubapi.com'),
            'pipeline' => env('HUBSPOT_PIPELINE', 'default'),
            'stage' => env('HUBSPOT_STAGE', 'appointmentscheduled'),
        ],
        'gohighlevel' => [
            'token' => env('GHL_TOKEN'),
            'url' => env('GHL_URL', 'https://services.leadconnectorhq.com'),
            'location' => env('GHL_LOCATION_ID'),
            'pipeline' => env('GHL_PIPELINE_ID'),
            'stage' => env('GHL_STAGE_ID'),
        ],
    ],

    'replies' => [
        'driver' => env('REPLY_DRIVER', 'mail'),
        'n8n' => [
            'url' => env('N8N_REPLY_WEBHOOK_URL'),
            'token' => env('N8N_WEBHOOK_TOKEN'),
        ],
    ],

];
