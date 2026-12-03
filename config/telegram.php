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

    'send_video_timeout' => (int) env('TELEGRAM_SEND_VIDEO_TIMEOUT', 120),

    /*
    | Default video open/delivery mode when the admin has not saved a site option.
    | mini_app | external_browser | chat | choice
    */
    'video_open_mode' => env('TELEGRAM_VIDEO_OPEN_MODE', 'mini_app'),

    'protect_content' => filter_var(env('TELEGRAM_PROTECT_CONTENT', true), FILTER_VALIDATE_BOOLEAN),

    'allow_download' => filter_var(env('TELEGRAM_ALLOW_DOWNLOAD', false), FILTER_VALIDATE_BOOLEAN),

    /*
    | Max size for sendVideo / MP4 chat delivery. Telegram's Bot API cap is 50 MB;
    | stay a little under it so the request does not fail after the upload.
    */
    'chat_video_max_bytes' => (int) env('TELEGRAM_CHAT_VIDEO_MAX_BYTES', 48 * 1024 * 1024),

];
