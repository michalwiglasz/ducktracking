<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\PushEndpointPolicy;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class PushEndpointPolicyTest extends Tester\TestCase
{
	/** @dataProvider allowedEndpoints */
	public function testAllowsKnownPushServices(string $endpoint): void
	{
		Assert::same($endpoint, (new PushEndpointPolicy)->validateEndpoint($endpoint));
	}


	public function testCanonicalizesTheEndpointAuthority(): void
	{
		Assert::same(
			'https://fcm.googleapis.com/fcm/send/random-token',
			(new PushEndpointPolicy)->validateEndpoint('https://FCM.GOOGLEAPIS.COM:443/fcm/send/random-token'),
		);
	}


	/** @dataProvider rejectedEndpoints */
	public function testRejectsUnsafeEndpoints(string $endpoint): void
	{
		Assert::exception(
			fn() => (new PushEndpointPolicy)->validateEndpoint($endpoint),
			DomainException::class,
			'Registraci oznámení se nepodařilo ověřit.',
		);
	}


	public function testRequiresValidP256dhAndAuthKeys(): void
	{
		$policy = new PushEndpointPolicy;
		$publicKey = self::base64Url("\x04" . hex2bin('6b17d1f2e12c4247f8bce6e563a440f277037d812deb33a0f4a13945d898c296')
			. hex2bin('4fe342e2fe1a7f9b8ee7eb4a7c0f9e162bce33576b315ececbb6406837bf51f5'));
		$auth = self::base64Url(str_repeat("\x02", 16));
		$policy->validateKeys($publicKey, $auth);

		Assert::exception(
			fn() => $policy->validateKeys(self::base64Url(str_repeat("\x04", 65)), $auth),
			DomainException::class,
		);
		Assert::exception(
			fn() => $policy->validateKeys($publicKey, self::base64Url(str_repeat("\x02", 15))),
			DomainException::class,
		);
		Assert::exception(
			fn() => $policy->validateKeys($publicKey, 'invalid='),
			DomainException::class,
		);
	}


	protected function allowedEndpoints(): array
	{
		return [
			'google' => ['https://fcm.googleapis.com/fcm/send/random-token'],
			'mozilla' => ['https://updates.push.services.mozilla.com/wpush/v2/random-token'],
			'apple' => ['https://web.push.apple.com/random-token'],
			'microsoft' => ['https://wns2-example.notify.windows.com/w/?token=random'],
		];
	}


	protected function rejectedEndpoints(): array
	{
		return [
			'http' => ['http://fcm.googleapis.com/fcm/send/token'],
			'lookalike-host' => ['https://fcm.googleapis.com.attacker.invalid/token'],
			'userinfo' => ['https://fcm.googleapis.com@attacker.invalid/token'],
			'non-standard-port' => ['https://fcm.googleapis.com:8443/token'],
			'local-ip' => ['https://127.0.0.1/token'],
			'fragment' => ['https://fcm.googleapis.com/token#secret'],
			'no-path' => ['https://fcm.googleapis.com'],
			'host-suffix' => ['https://evilnotify.windows.com/token'],
			'whitespace' => ["https://fcm.googleapis.com/a b"],
			'oversized' => ['https://fcm.googleapis.com/' . str_repeat('a', 2050)],
		];
	}


	private static function base64Url(string $value): string
	{
		return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
	}
}

(new PushEndpointPolicyTest)->run();
