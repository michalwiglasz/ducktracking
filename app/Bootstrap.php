<?php
declare(strict_types=1);

namespace DuckTracking;

use Minishlink\WebPush\VAPID;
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
		self::validateNotifications($local);

		$config->addStaticParameters(['appDir' => __DIR__, 'wwwDir' => $root . '/www']);
		$config->addDynamicParameters([
			'secretKey' => $key,
			'notificationsCronToken' => $local['notificationsCronToken'] ?? '',
			'webPushVapidPrivateKey' => $local['webPushVapidPrivateKey'] ?? '',
		]);
		$config->addConfig($root . '/config/main.neon');
		$config->addConfig($localFile);
		$config->addConfig(['session' => ['cookieSecure' => !$development]]);
		return $config->createContainer();
	}


	private static function validateNotifications(#[\SensitiveParameter] array $local): void
	{
		if (($local['notificationsEnabled'] ?? false) !== true) {
			return;
		}
		$baseUrl = $local['notificationsBaseUrl'] ?? '';
		$token = $local['notificationsCronToken'] ?? '';
		if (!is_string($baseUrl) || !self::isHttpsUrl($baseUrl)
			|| !is_string($token) || !preg_match('/\A[A-Za-z0-9_-]{32,}\z/', $token)
			|| in_array($token, [$local['imapCronToken'] ?? '', $local['trackingCronToken'] ?? ''], true)) {
			throw new \RuntimeException('Pro oznámení nastavte HTTPS adresu aplikace a samostatný dlouhý token cronu.');
		}

		$subject = $local['webPushVapidSubject'] ?? '';
		$publicKey = $local['webPushVapidPublicKey'] ?? '';
		$privateKey = $local['webPushVapidPrivateKey'] ?? '';
		if (!is_string($subject) || !is_string($publicKey) || !is_string($privateKey)
			|| !(self::isHttpsUrl($subject) || (str_starts_with($subject, 'mailto:')
				&& filter_var(substr($subject, 7), FILTER_VALIDATE_EMAIL)))
			|| !preg_match('/\A[A-Za-z0-9_-]{87}\z/', $publicKey)
			|| !preg_match('/\A[A-Za-z0-9_-]{43}\z/', $privateKey)) {
			throw new \RuntimeException('Nastavte platný kontakt a dvojici klíčů VAPID.');
		}
		try {
			$keys = VAPID::validate(['subject' => $subject, 'publicKey' => $publicKey, 'privateKey' => $privateKey]);
			if ($keys['publicKey'][0] !== "\x04") {
				throw new \UnexpectedValueException;
			}
		} catch (\Exception) {
			throw new \RuntimeException('Nastavte platnou dvojici klíčů VAPID.');
		}
	}


	private static function isHttpsUrl(string $url): bool
	{
		if (!filter_var($url, FILTER_VALIDATE_URL)) {
			return false;
		}
		$parts = parse_url($url);
		$path = $parts['path'] ?? '';
		return ($parts['scheme'] ?? null) === 'https'
			&& isset($parts['host'])
			&& !array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment']))
			&& preg_match('#\A(?:/[A-Za-z0-9._~-]+)*/?\z#D', $path) === 1
			&& !array_intersect(explode('/', $path), ['.', '..']);
	}
}
