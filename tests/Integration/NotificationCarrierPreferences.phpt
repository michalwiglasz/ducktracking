<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\{NotificationDeliveryRepository, NotificationDeliveryService, NotificationKind, NotificationPayloadFactory, NotificationPreferenceService, NotificationPushTransport, NotificationTransportOutcome, NotificationTransportResult, WebPushAddress, WebPushSubscriptionService};
use DuckTracking\Model\Shipment\{ShipmentRepository, ShipmentService, ShipmentStatus};
use Minishlink\WebPush\VAPID;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class CarrierPreferenceTransportStub implements NotificationPushTransport
{
	public int $sent = 0;


	public function send(#[SensitiveParameter] WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult
	{
		$this->sent++;
		return new NotificationTransportResult(NotificationTransportOutcome::Accepted);
	}
}


final class NotificationCarrierPreferencesTest extends Tester\TestCase
{
	private Connection $db;
	private int $owner;
	private int $shipmentId;
	private ShipmentService $shipments;
	private NotificationPreferenceService $preferences;
	private NotificationDeliveryService $deliveries;
	private CarrierPreferenceTransportStub $transport;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = $container->getByType(Connection::class);
		$this->owner = (new TestAccounts($this->db))->owner;
		$this->shipments = $container->getByType(ShipmentService::class);
		$this->shipmentId = $this->shipments->save($this->owner, null, pplShipmentFields());
		$this->preferences = $container->getByType(NotificationPreferenceService::class);
		$subscriptions = $container->getByType(WebPushSubscriptionService::class);
		$subscriptions->register($this->owner, bin2hex(random_bytes(32)), [
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . bin2hex(random_bytes(16)),
			'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
		], 'https://duck.example.org');
		$this->transport = new CarrierPreferenceTransportStub;
		$this->deliveries = new NotificationDeliveryService(
			$container->getByType(NotificationDeliveryRepository::class),
			$subscriptions,
			$this->preferences,
			$container->getByType(ShipmentRepository::class),
			$this->transport,
			new NotificationPayloadFactory,
			enabled: true,
			allowTestDeliveries: true,
		);
	}


	/** @dataProvider automaticQueueCases */
	public function testOnlyAllowedCarriersEnterTheAutomaticQueue(?ShipmentStatus $before, ShipmentStatus $after, string $disabledCarrier, int $count): void
	{
		$this->preferences->save($this->owner, true, true, [$disabledCarrier]);
		$ids = $this->deliveries->enqueue($this->owner, $this->shipmentId, $before, $after, null);
		Assert::count($count, $ids);
	}


	protected function automaticQueueCases(): array
	{
		return [
			'new shipment from excluded carrier' => [null, ShipmentStatus::Registered, 'ppl', 0],
			'new shipment from allowed carrier' => [null, ShipmentStatus::Registered, 'dpd', 1],
			'pickup from excluded carrier' => [ShipmentStatus::InTransit, ShipmentStatus::ReadyForPickup, 'ppl', 0],
			'pickup from allowed carrier' => [ShipmentStatus::InTransit, ShipmentStatus::ReadyForPickup, 'dpd', 1],
		];
	}


	public function testDisablingCarrierStopsAlreadyQueuedDelivery(): void
	{
		$this->preferences->save($this->owner, true, false);
		$ids = $this->deliveries->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		Assert::count(1, $ids);
		$this->preferences->save($this->owner, true, false, ['ppl']);

		$report = $this->deliveries->dispatch($ids);
		$result = $this->db->fetch('SELECT state, attempts, last_error_code FROM notification_deliveries WHERE user_id=? AND id=?', $this->owner, $ids[0]);
		Assert::same(1, $report->skipped);
		Assert::same(0, $this->transport->sent);
		Assert::same('disabled', $result->state);
		Assert::same(0, $result->attempts);
		Assert::same('carrier_preference_disabled', $result->last_error_code);
	}


	public function testDeliveryUsesCurrentCarrierAfterShipmentEdit(): void
	{
		$this->preferences->save($this->owner, true, false, ['dpd']);
		$ids = $this->deliveries->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		Assert::count(1, $ids);
		$this->shipments->save($this->owner, $this->shipmentId, array_replace(pplShipmentFields(), ['carrier' => 'dpd']));

		$report = $this->deliveries->dispatch($ids);
		Assert::same(1, $report->skipped);
		Assert::same(0, $this->transport->sent);
	}


	public function testExplicitDebugDeliveryBypassesCarrierPreference(): void
	{
		$this->preferences->save($this->owner, true, true, ['ppl']);
		$ids = $this->deliveries->enqueueTest($this->owner, $this->shipmentId, NotificationKind::NewShipment);
		Assert::count(1, $ids);

		$report = $this->deliveries->dispatch($ids);
		Assert::same(1, $report->sent);
		Assert::same(1, $this->transport->sent);
	}
}

(new NotificationCarrierPreferencesTest)->run();
