<?php

return [
    // log simulates delivery; meta sends real messages; disabled records nothing.
    'driver' => env('WHATSAPP_DRIVER', 'log'),
    'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
    'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
    'api_version' => env('WHATSAPP_API_VERSION'),
    'app_secret' => env('WHATSAPP_APP_SECRET'),
    'ca_bundle' => env('WHATSAPP_CA_BUNDLE'),
    'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    'language' => env('WHATSAPP_TEMPLATE_LANGUAGE', 'en'),
    'owner_numbers' => array_values(array_filter(array_map('trim', explode(',', env('WHATSAPP_OWNER_NUMBERS', ''))))),
    'owners_opted_in' => env('WHATSAPP_OWNERS_OPTED_IN', false),
    // In meta mode, real delivery is restricted to this list until explicitly enabled.
    'live' => env('WHATSAPP_LIVE', false),
    'test_recipients' => array_values(array_filter(array_map('trim', explode(',', env('WHATSAPP_TEST_RECIPIENTS', ''))))),
    'templates' => [
        'customer_enquiry' => env('WHATSAPP_TEMPLATE_CUSTOMER_ENQUIRY', 'oak_enquiry_received'),
        'owner_enquiry' => env('WHATSAPP_TEMPLATE_OWNER_ENQUIRY', 'oak_owner_enquiry'),
        'customer_booking' => env('WHATSAPP_TEMPLATE_CUSTOMER_BOOKING', 'oak_booking_confirmed'),
        'owner_booking' => env('WHATSAPP_TEMPLATE_OWNER_BOOKING', 'oak_owner_booking_confirmed'),
    ],
];
