<?php

return [

    'recaptcha' => [
        'enabled' => env('RECAPTCHA_ENABLED', false),
        'version' => env('RECAPTCHA_VERSION', 'v2'),
        'site_key' => env('RECAPTCHA_SITE_KEY', ''),
        'secret_key' => env('RECAPTCHA_SECRET_KEY', ''),
    ],

    'anipub' => [
        'base_url' => env('ANIPUB_BASE_URL', 'https://anipub.xyz'),
    ],

    'jikan' => [
        'base_url' => env('JIKAN_BASE_URL', 'https://api.jikan.moe/v4'),
    ],

    'anilist' => [
        'graphql_url' => env('ANILIST_GRAPHQL_URL', 'https://graphql.anilist.co'),
    ],

    'anivexa' => [
        'base_url' => env('ANIVEXA_BASE_URL', ''),
        'providers' => array_values(array_filter(array_map(
            'trim',
            explode(',', (string) env('ANIVEXA_PROVIDERS', 'anihq,reanime,anikoto,animegg,animenosub,anizone,aniwaves,pahenime,kaa,animedunya,animeonsen,anipm'))
        ))),
    ],

    'vercel_blob' => [
        'token' => env('VERCEL_BLOB_TOKEN', ''),
        'base_url' => env('VERCEL_BLOB_BASE_URL', 'https://vercel.com/api/blob'),
    ],

    'downloads' => [
        'ffmpeg_binary' => env('FFMPEG_BINARY', 'ffmpeg'),
        'ffmpeg_timeout' => (int) env('FFMPEG_TIMEOUT', 1080),
    ],

    'opensubtitles' => [
        'api_key' => env('OPENSUBTITLES_API_KEY', ''),
    ],

    'jimaku' => [
        'api_key' => env('JIMAKU_API_KEY', ''),
    ],

    'cron' => [
        'secret' => env('CRON_SECRET', ''),
    ],

];
