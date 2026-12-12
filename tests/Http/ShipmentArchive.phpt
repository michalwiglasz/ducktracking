<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/Browser.php';

test('Převzetí, hranice archivu a obnova zásilky', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$events = $container->getByType(DuckTracking\Model\Shipment\ShipmentEventService::class);
	$codes = $container->getByType(DuckTracking\Model\Shipment\PickupCredentialService::class);
	$browser = new Browser($container);
	$browser->login($accounts);

	$fields = pplShipmentFields();
	$shipmentId = $service->save($owner, null, $fields);
	$detail = '/shipments/' . $shipmentId;
	$receive = $detail . '/receive';

	[$status] = $browser->request([], $receive);
	Assert::true(str_contains($status,'303') && $shipments->owned($owner, $shipmentId)->status->value === 'delivered', 'Převzetí přes presenter.');
	// Freeze MariaDB time on this connection to exercise the exact 72-hour boundary.
	$db->exec('SET timestamp = UNIX_TIMESTAMP()');
	$age = $db->prepare('UPDATE shipments SET status_at=UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id=?');
	$age->execute([$shipmentId]);
	Assert::true(in_array($shipmentId, array_column($shipments->overview($owner), 'id')), 'Přesně 72 hodin patří do přehledu.');
	$db->prepare('UPDATE shipments SET status_at=status_at - INTERVAL 1 SECOND WHERE id=?')->execute([$shipmentId]);
	Assert::false(in_array($shipmentId, array_column($shipments->overview($owner), 'id')), 'Archivovaná zásilka v přehledu.');
	Assert::false(in_array($shipmentId, array_column($shipments->archive($otherOwner), 'id')), 'Archiv cizího účtu.');
	[$archiveStatus, $archivePage] = $browser->request(null, '/shipments/archive');
	Assert::true(str_contains($archiveStatus, '200') && str_contains($archivePage, $detail . '/undo'), 'Archiv a akce zásilky.');
	$db->exec('SET timestamp = DEFAULT');
	$db->prepare('UPDATE shipments SET status_at=UTC_TIMESTAMP() WHERE id=?')->execute([$shipmentId]);
	$undo = $detail . '/undo';
	[, $page] = $browser->request();
	Assert::true(str_contains($page, $undo) && !str_contains($page, '001234'), 'Uzavřená zásilka skryje PIN a nabídne vrácení.');
	Assert::exception(fn() => $service->undoReceipt($otherOwner, $shipmentId), DomainException::class);
	[$status] = $browser->request([], $undo);
	Assert::true(str_contains($status, '303') && $shipments->owned($owner, $shipmentId)->status->value === 'registered'
		&& $codes->reveal($owner, $shipmentId) === '001234', 'Obnovení předchozí fáze a PINu.');
	$service->undoReceipt($owner, $shipmentId);
	$service->receive($owner, $shipmentId);
	Assert::same(4, count($events->history($owner, $shipmentId)), 'Historie opakovaného potvrzení.');
});
