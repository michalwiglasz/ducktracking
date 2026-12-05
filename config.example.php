<?php
declare(strict_types=1);

return [
    'development' => false,
    'dsn' => 'mysql:host=localhost;dbname=ducktracking;charset=utf8mb4',
    'db_user' => '',
    'db_password' => '',
    'key' => '', // Base64 zápis 32 náhodných bajtů.
    'cron_token' => '', // Nejméně 32 náhodných bajtů.
];
