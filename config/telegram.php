<?php

return [

    'bot_token' => env('TELEGRAM_BOT_TOKEN', ''),

    'bot_username' => env('TELEGRAM_BOT_USERNAME', ''),

    'webhook_secret' => env('TELEGRAM_WEBHOOK_SECRET', ''),

    /*
    | Mini App player / attachment signed-URL lifetime.
    */
    'player_ttl_minutes' => (int) env('TELEGRAM_PLAYER_TTL_MINUTES', 90),

    'probe_bytes' => (int) env('TELEGRAM_PROBE_BYTES', 65536),

    /*
    | Throughput (Mbps) below which the Mini App starts on the low HLS tier.
    */
    'slow_mbps' => (float) env('TELEGRAM_SLOW_MBPS', 0.7),

    'fast_mbps' => (float) env('TELEGRAM_FAST_MBPS', 2.5),

    'http_timeout' => 8,

    'http_connect_timeout' => 3,

];
