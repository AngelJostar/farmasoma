<?php

return [
    'app_id' => env('META_APP_ID'),
    'app_secret' => env('META_APP_SECRET'),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'waba_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
    'company_key' => env('WHATSAPP_COMPANY_ID', 'farmasoma'),
    'default_campaign_key' => env('WHATSAPP_DEFAULT_CAMPAIGN_ID'),
    'public_base_url' => env('PUBLIC_BASE_URL'),
];
