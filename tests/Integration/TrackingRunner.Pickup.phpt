<?php
declare(strict_types=1);

use DuckTracking\Model\Carrier\ZasilkovnaTrackingParser;
use DuckTracking\Model\Shipment\ShipmentService;
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckRepository, ShipmentTrackingCheckService};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/tracking.php';

test('Prodloužení, zkrácení a obnova kontrol po zrušení převzetí', function (): void {
	$container = developmentContainer();
	$db = temporaryDatabase($container);
	$shipments = $container->getByType(ShipmentService::class);
	$checks = $container->getByType(ShipmentTrackingCheckRepository::class);
	$service = $container->getByType(ShipmentTrackingCheckService::class);
	$pack = new ZasilkovnaTrackingParser;
	$fields = ['carrier' => 'zasilkovna', 'tracking_number' => 'Z0123', 'tracking_url' => '', 'order_reference' => '', 'pin' => '0001', 'sender' => 'Test', 'label' => ''];
	foreach ([1, 2] as $owner) {
		$ids[$owner] = $shipments->save($owner, null, $fields);
	}
	$id = $ids[1];
	$deadline = (new DateTimeImmutable('+3 days', new DateTimeZone('Europe/Prague')))->setTime(23, 59, 59);
	$untilDay = $deadline->format('Y-m-d');
	foreach ([$untilDay, $untilDay, $deadline->modify('+1 day')->format('Y-m-d'), $untilDay] as $until) {
		$check = due($db, $id, $checks);
		$doc = packeta($until);
		Assert::true($service->apply($check, $doc, $pack->parse($doc, 'Z0123')), 'Apply snapshot.');
	}
	Assert::same(3, $db->fetchField("SELECT COUNT(*) FROM shipment_events WHERE source='tracking'"), 'Repeated snapshot, extension and shortening.');
	Assert::same('registered', $db->fetchField('SELECT status FROM shipments WHERE id=?', $ids[2]), 'Isolate owner.');
	Assert::true($db->fetchField('SELECT expires_at FROM shipment_pickup_credentials WHERE shipment_id=?', $id)->format('Y-m-d H:i:s') === $deadline->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'), 'Update PIN expiry.');
	$check = due($db, $id, $checks);
	$shipments->receive(1, $id);
	Assert::false($service->apply($check, $doc, $pack->parse($doc, 'Z0123')), 'Concurrent manual delivery wins.');
	$shipments->undoReceipt(1, $id);
	Assert::same($id, $checks->next(['zasilkovna'])?->id, 'Resume after undo.');
});
