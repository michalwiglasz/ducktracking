<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DomainException;
use Nette\Utils\Strings;

final class PushEndpointPolicy
{
	private const EndpointHosts = [
		'fcm.googleapis.com',
		'updates.push.services.mozilla.com',
		'web.push.apple.com',
	];


	public function validateEndpoint(#[\SensitiveParameter] string $endpoint): string
	{
		if ($endpoint === '' || strlen($endpoint) > 2048 || Strings::match($endpoint, '/[^\x21-\x7e]/') !== null) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}

		$parts = parse_url($endpoint);
		$host = strtolower($parts['host'] ?? '');
		$path = $parts['path'] ?? '';
		if ($parts === false || ($parts['scheme'] ?? null) !== 'https'
			|| !str_starts_with($path, '/') || isset($parts['user']) || isset($parts['pass'])
			|| isset($parts['fragment']) || (isset($parts['port']) && $parts['port'] !== 443)
			|| !$this->isAllowedHost($host)) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}

		return 'https://' . $host . $path . (isset($parts['query']) ? '?' . $parts['query'] : '');
	}


	public function validateKeys(#[\SensitiveParameter] string $publicKey, #[\SensitiveParameter] string $authSecret): void
	{
		if (strlen($publicKey) > 100 || strlen($authSecret) > 32) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}
		$publicKeyBytes = $this->decodeBase64Url($publicKey);
		$authSecretBytes = $this->decodeBase64Url($authSecret);
		if (strlen($publicKeyBytes) !== 65 || $publicKeyBytes[0] !== "\x04" || strlen($authSecretBytes) !== 16
			|| !$this->isValidP256Point($publicKeyBytes)) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}
	}


	private function isAllowedHost(string $host): bool
	{
		if (in_array($host, self::EndpointHosts, true)) {
			return true;
		}

		return Strings::match($host, '/^wns[0-9]+-[a-z0-9-]+\.notify\.windows\.com$/D') !== null;
	}


	private function decodeBase64Url(#[\SensitiveParameter] string $value): string
	{
		if ($value === '' || Strings::match($value, '/^[A-Za-z0-9_-]+$/D') === null) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}

		$decoded = base64_decode(strtr($value, '-_', '+/') . str_repeat('=', (4 - strlen($value) % 4) % 4), true);
		if ($decoded === false || rtrim(strtr(base64_encode($decoded), '+/', '-_'), '=') !== $value) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}

		return $decoded;
	}


	private function isValidP256Point(#[\SensitiveParameter] string $point): bool
	{
		$subjectPublicKeyInfo = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $point;
		$publicKey = "-----BEGIN PUBLIC KEY-----\n"
			. chunk_split(base64_encode($subjectPublicKeyInfo), 64, "\n")
			. "-----END PUBLIC KEY-----\n";
		return openssl_pkey_get_public($publicKey) !== false;
	}
}
