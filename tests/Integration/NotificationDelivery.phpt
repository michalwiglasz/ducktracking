<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\{NotificationDeliveryRepository, NotificationDeliveryService, NotificationPayloadFactory, NotificationPreferenceService, NotificationPushTransport, NotificationTransportOutcome, NotificationTransportResult, WebPushAddress, WebPushSubscriptionService};
use DuckTracking\Database\MariaDbDriver;
use DuckTracking\Model\Shipment\ShipmentRepository;
use DuckTracking\Model\Shipment\ShipmentService;
use DuckTracking\Model\Shipment\ShipmentStatus;
use Minishlink\WebPush\VAPID;
use Nette\Database\Connection;
use Nette\DI\Container;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/notifications.php';

final class NotificationDeliveryTransportStub implements NotificationPushTransport
{
	public array $calls = [];

	public function __construct(private NotificationTransportResult $result) {}


	public function send(#[SensitiveParameter] WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult
	{
		$this->calls[] = [$address->owner, $address->id, $payload, $ttl, $topic, $timeout];
		return $this->result;
	}
}


final class NotificationDeliveryTest extends Tester\TestCase
{
	private Container $container;
	private Connection $db;
	private int $owner;
	private int $shipmentId;
	private NotificationPreferenceService $preferences;
	private WebPushSubscriptionService $subscriptions;
	private NotificationDeliveryRepository $deliveries;
	private ShipmentRepository $shipments;


	protected function setUp(): void
	{
		$this->container = developmentContainer();
		$this->db = $this->container->getByType(Connection::class);
		$this->owner = (new TestAccounts($this->db))->owner;
		$this->preferences = $this->container->getByType(NotificationPreferenceService::class);
		$this->subscriptions = $this->container->getByType(WebPushSubscriptionService::class);
		$this->deliveries = $this->container->getByType(NotificationDeliveryRepository::class);
		$this->shipments = $this->container->getByType(ShipmentRepository::class);
		$this->shipmentId = $this->container->getByType(ShipmentService::class)->save($this->owner, null, [
			'carrier' => 'ppl', 'tracking_number' => 'SYNTH-123', 'order_reference' => '', 'label' => '', 'sender' => '', 'tracking_url' => '', 'pin' => '',
		]);
	}


	public function testNewShipmentIsQueuedPerOwnerSubscriptionAndSent(): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, true, true);
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		Assert::count(1, $ids);

		$otherUser = (new TestAccounts($this->db))->other;
		$this->preferences->save($otherUser, true, true);
		Assert::same([], $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($otherUser, $this->shipmentId, null, ShipmentStatus::Registered, null));

