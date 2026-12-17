<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Carrier\ZasilkovnaTrackingParser;
use DuckTracking\Model\Shipment\{ShipmentService, ShipmentStatus};
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckRepository, ShipmentTrackingCheckService};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/tracking.php';

final class TrackingRunnerPickupTest extends Tester\TestCase
{
	private Nette\Database\Connection $db;
	private ShipmentService $shipments;
	private ShipmentTrackingCheckRepository $checks;
	private ShipmentTrackingCheckService $service;
	private ZasilkovnaTrackingParser $pack;
	private array $fields;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = temporaryDatabase($container);
		$this->shipments = $container->getByType(ShipmentService::class);
		$this->checks = $container->getByType(ShipmentTrackingCheckRepository::class);
		$this->service = $container->getByType(ShipmentTrackingCheckService::class);
		$this->pack = new ZasilkovnaTrackingParser;
		$this->fields = ['carrier' => 'zasilkovna', 'tracking_number' => 'Z0123', 'tracking_url' => '', 'order_reference' => '', 'pin' => '0001', 'sender' => 'Test', 'label' => ''];
	}


	public function testChangesUpdatePinExpiry(): void
	{
		foreach ([1, 2] as $owner) {
			$ids[$owner] = $this->shipments->save($owner, null, $this->fields);
		}
		$id = $ids[1];
		$deadline = (new DateTimeImmutable('+3 days', new DateTimeZone('Europe/Prague')))->setTime(23, 59, 59);
		$untilDay = $deadline->format('Y-m-d');
		foreach ([$untilDay, $untilDay, $deadline->modify('+1 day')->format('Y-m-d'), $untilDay] as $until) {
			$check = due($this->db, $id, $this->checks);
			$doc = packeta($until);
			Assert::true($this->service->apply($check, $doc, $this->pack->parse($doc, 'Z0123')), 'Apply snapshot.');
		}
		Assert::same(3, $this->db->fetchField("SELECT COUNT(*) FROM shipment_events WHERE source='tracking'"), 'Repeated snapshot, extension and shortening.');
		Assert::same('registered', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $ids[2]), 'Isolate owner.');
		Assert::same($deadline->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), $this->db->fetchField('SELECT expires_at FROM shipment_pickup_credentials WHERE shipment_id=?', $id)->format('Y-m-d H:i:s'), 'Update PIN expiry.');
	}


	public function testManualDeliveryAndUndo(): void
	{
		$id = $this->shipments->save(1, null, $this->fields);
		$deadline = (new DateTimeImmutable('+3 days', new DateTimeZone('Europe/Prague')))->setTime(23, 59, 59);
		$doc = packeta($deadline->format('Y-m-d'));
		$check = due($this->db, $id, $this->checks);
		$this->shipments->receive(1, $id);
		Assert::false($this->service->apply($check, $doc, $this->pack->parse($doc, 'Z0123')), 'Concurrent manual delivery wins.');
		$this->shipments->undoReceipt(1, $id);
		Assert::same($id, $this->checks->next(['zasilkovna'])?->id, 'Resume after undo.');
	}


	public function testHomeDeliveryKeepsTheKnownAddress(): void
	{
		$id = $this->shipments->save(1, null, $this->fields);
		$this->db->query('UPDATE shipments SET pickup_address=? WHERE id=?', 'Ukázková 1, 100 00 Praha', $id);
		$check = due($this->db, $id, $this->checks);
		$doc = packeta(null, status: '3', place: 'CZ Zásilkovna domů HD');

		Assert::true($this->service->apply($check, $doc, $this->pack->parse($doc, 'Z0123')));
		$shipment = $this->db->fetch('SELECT pickup_name, pickup_address, status FROM shipments WHERE id=?', $id);
		Assert::same('Doručení na adresu', $shipment->pickup_name);
		Assert::same('Ukázková 1, 100 00 Praha', $shipment->pickup_address);
		Assert::same('delivered', $shipment->status);
	}


	public function testTransitAddressIsStoredAfterAnUnmappedCheck(): void
	{
		$id = $this->shipments->save(1, null, $this->fields + ['status' => ShipmentStatus::Shipped->value]);
		$this->checks->failed(due($this->db, $id, $this->checks), 'unmapped', 900);
		$document = packeta(null, status: '31', place: 'Testovací výdejna, Ukázková 1', address: "Ukázková 1\n100 00 Praha");

		for ($attempt = 0; $attempt < 2; $attempt++) {
			$check = due($this->db, $id, $this->checks);
			$observations = $this->pack->parse($document, $check->number);
			Assert::true($this->service->apply($check, $document, $observations));
		}

		$shipment = $this->db->fetch('SELECT pickup_name, pickup_address, pickup_until, status FROM shipments WHERE id=?', $id);
		Assert::same('Testovací výdejna', $shipment->pickup_name);
		Assert::same('Ukázková 1, 100 00 Praha', $shipment->pickup_address);
		Assert::same(ShipmentStatus::InTransit->value, $shipment->status);
		Assert::null($shipment->pickup_until);
		$check = $this->db->fetch('SELECT failures, last_error, last_success_at FROM shipment_tracking_checks WHERE shipment_id=?', $id);
		Assert::same(0, $check->failures);
		Assert::null($check->last_error);
		Assert::notNull($check->last_success_at);
		Assert::same(1, $this->db->fetchField("SELECT COUNT(*) FROM shipment_events WHERE source='tracking' AND shipment_id=?", $id));
	}
}

(new TrackingRunnerPickupTest)->run();
