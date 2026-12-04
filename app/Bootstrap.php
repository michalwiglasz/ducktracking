<?php
declare(strict_types=1);

namespace DuckTracking;

use Nette\Bootstrap\Configurator;
use Nette\DI\Container;
use Nette\Utils\FileSystem;
use Tracy\Debugger;

final class Bootstrap
{
    public static function boot(): Container
    {
        $root = dirname(__DIR__);
        $local = is_file($root . '/config.local.php') ? require $root . '/config.local.php' : [];
        $development = getenv('DUCK_LOCAL') === '1';
        $temp = $local['temp_dir'] ?? sys_get_temp_dir() . '/ducktracking-' . substr(hash('sha256', $root . PHP_SAPI), 0, 16);
        $logs = $local['log_dir'] ?? ($development ? $temp . '/log' : $root . '/var/log');
        FileSystem::createDir($logs, 0700);

        $config = new Configurator;
        $config->setDebugMode($development);
        $config->setTimeZone('UTC');
        $config->setTempDirectory($temp);
        $config->enableTracy($logs);
        if (!$development) {
            Debugger::setLogger(new ProductionLogger($logs));
        }

        $key = base64_decode($local['key'] ?? getenv('DUCK_KEY') ?: '', true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Nastavte 32bajtový klíč aplikace.');
        }
        $config->addStaticParameters(['appDir' => __DIR__, 'wwwDir' => $root . '/www']);
        $config->addDynamicParameters([
            'dsn' => $local['dsn'] ?? 'mysql:host=db;dbname=ducktracking;charset=utf8mb4',
            'dbUser' => $local['db_user'] ?? 'duck',
            'dbPassword' => $local['db_password'] ?? getenv('DUCK_DB_PASSWORD'),
            'secretKey' => $key,
        ]);
        $config->addConfig($root . '/config/services.neon');
        $config->addConfig(['session' => ['cookieSecure' => getenv('DUCK_LOCAL') !== '1']]);
        return $config->createContainer();
    }
}
