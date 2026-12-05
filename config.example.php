<?php
declare(strict_types=1);

return [
    'development' => false,
    'dsn' => 'mysql:host=localhost;dbname=ducktracking;charset=utf8mb4',
    'db_user' => '',
    'db_password' => '',
    'key' => '', // Base64 zápis 32 náhodných bajtů.
    'cron_token' => '', // Nejméně 32 náhodných bajtů.
    'imap' => [
        // Jeden pojmenovaný profil na skutečný poštovní účet.
        // 'osobni' => [
        //     'owner' => 1,
        //     'host' => 'imap.seznam.cz',
        //     'username' => '',
        //     'password' => '',
        //     'folders' => ['Zasilky' => ''], // Adresa ověřená pravidlem poštovního serveru.
        // ],
    ],
];
