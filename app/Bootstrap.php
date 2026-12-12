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
	private const LocalConfigFiles = [
		'config-local.neon',
		'config/local.neon',
	];

	public static function boot(): Container
	{
		$root = dirname(__DIR__);
		$localFile = null;
		foreach (self::LocalConfigFiles as $file) {
			$path = $root . '/' . $file;
			if (is_file($path)) {
				$localFile = $path;
				break;
			}
		}
		if ($localFile === null) {
			throw new \RuntimeException('Vytvořte jeden z ' . implode(', ', self::LocalConfigFiles) . ' podle config/local.example.neon.');
		}
		try {
			$local = Neon::decodeFile($localFile)['parameters'] ?? [];
		} catch (\Nette\Neon\Exception) {
			throw new \RuntimeException('Nepodařilo se načíst ' . basename($localFile) . '. Zkontrolujte syntaxi a oprávnění souboru.');
		}
		$development = ($local['development'] ?? false) === true;
		$temp = $local['tempDir'] ?? sys_get_temp_dir() . '/ducktracking-' . substr(hash('sha256', $root . PHP_SAPI), 0, 16);
		$logs = $local['logDir'] ?? ($development ? $temp . '/log' : $root . '/var/log');
		FileSystem::createDir($logs, 0700);

		$config = new Configurator;
		$config->setDebugMode($development);
		$config->setTimeZone('UTC');
		$config->setTempDirectory($temp);
		$config->enableTracy($logs);
		if (!$development) {
			Debugger::setLogger(new ProductionLogger($logs));
		}

		$key = base64_decode($local['secretKeyBase64'], true);
		if ($key === false || strlen($key) !== 32) {
			throw new \RuntimeException('Nastavte 32bajtový klíč aplikace.');
		}

		$config->addStaticParameters(['appDir' => __DIR__, 'wwwDir' => $root . '/www']);
		$config->addDynamicParameters([
			'secretKey' => $key,
		]);
		$config->addConfig($root . '/config/main.neon');
		$config->addConfig($localFile);
		$config->addConfig(['session' => ['cookieSecure' => !$development]]);
		return $config->createContainer();
	}
}
