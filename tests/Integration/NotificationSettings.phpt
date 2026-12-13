<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\NotificationPreferenceRepository;
use DuckTracking\Model\Notification\NotificationPreferenceService;
use DuckTracking\Model\Notification\PushEndpointPolicy;
use DuckTracking\Model\Notification\WebPushSubscriptionRepository;
use DuckTracking\Model\Notification\WebPushSubscriptionService;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class NotificationSettingsTest extends Tester\TestCase
{
	private const BaseUrl = 'https://duck.example.org/app/';

	private Connection $db;
	private int $owner;
	private int $other;
	private string $key;
	private NotificationPreferenceService $preferences;
	private WebPushSubscriptionService $subscriptions;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = $container->getByType(Connection::class);
		$accounts = new TestAccounts($this->db);
		$this->owner = $accounts->owner;
		$this->other = $accounts->other;
		$this->key = $container->getParameter('secretKey');
		$this->preferences = new NotificationPreferenceService(new NotificationPreferenceRepository($this->db));
		$this->subscriptions = new WebPushSubscriptionService(
			new WebPushSubscriptionRepository($this->db),
			new PushEndpointPolicy,
			$this->key,
		);
	}


	public function testPreferencesDefaultToDisabledAndAreOwnerScoped(): void
	{
		Assert::same(false, $this->preferences->get($this->owner)->newShipment);
		Assert::same(false, $this->preferences->get($this->owner)->readyForPickup);

		$this->preferences->save($this->owner, true, false);

		Assert::same(true, $this->preferences->get($this->owner)->newShipment);
		Assert::same(false, $this->preferences->get($this->owner)->readyForPickup);
		Assert::same(false, $this->preferences->get($this->other)->newShipment);
	}


	public function testSubscriptionIsEncryptedAndCanBeReadOnlyByItsOwner(): void
	{
		$token = bin2hex(random_bytes(32));
		$payload = self::payload('test-' . bin2hex(random_bytes(8)));
		$this->subscriptions->register($this->owner, $token, $payload, self::BaseUrl);

		Assert::same(true, $this->subscriptions->isRegistered($this->owner, $token));
		Assert::same(false, $this->subscriptions->isRegistered($this->other, $token));
		$id = $this->subscriptions->idsForOwner($this->owner)[0];
		$address = $this->subscriptions->getForDelivery($this->owner, $id);
		$row = $this->db->fetch('SELECT * FROM web_push_subscriptions WHERE id = ?', $id);

		Assert::same($payload['endpoint'], $address?->endpoint);
		Assert::same($payload['keys']['p256dh'], $address?->p256dh);
		Assert::same($payload['keys']['auth'], $address?->auth);
		Assert::same(self::BaseUrl, $address?->baseUrl);
		Assert::same(null, $this->subscriptions->getForDelivery($this->other, $id));
		Assert::notContains($payload['endpoint'], $row->ciphertext);
		Assert::notContains($payload['keys']['p256dh'], $row->ciphertext);
		Assert::notContains($payload['keys']['auth'], $row->ciphertext);
		Assert::notContains(self::BaseUrl, $row->ciphertext);
		Assert::notContains($token, $row->ciphertext);
		Assert::notContains($payload['endpoint'], $row->subscription_key);
	}


	public function testLegacySubscriptionCanBeRefreshedWithoutReassigningIt(): void
	{
		$token = bin2hex(random_bytes(32));
		$payload = self::payload('legacy-' . bin2hex(random_bytes(8)));
		$this->subscriptions->register($this->owner, $token, $payload, self::BaseUrl);
		$id = $this->subscriptions->idsForOwner($this->owner)[0];
		$row = $this->db->fetch('SELECT browser_key, subscription_key FROM web_push_subscriptions WHERE id = ?', $id);
		$key = hash_hkdf('sha256', $this->key, SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, 'ducktracking:webpush-subscriptions:v1');
		$nonce = random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_NPUBBYTES);
		$associatedData = "ducktracking:webpush:v1:$this->owner:" . bin2hex($row->browser_key) . ':' . bin2hex($row->subscription_key);
		$ciphertext = sodium_crypto_aead_xchacha20poly1305_ietf_encrypt(json_encode($payload, JSON_THROW_ON_ERROR), $associatedData, $nonce, $key);
		$this->db->query('UPDATE web_push_subscriptions SET nonce=?, ciphertext=? WHERE id=?', $nonce, $ciphertext, $id);

		Assert::false($this->subscriptions->isRegistered($this->owner, $token));
		Assert::null($this->subscriptions->getForDelivery($this->owner, $id));

		$this->subscriptions->register($this->owner, $token, $payload, self::BaseUrl);
		Assert::same([$id], $this->subscriptions->idsForOwner($this->owner));
		Assert::same(self::BaseUrl, $this->subscriptions->getForDelivery($this->owner, $id)?->baseUrl);
	}


	public function testSameBrowserCannotBeReassignedToAnotherAccount(): void
	{
		$token = bin2hex(random_bytes(32));
		$this->subscriptions->register($this->owner, $token, self::payload('first-' . bin2hex(random_bytes(8))), self::BaseUrl);

		Assert::exception(
			fn() => $this->subscriptions->register($this->other, $token, self::payload('second-' . bin2hex(random_bytes(8))), self::BaseUrl),
			DomainException::class,
			'Odběr oznámení je už připojený k jinému zařízení nebo účtu.',
		);

		Assert::same(true, $this->subscriptions->isRegistered($this->owner, $token));
		Assert::same(false, $this->subscriptions->isRegistered($this->other, $token));
	}


	public function testExistingEndpointCannotBeReboundToANewBrowserToken(): void
	{
		$firstToken = bin2hex(random_bytes(32));
		$secondToken = bin2hex(random_bytes(32));
		$payload = self::payload('same-endpoint-' . bin2hex(random_bytes(8)));
		$this->subscriptions->register($this->owner, $firstToken, $payload, self::BaseUrl);

		Assert::exception(
			fn() => $this->subscriptions->register($this->owner, $secondToken, $payload, self::BaseUrl),
			DomainException::class,
			'Odběr oznámení je už připojený k jinému zařízení nebo účtu.',
		);

		Assert::same(true, $this->subscriptions->isRegistered($this->owner, $firstToken));
		Assert::same(false, $this->subscriptions->isRegistered($this->owner, $secondToken));
		Assert::count(1, $this->subscriptions->idsForOwner($this->owner));
	}


	public function testRegistrationIsIdempotentAndRotatesTheOldSubscription(): void
	{
		$token = bin2hex(random_bytes(32));
		$endpointSuffix = bin2hex(random_bytes(8));
		$this->subscriptions->register($this->owner, $token, self::payload('same-' . $endpointSuffix), self::BaseUrl);
		$originalIds = $this->subscriptions->idsForOwner($this->owner);
		$this->subscriptions->register($this->owner, $token, self::payload('same-' . $endpointSuffix), self::BaseUrl);
		Assert::same($originalIds, $this->subscriptions->idsForOwner($this->owner));

		$this->subscriptions->register($this->owner, $token, self::payload('rotated-' . $endpointSuffix), self::BaseUrl);
		Assert::count(1, $this->subscriptions->idsForOwner($this->owner));
		Assert::notSame($originalIds[0], $this->subscriptions->idsForOwner($this->owner)[0]);
	}


	public function testDisconnectAndInvalidationAreOwnerScoped(): void
	{
		$token = bin2hex(random_bytes(32));
		$this->subscriptions->register($this->owner, $token, self::payload('disconnect-' . bin2hex(random_bytes(8))), self::BaseUrl);
		$id = $this->subscriptions->idsForOwner($this->owner)[0];

		$this->subscriptions->removeInvalid($this->other, $id);
		Assert::same(true, $this->subscriptions->isRegistered($this->owner, $token));

		$this->subscriptions->disconnect($this->other, $token);
		Assert::same(true, $this->subscriptions->isRegistered($this->owner, $token));

		$this->subscriptions->disconnect($this->owner, $token);
		Assert::same(false, $this->subscriptions->isRegistered($this->owner, $token));
		Assert::same(null, $this->subscriptions->getForDelivery($this->owner, $id));
	}


	public function testRejectsMalformedBrowserTokenAndPayload(): void
	{
		Assert::exception(
			fn() => $this->subscriptions->register($this->owner, 'short', self::payload('invalid-' . bin2hex(random_bytes(8))), self::BaseUrl),
			DomainException::class,
			'Registraci zařízení se nepodařilo ověřit.',
		);
		Assert::exception(
			fn() => $this->subscriptions->register($this->owner, bin2hex(random_bytes(32)), ['endpoint' => 'https://fcm.googleapis.com/token', 'keys' => 'invalid'], self::BaseUrl),
			DomainException::class,
			'Registraci oznámení se nepodařilo ověřit.',
		);
		Assert::exception(
			fn() => $this->subscriptions->register($this->owner, bin2hex(random_bytes(32)), ['endpoint' => 'https://fcm.googleapis.com/token', 'keys' => ['p256dh' => str_repeat('A', 5000), 'auth' => 'x']], self::BaseUrl),
			DomainException::class,
			'Registraci oznámení se nepodařilo ověřit.',
		);
	}


	private static function payload(string $path): array
	{
		return [
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . $path,
			'keys' => [
				'p256dh' => self::base64Url("\x04" . hex2bin('6b17d1f2e12c4247f8bce6e563a440f277037d812deb33a0f4a13945d898c296')
					. hex2bin('4fe342e2fe1a7f9b8ee7eb4a7c0f9e162bce33576b315ececbb6406837bf51f5')),
				'auth' => self::base64Url(str_repeat("\x04", 16)),
			],
		];
	}


	private static function base64Url(string $value): string
	{
		return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
	}
}

(new NotificationSettingsTest)->run();
