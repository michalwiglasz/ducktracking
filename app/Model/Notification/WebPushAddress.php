<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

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


	public static function isValidBaseUrl(mixed $url): bool
	{
		if (!is_string($url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
			return false;
		}
		$parts = parse_url($url);
		$path = $parts['path'] ?? '';
		return ($parts['scheme'] ?? null) === 'https'
			&& !array_intersect_key($parts, array_flip(['user', 'pass', 'query', 'fragment']))
			&& preg_match('#\A(?:/[A-Za-z0-9._~-]+)*/?\z#D', $path) === 1
			&& !array_intersect(explode('/', $path), ['.', '..']);
	}
}
