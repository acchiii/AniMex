<?php

return [
    'monetag' => [
        'domain' => env('MONETAG_DOMAIN', '3nbf4.com'),
        'zone_id' => env('MONETAG_ZONE_ID', '12387585'),
        'tag_url' => env('MONETAG_TAG_URL', ''),
        'sw_enabled' => env('MONETAG_SW_ENABLED', false),
        'sdk_url' => env('MONETAG_SDK_URL', ''),
        'sdk_function' => env('MONETAG_SDK_FUNCTION', ''),
        'postback_secret' => env('MONETAG_POSTBACK_SECRET', ''),
        'direct_link' => [
            'zone_id' => env('MONETAG_DIRECT_LINK_ZONE_ID', '12387585'),
            'url' => env('MONETAG_DIRECT_LINK_URL', 'https://uplcm.com/4/12387585'),
        ],
        'vignette' => [
            'zone_id' => env('MONETAG_VIGNETTE_ZONE_ID', '12388649'),
            'script_url' => env('MONETAG_VIGNETTE_SCRIPT_URL', 'https://n6wxm.com/vignette.min.js'),
        ],
    ],
];
