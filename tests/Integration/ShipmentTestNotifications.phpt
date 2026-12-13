<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\{NotificationDeliveryRepository, NotificationDeliveryService, NotificationKind, NotificationPayloadFactory, NotificationPreferenceService, NotificationPushTransport, NotificationTransportOutcome, NotificationTransportResult, WebPushAddress, WebPushSubscriptionService};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Minishlink\WebPush\VAPID;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/ShipmentTestCase.php';

final class ShipmentTestPushTransport implements NotificationPushTransport
{
	public array $calls = [];


	public function send(WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult
	{
		$this->calls[] = [$address->owner, $topic, json_decode($payload, true, flags: JSON_THROW_ON_ERROR)];
		return new NotificationTransportResult(NotificationTransportOutcome::Accepted);
	}
}


final class ShipmentTestNotificationsTest extends ShipmentTestCase
{
	private int $shipmentId;
	private WebPushSubscriptionService $subscriptions;
	private NotificationPreferenceService $preferences;
	private ShipmentTestPushTransport $transport;


	protected function setUp(): void
	{
		parent::setUp();
		$this->shipmentId = $this->service->save($this->owner, null, shipmentFields());
		$this->subscriptions = $this->container->getByType(WebPushSubscriptionService::class);
		$this->preferences = $this->container->getByType(NotificationPreferenceService::class);
		$this->transport = new ShipmentTestPushTransport;
		$this->registerDevice($this->owner);
	}

	/** @dataProvider kinds */
	public function testSendsOrdinaryShipmentPayloadWithoutChangingTheShipment(NotificationKind $kind, string $title): void
	{
		$this->connection->query('UPDATE shipments SET pickup_name=?, pickup_address=? WHERE id=? AND user_id=?',
			'Ukázkový box', 'Hlavní 1', $this->shipmentId, $this->owner);
		$this->registerDevice($this->otherOwner);
		$service = $this->deliveryService(debug: true);
		$historyCount = count($this->events->history($this->owner, $this->shipmentId));
		$ids = $service->enqueueTest($this->owner, $this->shipmentId, $kind);

		Assert::count(1, $ids);
		Assert::count(0, $this->transport->calls);
		Assert::same(1, $service->dispatch($ids)->sent);
		[[$owner, $topic, $payload]] = $this->transport->calls;
		Assert::same($this->owner, $owner);
		Assert::same(8030, $payload['web_push']);
		Assert::same($title, $payload['notification']['title']);
		Assert::same("Alza · První objednávka\nUkázkový box, Hlavní 1", $payload['notification']['body']);
		Assert::same('https://duck.example.org/app/shipments/' . $this->shipmentId, $payload['notification']['navigate']);
		Assert::same($payload['notification']['tag'], $topic);
		Assert::same(ShipmentStatus::Registered, $this->shipments->owned($this->owner, $this->shipmentId)->status);
		Assert::count($historyCount, $this->events->history($this->owner, $this->shipmentId));
	}

	protected function kinds(): array
	{
		return [
			'new shipment' => [NotificationKind::NewShipment, 'Nová zásilka od Alza'],
			'ready for pickup' => [NotificationKind::ReadyForPickup, 'Zásilka od Alza je k vyzvednutí'],
		];
	}

	public function testRepeatedTestsDoNotDeduplicateRealDeliveries(): void
	{
		$service = $this->deliveryService(debug: true);
		$this->preferences->save($this->owner, true, false);
		$first = $service->enqueueTest($this->owner, $this->shipmentId, NotificationKind::NewShipment);
		$second = $service->enqueueTest($this->owner, $this->shipmentId, NotificationKind::NewShipment);
		$real = $service->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);

		Assert::count(3, array_unique([...$first, ...$second, ...$real]));
		Assert::same([], $service->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null));
		Assert::same(3, $service->dispatch([...$first, ...$second, ...$real])->sent);
		Assert::count(3, array_unique(array_column($this->transport->calls, 1)));
	}

	public function testDebugIsRequiredToQueueAndDispatchATest(): void
	{
		$production = $this->deliveryService(debug: false);
		Assert::same([], $production->enqueueTest($this->owner, $this->shipmentId, NotificationKind::NewShipment));
		$ids = $this->deliveryService(debug: true)->enqueueTest($this->owner, $this->shipmentId, NotificationKind::NewShipment);
		Assert::count(1, $ids);
		Assert::same(1, $production->dispatch($ids)->skipped);
		Assert::same('test_delivery_disabled', $this->connection->fetchField('SELECT last_error_code FROM notification_deliveries WHERE id=?', $ids[0]));
		Assert::same([], $this->transport->calls);
	}

	private function registerDevice(int $owner): void
	{
		$this->subscriptions->register($owner, bin2hex(random_bytes(32)), [
			'endpoint' => 'https://web.push.apple.com/' . bin2hex(random_bytes(16)),
			'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
		], 'https://duck.example.org/app/');
	}

	private function deliveryService(bool $debug): NotificationDeliveryService
	{
		return new NotificationDeliveryService(
			$this->container->getByType(NotificationDeliveryRepository::class),
			$this->subscriptions,
			$this->preferences,
			$this->shipments,
			$this->transport,
			new NotificationPayloadFactory,
			enabled: true,
			allowTestDeliveries: $debug,
		);
	}
}

(new ShipmentTestNotificationsTest)->run();