		$transport = new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted));
		$report = $this->service($transport)->dispatch($ids, microtime(true) + 2);
		$row = $this->db->fetch('SELECT * FROM notification_deliveries WHERE id=?', $ids[0]);
		Assert::same(1, $report->sent);
		Assert::same('sent', $row->state);
		Assert::same(1, $row->attempts);
		Assert::notNull($row->finished_at);
		Assert::same($this->owner, $transport->calls[0][0]);
		Assert::contains('/shipments/' . $this->shipmentId, $transport->calls[0][2]);
		Assert::notContains('SYNTH-123', $transport->calls[0][2]);
		$payload = json_decode($transport->calls[0][2], true, flags: JSON_THROW_ON_ERROR);
		Assert::same('Nová zásilka: PPL', $payload['notification']['title']);
		Assert::same('PPL', $payload['notification']['body']);
		Assert::same($transport->calls[0][4], $payload['notification']['tag']);
		Assert::same('https://duck.example.org/app/shipments/' . $this->shipmentId, $payload['notification']['navigate']);
	}


	public function testTwoDevicesReceiveLinksForTheirOwnOriginsAndPaths(): void
	{
		$this->registerDevice($this->owner, 'https://one.example.org');
		$this->registerDevice($this->owner, 'https://two.example.org:8443/duck/');
		$this->preferences->save($this->owner, true, false);
		$transport = new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted));
		$service = $this->service($transport);
		$ids = $service->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		Assert::count(2, $ids);
		Assert::same(2, $service->dispatch($ids)->sent);
		Assert::same([
			'https://one.example.org/shipments/' . $this->shipmentId,
			'https://two.example.org:8443/duck/shipments/' . $this->shipmentId,
		], array_map(static fn(array $call) => json_decode($call[2], true, flags: JSON_THROW_ON_ERROR)['notification']['navigate'], $transport->calls));
	}


	public function testTemporaryFailureIsDeferredWithoutLoggingProviderDetails(): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, true, false);
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		$transport = new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::TemporaryFailure, 60));

		$report = $this->service($transport)->dispatch($ids, microtime(true) + 2);
		$row = $this->db->fetch('SELECT * FROM notification_deliveries WHERE id=?', $ids[0]);
		Assert::same(0, $report->sent);
		Assert::same(0, $report->failed);
		Assert::same(1, $row->attempts);
		Assert::same('pending', $row->state);
		Assert::same('temporary_push_error', $row->last_error_code);
		Assert::same(null, $row->lease_token);
		Assert::same(null, $row->finished_at);
	}


	/** @dataProvider readyOnCreationCases */
	public function testReadyOnCreationUsesOneRelevantPreference(bool $newShipment, bool $readyForPickup, bool $expired, ?string $expectedKind): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, $newShipment, $readyForPickup);
		$pickupUntil = $expired ? new DateTimeImmutable('-1 day') : new DateTimeImmutable('+1 day');
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::ReadyForPickup, $pickupUntil);

		if ($expectedKind === null) {
			Assert::same([], $ids);
			return;
		}
		Assert::count(1, $ids);
		Assert::same($expectedKind, $this->db->fetchField('SELECT kind FROM notification_deliveries WHERE id=?', $ids[0]));
	}


	protected function readyOnCreationCases(): array
	{
		return [
			'both preferences off' => [false, false, false, null],
			'only new shipment enabled' => [true, false, false, 'new_shipment'],
			'only ready enabled' => [false, true, false, 'ready_for_pickup'],
			'ready takes precedence' => [true, true, false, 'ready_for_pickup'],
			'expired pickup falls back to new shipment' => [true, true, true, 'new_shipment'],
		];
	}


	public function testCurrentPreferenceAndPickupStateAreCheckedBeforeSending(): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, true, true);
		$pickupUntil = new DateTimeImmutable('+1 day');
		$this->db->query('UPDATE shipments SET status=?, pickup_until=? WHERE user_id=? AND id=?',
			ShipmentStatus::ReadyForPickup->value, $pickupUntil, $this->owner, $this->shipmentId);
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, ShipmentStatus::InTransit, ShipmentStatus::ReadyForPickup, $pickupUntil);
		$this->preferences->save($this->owner, true, false);
		$transport = new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted));

		$report = $this->service($transport)->dispatch($ids, microtime(true) + 2);
		$row = $this->db->fetch('SELECT * FROM notification_deliveries WHERE id=?', $ids[0]);
		Assert::same(1, $report->skipped);
		Assert::same([], $transport->calls);
		Assert::same('disabled', $row->state);
	}


	public function testPickupDeliveryIsDiscardedWhenShipmentLeavesPickupState(): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, false, true);
		$pickupUntil = new DateTimeImmutable('+1 day');
		$this->db->query('UPDATE shipments SET status=?, pickup_until=? WHERE user_id=? AND id=?',
			ShipmentStatus::ReadyForPickup->value, $pickupUntil, $this->owner, $this->shipmentId);
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, ShipmentStatus::InTransit, ShipmentStatus::ReadyForPickup, $pickupUntil);
		$this->db->query('UPDATE shipments SET status=? WHERE user_id=? AND id=?', ShipmentStatus::InTransit->value, $this->owner, $this->shipmentId);
		$transport = new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted));

		$report = $this->service($transport)->dispatch($ids, microtime(true) + 2);
		$row = $this->db->fetch('SELECT * FROM notification_deliveries WHERE id=?', $ids[0]);
		Assert::same(1, $report->skipped);
		Assert::same([], $transport->calls);
		Assert::same('disabled', $row->state);
	}


	public function testReservationAndStaleLeaseCannotCompleteNewReservation(): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, true, false);
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		$firstToken = random_bytes(16);
		$first = $this->deliveries->claimNext($firstToken, 30, $ids);
		Assert::notNull($first);

		$secondConnection = new Connection(
			$this->container->getParameter('dsn'),
			$this->container->getParameter('dbUser'),
			$this->container->getParameter('dbPassword'),
			['driverClass' => MariaDbDriver::class, \PDO::ATTR_EMULATE_PREPARES => false],
		);
		$secondDeliveries = new NotificationDeliveryRepository($secondConnection);
		Assert::same(null, $secondDeliveries->claimNext(random_bytes(16), 30, $ids));

		$this->db->query('UPDATE notification_deliveries SET lease_until=UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE id=?', $ids[0]);
		$secondToken = random_bytes(16);
		$second = $secondDeliveries->claimNext($secondToken, 30, $ids);
		Assert::notNull($second);
		Assert::same(false, $this->deliveries->finish($first, \DuckTracking\Model\Notification\NotificationDeliveryState::Sent, attempted: true));
		Assert::same(true, $secondDeliveries->finish($second, \DuckTracking\Model\Notification\NotificationDeliveryState::Sent, attempted: true));
		Assert::same('sent', $this->db->fetchField('SELECT state FROM notification_deliveries WHERE id=?', $ids[0]));
		Assert::same(1, $this->db->fetchField('SELECT attempts FROM notification_deliveries WHERE id=?', $ids[0]));
	}


	public function testExpiredSubscriptionIsRemovedOnlyAfterLeaseCompletes(): void
	{
		$this->registerDevice($this->owner);
		$this->preferences->save($this->owner, true, false);
		$subscriptionId = $this->subscriptions->idsForOwner($this->owner)[0];
		$ids = $this->service(new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::Accepted)))
			->enqueue($this->owner, $this->shipmentId, null, ShipmentStatus::Registered, null);
		$transport = new NotificationDeliveryTransportStub(new NotificationTransportResult(NotificationTransportOutcome::ExpiredSubscription));

		$report = $this->service($transport)->dispatch($ids, microtime(true) + 2);
		Assert::same(1, $report->skipped);
		Assert::count(0, $this->subscriptions->idsForOwner($this->owner));
		Assert::same(null, $this->subscriptions->getForDelivery($this->owner, $subscriptionId));
	}


	private function registerDevice(int $owner, string $baseUrl = 'https://duck.example.org/app/'): void
	{
		$keys = VAPID::createVapidKeys();
		$this->subscriptions->register($owner, bin2hex(random_bytes(32)), [
			'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . bin2hex(random_bytes(16)),
			'keys' => ['p256dh' => $keys['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
		], $baseUrl);
	}


	private function service(NotificationPushTransport $transport): NotificationDeliveryService
	{
		return new NotificationDeliveryService(
			$this->deliveries,
			$this->subscriptions,
			$this->preferences,
			$this->shipments,
			$transport,
			new NotificationPayloadFactory,
			true,
		);
	}
}

(new NotificationDeliveryTest)->run();
