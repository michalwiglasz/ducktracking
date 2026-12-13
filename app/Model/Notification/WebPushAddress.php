<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Nette\Utils\Strings;

final readonly class WebPushAddress
{
	public function __construct(
		public int $id,
		public int $owner,
		public string $endpoint,
		public string $p256dh,
		public string $auth,
		public string $baseUrl,
	) {
	}


	public static function isValidBaseUrl(mixed $url, bool $allowLocalHttp = false): bool
	{
		if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
			return false;
		}
		$parts = parse_url($url);
		$scheme = $parts['scheme'] ?? null;
		$host = strtolower($parts['host'] ?? '');
		$localHttp = $allowLocalHttp && $scheme === 'http' && in_array($host, ['127.0.0.1', 'localhost', '[::1]'], true);
		$path = $parts['path'] ?? '';
		return ($scheme === 'https' || $localHttp)
			&& !array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment']))
			&& Strings::match($path, '#\A(?:/[A-Za-z0-9._~-]+)*/?\z#D') !== null
			&& !array_intersect(explode('/', $path), ['.', '..']);
	}
}
