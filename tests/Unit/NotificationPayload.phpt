<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\NotificationDelivery;
use DuckTracking\Model\Notification\NotificationKind;
use DuckTracking\Model\Notification\NotificationPayloadFactory;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class NotificationPayloadTest extends Tester\TestCase
{
	public function testPayloadUsesDeclarativePushFormatAndPrivateShipmentUrl(): void
	{
		$payload = (new NotificationPayloadFactory)
			->create($this->delivery(1, 3107, NotificationKind::ReadyForPickup), 'https://duck.example/app/');
		$data = json_decode($payload->toJson(), true, flags: JSON_THROW_ON_ERROR);

		Assert::same(8030, $data['web_push']);
		Assert::same('DuckTracking', $data['notification']['title']);
		Assert::same('Zásilka je k vyzvednutí', $data['notification']['body']);
		Assert::same('https://duck.example/app/shipments/3107', $data['notification']['navigate']);
		Assert::same($payload->tag, $data['notification']['tag']);
		Assert::same(false, $data['notification']['silent']);
	}


	public function testPayloadOmitsShipmentNumberAndPickupCredential(): void
	{
		$serialized = (new NotificationPayloadFactory)
			->create($this->delivery(71, 72, NotificationKind::NewShipment), 'https://duck.example')
			->toJson();

		Assert::notContains('001234', $serialized);
		Assert::notContains('123456789', $serialized);
		Assert::notContains('pin', strtolower($serialized));
	}


	public function testTestNotificationUsesAStableAlphanumericTopic(): void
	{
		$factory = new NotificationPayloadFactory;
		$first = $factory->createTest('https://duck.example');
		$second = $factory->createTest('https://duck.example/app/');

		Assert::match('~\A[a-f0-9]{32}\z~', $first->tag);
		Assert::same($first->tag, $second->tag);
	}


	/** @dataProvider invalidBaseUrls */
	public function testRequiresHttpsBaseUrl(string $baseUrl): void
	{
		Assert::exception(
			fn() => (new NotificationPayloadFactory)->create($this->delivery(1, 27, NotificationKind::NewShipment), $baseUrl),
			InvalidArgumentException::class,
		);
	}


	/** @dataProvider loopbackBaseUrls */
	public function testAllowsLoopbackHttpOnlyInDevelopment(string $baseUrl): void
	{
		$delivery = $this->delivery(1, 27, NotificationKind::NewShipment);
		Assert::exception(fn() => (new NotificationPayloadFactory)->create($delivery, $baseUrl), InvalidArgumentException::class);
		$payload = (new NotificationPayloadFactory(allowLocalHttp: true))->create($delivery, $baseUrl);
		Assert::same(rtrim($baseUrl, '/') . '/shipments/27', $payload->navigate);
	}


	public function testDevelopmentDoesNotAllowLanHttp(): void
	{
		Assert::exception(
			fn() => (new NotificationPayloadFactory(allowLocalHttp: true))
				->create($this->delivery(1, 27, NotificationKind::NewShipment), 'http://192.168.1.5:8083/'),
			InvalidArgumentException::class,
		);
	}


	protected function loopbackBaseUrls(): array
	{
		return [
			'ipv4' => ['http://127.0.0.1:8083/'],
			'localhost' => ['http://localhost:8083/app/'],
			'ipv6' => ['http://[::1]:8083/'],
		];
	}


	protected function invalidBaseUrls(): array
	{
		return [
			'http' => ['http://duck.example'],
			'relative path' => ['/duck'],
			'credentials' => ['https://user:password@duck.example'],
			'query' => ['https://duck.example?host=evil.example'],
			'fragment' => ['https://duck.example#target'],
			'bare root jump' => ['https://duck.example/app/../another'],
			'encoded root jump' => ['https://duck.example/app/%2e%2e/another'],
			'second authority' => ['https://duck.example//evil.example'],
		];
	}


	private function delivery(int $id, int $shipmentId, NotificationKind $kind): NotificationDelivery
	{
		return new NotificationDelivery($id, 1, $shipmentId, 2, $kind, 0, new DateTimeImmutable('+12 hours'), random_bytes(16));
	}
}

(new NotificationPayloadTest)->run();
