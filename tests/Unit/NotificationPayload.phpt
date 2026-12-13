<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Carrier\Ppl;
use DuckTracking\Model\Notification\NotificationDelivery;
use DuckTracking\Model\Notification\NotificationKind;
use DuckTracking\Model\Notification\NotificationPayloadFactory;
use DuckTracking\Model\Shipment\Shipment;
use DuckTracking\Model\Shipment\ShipmentStatus;
use Minishlink\WebPush\Encryption;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class NotificationPayloadTest extends Tester\TestCase
{
	public function testPayloadUsesDeclarativePushFormatAndPrivateShipmentUrl(): void
	{
		$payload = (new NotificationPayloadFactory)
			->create($this->delivery(1, 3107, NotificationKind::ReadyForPickup), $this->shipment(3107), 'https://duck.example/app/');
		$data = json_decode($payload->toJson(), true, flags: JSON_THROW_ON_ERROR);

		Assert::same(8030, $data['web_push']);
		Assert::same('Zásilka od PPL je k vyzvednutí', $data['notification']['title']);
		Assert::same("Ukázkový obchod · Kniha\nBox Centrum, Hlavní 1", $data['notification']['body']);
		Assert::same('https://duck.example/app/shipments/3107', $data['notification']['navigate']);
		Assert::same($payload->tag, $data['notification']['tag']);
		Assert::same(false, $data['notification']['silent']);
	}


	/** @dataProvider titleCases */
	public function testTitleUsesTheSameOptionalSubtitleAsTheCard(NotificationKind $kind, ?string $sender, ?string $label, string $title): void
	{
		$shipment = $this->shipment(27, sender: $sender, label: $label);
		$payload = (new NotificationPayloadFactory)->create($this->delivery(1, 27, $kind), $shipment, 'https://duck.example');
		Assert::same($title, $payload->title);
	}

	protected function titleCases(): array
	{
		return [
			'new with sender' => [NotificationKind::NewShipment, 'Ukázkový obchod', null, 'Nová zásilka od PPL'],
			'pickup with label' => [NotificationKind::ReadyForPickup, null, 'Kniha', 'Zásilka od PPL je k vyzvednutí'],
			'new without subtitle' => [NotificationKind::NewShipment, null, null, 'Nová zásilka'],
			'pickup without subtitle' => [NotificationKind::ReadyForPickup, null, null, 'Zásilka je k vyzvednutí'],
		];
	}

	/** @dataProvider pickupPlaces */
	public function testPickupPlaceUsesOnlyAvailableDistinctParts(ShipmentStatus $status, ?string $name, ?string $address, string $body): void
	{
		$shipment = $this->shipment(27, pickupName: $name, pickupAddress: $address, status: $status);
		$payload = (new NotificationPayloadFactory)->create($this->delivery(1, 27, NotificationKind::NewShipment), $shipment, 'https://duck.example');
		Assert::same($body, $payload->body);
	}

	protected function pickupPlaces(): array
	{
		return [
			'duplicate parts' => [ShipmentStatus::InTransit, 'Box Centrum', 'Box Centrum', "Ukázkový obchod · Kniha\nBox Centrum"],
			'pickup address only' => [ShipmentStatus::ReadyForPickup, null, 'Hlavní 1', "Ukázkový obchod · Kniha\nHlavní 1"],
			'home delivery address' => [ShipmentStatus::InTransit, null, 'Hlavní 1', 'Ukázkový obchod · Kniha'],
			'without a pickup place' => [ShipmentStatus::ReadyForPickup, null, null, 'Ukázkový obchod · Kniha'],
		];
	}

	public function testLongUnicodeDescriptionAndPlaceFitTheCompatiblePayloadSize(): void
	{
		$shipment = $this->shipment(27,
			sender: str_repeat('📦', 255), label: str_repeat('📖', 255),
			pickupName: str_repeat('🏠', 255), pickupAddress: str_repeat('📍', 255));
		$payload = (new NotificationPayloadFactory)->create($this->delivery(1, 27, NotificationKind::ReadyForPickup), $shipment, 'https://duck.example');
		[$description, $place] = explode("\n", $payload->body);
		Assert::contains('📦', $description);
		Assert::contains('🏠', $place);
		Assert::contains('…', $description);
		Assert::contains('…', $place);
		Assert::true(strlen($payload->toJson()) < Encryption::MAX_COMPATIBILITY_PAYLOAD_LENGTH);
	}


	public function testPayloadOmitsShipmentNumberAndPickupCredential(): void
	{
		$serialized = (new NotificationPayloadFactory)
			->create($this->delivery(71, 72, NotificationKind::NewShipment), $this->shipment(72), 'https://duck.example')
			->toJson();

		Assert::notContains('001234', $serialized);
		Assert::notContains('123456789', $serialized);
		Assert::notContains('******', $serialized);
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
			fn() => (new NotificationPayloadFactory)->create($this->delivery(1, 27, NotificationKind::NewShipment), $this->shipment(27), $baseUrl),
			InvalidArgumentException::class,
		);
	}


	/** @dataProvider loopbackBaseUrls */
	public function testAllowsLoopbackHttpOnlyInDevelopment(string $baseUrl): void
	{
		$delivery = $this->delivery(1, 27, NotificationKind::NewShipment);
		$shipment = $this->shipment(27);
		Assert::exception(fn() => (new NotificationPayloadFactory)->create($delivery, $shipment, $baseUrl), InvalidArgumentException::class);
		$payload = (new NotificationPayloadFactory(allowLocalHttp: true))->create($delivery, $shipment, $baseUrl);
		Assert::same(rtrim($baseUrl, '/') . '/shipments/27', $payload->navigate);
	}


	public function testDevelopmentDoesNotAllowLanHttp(): void
	{
		Assert::exception(
			fn() => (new NotificationPayloadFactory(allowLocalHttp: true))
				->create($this->delivery(1, 27, NotificationKind::NewShipment), $this->shipment(27), 'http://192.168.1.5:8083/'),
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

	private function shipment(
		int $id,
		?string $sender = 'Ukázkový obchod',
		?string $label = 'Kniha',
		?string $pickupName = 'Box Centrum',
		?string $pickupAddress = 'Hlavní 1',
		ShipmentStatus $status = ShipmentStatus::ReadyForPickup,
	): Shipment {
		return new Shipment(
			id: $id,
			carrier: new Ppl,
			status: $status,
			trackingNumber: '123456789',
			orderReference: null,
			label: $label,
			sender: $sender,
			trackingUrl: null,
			pickupName: $pickupName,
			pickupAddress: $pickupAddress,
			pickupUntil: null,
			estimatedDeliveryAt: null,
			deliveryWindowStart: null,
			deliveryWindowEnd: null,
			lastNoticeAt: null,
			statusBeforeDelivery: null,
			currentNotice: null,
			codeMask: '******',
		);
	}
}

(new NotificationPayloadTest)->run();
