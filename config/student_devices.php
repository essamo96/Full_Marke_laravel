<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Device lock ON / OFF (default)
    |--------------------------------------------------------------------------
    |
    | Used until an admin flips the switch on the "connected students" screen
    | (stored in site settings), and per student via students.device_lock.
    |
    */
    'lock_enabled' => (bool) env('STUDENT_DEVICE_LOCK', true),

    /*
    |--------------------------------------------------------------------------
    | Device replacements
    |--------------------------------------------------------------------------
    |
    | A "replacement" is claiming a new browser when the student is already
    | at max_devices (the oldest slot is dropped). Adding into a free slot
    | does not count. Admin can zero the counter from the devices screen.
    |
    */
    'replacements_per_window' => (int) env('STUDENT_DEVICE_REPLACEMENTS', 1),
    'replacement_window_days' => (int) env('STUDENT_DEVICE_REPLACEMENT_DAYS', 30),

    'otp_minutes' => 10,
    'otp_max_attempts' => 5,
    'otp_lock_minutes' => 15,
    'otp_send_per_account' => 3,
    'otp_send_account_decay' => 600,
    'otp_send_per_ip' => 10,
    'otp_send_ip_decay' => 3600,
];
