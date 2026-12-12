<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DomainException;
use Nette\Database\UniqueConstraintViolationException;

final class WebPushSubscriptionService
{
	private string $encryptionKey;
	private string $identityKey;

	public function __construct(
		private WebPushSubscriptionRepository $subscriptions,
		private PushEndpointPolicy $endpointPolicy,
		#[\SensitiveParameter] string $key,
	) {
		$this->encryptionKey = hash_hkdf('sha256', $key, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'ducktracking:webpush-subscriptions:v1');
		$this->identityKey = hash_hkdf('sha256', $key, 32, 'ducktracking:webpush-identities:v1');
	}


	public function isRegistered(int $owner, #[\SensitiveParameter] string $browserToken): bool
	{
		return $this->subscriptions->isRegistered($owner, $this->browserKey($browserToken));
	}


	/** @param array{endpoint: string, keys: array{p256dh: string, auth: string}} $payload */
	public function register(int $owner, #[\SensitiveParameter] string $browserToken, #[\SensitiveParameter] array $payload): void
	{
		$browserKey = $this->browserKey($browserToken);
		$endpoint = $payload['endpoint'] ?? null;
		$keys = $payload['keys'] ?? null;
		if (!is_array($keys)) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}
		$p256dh = $keys['p256dh'] ?? null;
		$auth = $keys['auth'] ?? null;
		if (!is_string($endpoint) || !is_string($p256dh) || !is_string($auth)) {
			throw new DomainException('Registraci oznámení se nepodařilo ověřit.');
		}
		$endpoint = $this->endpointPolicy->validateEndpoint($endpoint);
		$this->endpointPolicy->validateKeys($p256dh, $auth);

		$subscriptionKey = hash_hmac('sha256', "webpush:endpoint\0" . $endpoint, $this->identityKey, true);
		$nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
		$associatedData = $this->associatedData($owner, $browserKey, $subscriptionKey);
		$plaintext = json_encode(['endpoint' => $endpoint, 'keys' => ['p256dh' => $p256dh, 'auth' => $auth]], JSON_THROW_ON_ERROR);
		$ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($plaintext, $associatedData, $nonce, $this->encryptionKey);

		try {
			$this->subscriptions->store($owner, $browserKey, $subscriptionKey, $nonce, $ciphertext);
		} catch (UniqueConstraintViolationException) {
			throw new WebPushSubscriptionConflict;
		}
	}


	public function disconnect(int $owner, #[\SensitiveParameter] string $browserToken): void
	{
		$this->subscriptions->disconnect($owner, $this->browserKey($browserToken));
	}


	/** @return list<int> */
	public function idsForOwner(int $owner): array
	{
		return $this->subscriptions->idsForOwner($owner);
	}


	public function getForDelivery(int $owner, int $id): ?WebPushAddress
	{
		$subscription = $this->subscriptions->findForDelivery($owner, $id);
		if ($subscription === null) {
			return null;
		}
		if ($subscription->keyVersion !== 1) {
			throw new DomainException('Odběr oznámení nelze načíst.');
		}

		$associatedData = $this->associatedData($owner, $subscription->browserKey, $subscription->subscriptionKey);
		$plaintext = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(
			$subscription->ciphertext,
			$associatedData,
			$subscription->nonce,
			$this->encryptionKey,
		);
		if ($plaintext === false) {
			throw new DomainException('Odběr oznámení nelze načíst.');
		}

		try {
			$payload = json_decode($plaintext, true, flags: JSON_THROW_ON_ERROR);
			$endpoint = $this->endpointPolicy->validateEndpoint($payload['endpoint'] ?? '');
			$p256dh = $payload['keys']['p256dh'] ?? '';
			$auth = $payload['keys']['auth'] ?? '';
			$this->endpointPolicy->validateKeys($p256dh, $auth);
		} catch (\JsonException|DomainException|\TypeError) {
			throw new DomainException('Odběr oznámení nelze načíst.');
		}

		return new WebPushAddress($id, $owner, $endpoint, $p256dh, $auth);
	}


	public function removeInvalid(int $owner, int $id): void
	{
		$this->subscriptions->removeInvalid($owner, $id);
	}


	private function browserKey(#[\SensitiveParameter] string $browserToken): string
	{
		if (preg_match('/^[a-f0-9]{64}$/D', $browserToken) !== 1) {
			throw new DomainException('Registraci zařízení se nepodařilo ověřit.');
		}

		return hash_hmac('sha256', "webpush:browser\0" . $browserToken, $this->identityKey, true);
	}


	private function associatedData(int $owner, string $browserKey, string $subscriptionKey): string
	{
		return "ducktracking:webpush:v1:$owner:" . bin2hex($browserKey) . ':' . bin2hex($subscriptionKey);
	}
}
