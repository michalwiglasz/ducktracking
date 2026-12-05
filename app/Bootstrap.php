<?php
declare(strict_types=1);

namespace DuckTracking;

use Nette\Bootstrap\Configurator;
use Nette\DI\Container;
use Nette\Neon\Neon;
use Nette\Utils\FileSystem;
use Tracy\Debugger;

final class Bootstrap
{
    public static function boot(): Container
    {
        $root = dirname(__DIR__);
        $localFile = $root . '/config/local.neon';
        if (!is_file($localFile)) {
            throw new \RuntimeException('Vytvořte config/local.neon podle config/local.example.neon.');
        }
        try {
            $local = Neon::decodeFile($localFile)['parameters'] ?? [];
        } catch (\Nette\Neon\Exception) {
            throw new \RuntimeException('Nepodařilo se načíst config/local.neon. Zkontrolujte syntaxi a oprávnění souboru.');
        }
        foreach (['dsn', 'db_user', 'db_password', 'key'] as $name) {
            if (!is_string($local[$name] ?? null)) {
                throw new \RuntimeException("V config/local.neon chybí textový parametr $name.");
            }
        }
        $development = ($local['development'] ?? false) === true;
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

        $key = base64_decode($local['key'], true);
        if ($key === false || strlen($key) !== 32) {
            throw new \RuntimeException('Nastavte 32bajtový klíč aplikace.');
        }
        $config->addStaticParameters(['appDir' => __DIR__, 'wwwDir' => $root . '/www']);
        $config->addDynamicParameters([
            'dsn' => $local['dsn'],
            'dbUser' => $local['db_user'],
            'dbPassword' => $local['db_password'],
            'secretKey' => $key,
            'cronToken' => $local['cron_token'] ?? '',
        ]);
        $config->addConfig($root . '/config/services.neon');
        $config->addConfig(['session' => ['cookieSecure' => !$development]]);
        return $config->createContainer();
    }
}
