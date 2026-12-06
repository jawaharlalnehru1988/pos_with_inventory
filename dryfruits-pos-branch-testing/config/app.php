<?php
declare(strict_types=1);

return [
    'name' => 'Sri Raani Dry Fruits Traders',
    'timezone' => 'Asia/Kolkata',
    'debug' => false,
    'session_name' => 'dryfruits_pos_session',
    'key' => (string) (getenv('APP_KEY') ?: ''),
    'login_attempts' => 5,
    'lockout_seconds' => 300,
];
