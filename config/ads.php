<?php

return [
    'monetag' => [
        'domain' => env('MONETAG_DOMAIN', '3nbf4.com'),
        'zone_id' => env('MONETAG_ZONE_ID', '10996172'),
        'tag_url' => env('MONETAG_TAG_URL', ''),
        'sw_enabled' => env('MONETAG_SW_ENABLED', false),
        'sdk_url' => env('MONETAG_SDK_URL', ''),
        'sdk_function' => env('MONETAG_SDK_FUNCTION', ''),
        'postback_secret' => env('MONETAG_POSTBACK_SECRET', ''),
    ],
];
