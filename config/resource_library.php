<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Undo
    |--------------------------------------------------------------------------
    |
    | Every change made through the resource library is journaled with a snapshot of
    | what it touched. The toast shows the "Undo" button for `toast_seconds`; the
    | server keeps accepting the undo token for `window_seconds`, so a slow
    | connection or a late click does not turn a harmless mistake into data loss.
    |
    */
    'undo' => [
        'toast_seconds' => 5,
        'window_seconds' => 900,
    ],

    /*
    |--------------------------------------------------------------------------
    | Bulk actions
    |--------------------------------------------------------------------------
    |
    | Upper bound of resources one bulk action (e.g. "stop every video") may touch.
    |
    */
    'max_bulk' => 500,

    /*
    |--------------------------------------------------------------------------
    | Resource types
    |--------------------------------------------------------------------------
    */
    'types' => [
        'video' => 'فيديو',
        'document' => 'ملف / PDF',
        'image' => 'صورة',
        'link' => 'رابط',
        'zoom' => 'Zoom',
    ],

    /*
    |--------------------------------------------------------------------------
    | Storage
    |--------------------------------------------------------------------------
    |
    | Files live on a private disk and are only ever streamed through the
    | authorised student/teacher/admin endpoints.
    |
    */
    'disk' => 'protected_videos',
    'directory' => 'resources',
    'incoming_directory' => 'incoming',

    /*
    |--------------------------------------------------------------------------
    | Chunked uploads
    |--------------------------------------------------------------------------
    |
    | Videos are sent in chunks of `chunk_bytes`. The size the browser really uses
    | is the smaller of this and what PHP accepts in one request (upload_max_filesize,
    | post_max_size) minus a safety margin - see App\Support\Library\UploadLimits.
    | The web server must accept a request body of at least one chunk too
    | (nginx: client_max_body_size).
    |
    | An upload that was never attached to a resource is kept `orphan_grace_hours`
    | so someone can still link or adopt it, then `library:cleanup-incoming` deletes it.
    |
    */
    'upload' => [
        'chunk_bytes' => (int) env('LIBRARY_UPLOAD_CHUNK_BYTES', 5 * 1024 * 1024),
        'max_video_bytes' => (int) env('LIBRARY_MAX_VIDEO_BYTES', 500 * 1024 * 1024),
        'max_encrypted_video_bytes' => (int) env('LIBRARY_MAX_ENCRYPTED_VIDEO_BYTES', 500 * 1024 * 1024),
        'max_mp4_video_bytes' => (int) env('LIBRARY_MAX_MP4_VIDEO_BYTES', 48 * 1024 * 1024),
        'mp4_extensions' => ['mp4'],
        'encrypted_extensions' => ['mp4', 'mov', 'mkv', 'webm'],
        'orphan_grace_hours' => (int) env('LIBRARY_ORPHAN_GRACE_HOURS', 168),
        'keepalive_seconds' => 300,

        // Parallel chunk requests. On a slow uplink more requests do not add speed, they only make
        // each one slower and closer to the proxy's timeout (and use more PHP processes on shared hosting).
        'parallel_chunks' => max(1, (int) env('LIBRARY_UPLOAD_PARALLEL', 2)),
        // No byte sent for this long while a part is in flight: the browser drops and resends it.
        'stall_seconds' => max(15, (int) env('LIBRARY_UPLOAD_STALL_SECONDS', 45)),
        // Parts of an unfinished upload are kept this long (resume window), then library:prune-chunks deletes them.
        'stale_chunk_hours' => max(1, (int) env('LIBRARY_STALE_CHUNK_HOURS', 24)),

        /*
         * The admin's browser shrinks a video to H.264/AAC (max_height, video_bitrate) before it is
         * uploaded, with WebCodecs (public/assets/vendor/mediabunny). The server then stream-copies
         * that file as the "high" rendition instead of encoding it. A file that is already H.264 at
         * or under max_height and skip_below_bitrate is sent as it is, and so is any file the browser
         * cannot convert or that would not come out at least `min_saving` smaller.
         */
        'browser_compress' => [
            'enabled' => filter_var(env('LIBRARY_BROWSER_COMPRESS', true), FILTER_VALIDATE_BOOLEAN),
            'max_height' => (int) env('LIBRARY_BROWSER_COMPRESS_HEIGHT', 720),
            'video_bitrate' => (int) env('LIBRARY_BROWSER_COMPRESS_BITRATE', 1_500_000),
            'audio_bitrate' => 96_000,
            'max_fps' => 30,
            'skip_below_bitrate' => 2_500_000,
            'min_saving' => 0.2,
            'memory_limit_bytes' => 600 * 1024 * 1024,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Fingerprint
    |--------------------------------------------------------------------------
    |
    | Duplicate detection hashes the first and last `fingerprint_bytes` of a file plus
    | its size. Cheap even for multi-GB videos, and a collision only ever results in a
    | "possible duplicate" suggestion that a human confirms.
    |
    */
    'fingerprint_bytes' => 1048576,

    /*
    |--------------------------------------------------------------------------
    | Video / HLS
    |--------------------------------------------------------------------------
    |
    | Two HLS renditions. Default encoder.mode is sequential (one FFmpeg
    | process per rendition) for shared hosting. Encoder flags live here so
    | the job never hardcodes bitrates or GOP length. `connection` defaults
    | to `database_videos` (see config/queue.php) so retry_after outlives the
    | four-hour timeout. phpunit.xml sets VIDEO_QUEUE_CONNECTION empty so
    | tests stay on the sync driver.
    |
    */
    'video' => [
        'enabled' => filter_var(env('VIDEO_TRANSCODE_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'queue' => env('VIDEO_QUEUE', 'videos'),
        'connection' => env('VIDEO_QUEUE_CONNECTION', 'database_videos') ?: null,
        'timeout' => (int) env('VIDEO_TRANSCODE_TIMEOUT', 4 * 3600),
        'tries' => 2,
        'keep_original' => true,
        'min_free_space_factor' => 2.5,
        'progress_step' => 5,
        'lock_path' => storage_path('app/hls-transcode.lock'),
        'lock_retry_after' => 30,
        'ffmpeg_path' => env('FFMPEG_PATH') ?: env('FFMPEG_BINARIES', ''),
        'ffprobe_path' => env('FFPROBE_PATH') ?: env('FFPROBE_BINARIES', ''),
        'ffprobe_timeout' => 60,
        'faststart_timeout' => 600,
        'max_muxing_queue_size' => 2048,
        'hls_time' => 4,
        'hls_playlist_type' => 'vod',
        'key_rotation_interval' => 0,
        'accel' => env('VIDEO_ACCEL', 'none'),
        'accel_uri_prefix' => env('VIDEO_ACCEL_PREFIX', '/internal-protected-videos'),
        'segment_cache_seconds' => 3600,
        'heartbeat_interval_seconds' => 120,
        'session_absolute_max_hours' => 8,
        /*
         * Shared-hosting encoder budget. sequential = one FFmpeg process per
         * rendition (default). single_pass = both renditions in one process (VPS).
         */
        'encoder' => [
            'threads' => (int) env('VIDEO_THREADS', 2),
            'filter_threads' => (int) env('VIDEO_FILTER_THREADS', 1),
            'rc_lookahead' => (int) env('VIDEO_RC_LOOKAHEAD', 20),
            'preset' => env('VIDEO_PRESET', 'veryfast'),
            'mode' => env('VIDEO_TRANSCODE_MODE', 'sequential'),
            'nice' => (int) env('VIDEO_NICE', 10),
        ],
        'common' => [
            'video_codec' => 'libx264',
            'audio_codec' => 'aac',
            'profile' => 'main',
            // 8-bit 4:2:0: width and height MUST be even. The filter graph
            // (HlsTranscodeCommandBuilder) force-evenifies and setsar=1.
            'pix_fmt' => 'yuv420p',
            'preset' => env('VIDEO_PRESET', 'veryfast'),
            'max_fps' => 30,
            'keyframe_seconds' => 4,
            'force_key_frames' => 'expr:gte(t,n_forced*4)',
            'sc_threshold' => 0,
        ],
        /*
         * A source that is already H.264 8-bit 4:2:0 at a rendition's height and
         * within its bitrate ceiling (× tolerance) is packaged into HLS without
         * re-encoding — seconds instead of minutes. The browser-side compressor
         * produces exactly such files.
         */
        'copy' => [
            'enabled' => filter_var(env('VIDEO_COPY_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
            'bitrate_tolerance' => 1.3,
        ],
        'renditions' => [
            'saver' => [
                'label' => 'إنترنت ضعيف',
                'height' => 360,
                // ~250 kbps total — playable on very weak 3G; existing packages keep their old bitrate.
                'video_bitrate' => '200k',
                'maxrate' => '240k',
                'bufsize' => '480k',
                'audio_bitrate' => '48k',
                'audio_channels' => 1,
            ],
            'low' => [
                'label' => 'توفير البيانات',
                'height' => 480,
                'video_bitrate' => '600k',
                'maxrate' => '650k',
                'bufsize' => '1300k',
                'audio_bitrate' => '64k',
                'audio_channels' => 1,
            ],
            'high' => [
                'label' => 'جودة عالية',
                'height' => 1080,
                'crf' => 21,
                'maxrate' => '3500k',
                'bufsize' => '7000k',
                'audio_bitrate' => '96k',
                'audio_channels' => null,
            ],
        ],
        'hls' => [
            'directory' => 'hls',
            'keys_directory' => 'keys',
            'tmp_directory' => 'tmp',
            'master_name' => 'master.m3u8',
            'index_name' => 'index.m3u8',
            'segment_pattern' => 'seg_%04d.ts',
            'segment_regex' => 'seg_\\d{4}',
            'allowed_renditions' => ['saver', 'low', 'high'],
            'key_uri' => 'key',
        ],
    ],
];
