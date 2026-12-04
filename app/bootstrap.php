<?php
declare(strict_types=1);

use DuckTracking\Store;

require_once dirname(__DIR__) . '/vendor/autoload.php';
date_default_timezone_set('UTC');
$configFile = dirname(__DIR__) . '/config.local.php';
$config = is_file($configFile) ? require $configFile : [];
$key = base64_decode($config['key'] ?? getenv('DUCK_KEY') ?: '', true);
if ($key === false || strlen($key) !== 32) {
    throw new RuntimeException('Nastavte 32bajtový klíč aplikace.');
}
$db = new PDO($config['dsn'] ?? 'mysql:host=db;dbname=ducktracking;charset=utf8mb4',
    $config['db_user'] ?? 'duck', $config['db_password'] ?? getenv('DUCK_DB_PASSWORD'), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
$db->exec("SET time_zone = '+00:00'");
return new Store($db, $key);
