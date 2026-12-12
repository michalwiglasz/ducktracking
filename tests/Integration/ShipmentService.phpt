<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

test('Ruční evidence, oprávnění, duplicity a historie', function (): void {
	$container = developmentContainer();
	$connection = $container->getByType(Nette\Database\Connection::class);
	Assert::same('+00:00', $connection->fetchField('SELECT @@session.time_zone'), 'Databázové spojení musí používat UTC.');
	$connection->query("SET SESSION time_zone = '+02:00'");
	$connection->reconnect();
	Assert::same('+00:00', $connection->fetchField('SELECT @@session.time_zone'), 'Obnovené spojení musí používat UTC.');
	$accounts = new TestAccounts($connection);
	$owner = $accounts->owner;
	$otherOwner = $accounts->other;
	$db = $connection->getPdo();
	$service = $container->getByType(DuckTracking\Model\Shipment\ShipmentService::class);
	$shipments = $container->getByType(DuckTracking\Model\Shipment\ShipmentRepository::class);
	$events = $container->getByType(DuckTracking\Model\Shipment\ShipmentEventService::class);
	$codes = $container->getByType(DuckTracking\Model\Shipment\PickupCredentialService::class);
	$fields = shipmentFields();

	$registry = $container->getByType(DuckTracking\Model\Carrier\CarrierRegistry::class);
	$expectedCarriers = ['in_store_pickup', 'alza', 'balikovna', 'dpd', 'gls', 'ikea', 'martinus', 'ppl', 'vase-krmivo', 'zasilkovna'];
	Assert::same($expectedCarriers, array_keys($registry->labels()), 'Registrace dopravců a osobního odběru.');
	$dpd = $registry->get('dpd');
	$dpd->validateTrackingUrl($dpd->trackingUrl(null, '00042'));
	$schema = $db->query("SHOW COLUMNS FROM shipments LIKE 'status'")->fetch(PDO::FETCH_ASSOC);
	preg_match_all("/'([^']+)'/", $schema['Type'], $states);
	Assert::true($states[1] === array_column(DuckTracking\Model\Shipment\ShipmentStatus::cases(), 'value'), 'Stavy PHP a databáze se liší.');
	foreach ($expectedCarriers as $carrier) {
		$sample = array_replace($fields, ['carrier'=>$carrier, 'tracking_url'=>'', 'pin'=>'', 'tracking_number'=>" 00\u{00a0}A\t 123 "]);
		$normalized = $service->save($otherOwner, null, $sample);
		$record = $shipments->owned($otherOwner, $normalized);
		Assert::true($record->trackingNumber === '00A123' && $record->carrier === $registry->get($carrier), 'Normalizace pro ' . $carrier);
		if ($carrier === 'in_store_pickup') {
			Assert::true($record->status === DuckTracking\Model\Shipment\ShipmentStatus::ReadyForPickup
				&& $events->history($otherOwner, $normalized)[0]->status === $record->status, 'Osobní odběr je připraven i v historii.');
		}
		Assert::exception(fn() => $service->save($otherOwner, null, array_replace($sample, ['tracking_number'=>'00A123'])), DomainException::class);
	}
	$id = $service->save($owner,null,$fields);
	Assert::same('001234', $codes->reveal($owner,$id), 'PIN se změnil.');
	Assert::false(in_array($id, array_column($shipments->overview($otherOwner), 'id')), 'Cizí zásilka v seznamu.');
	Assert::exception(fn()=>$codes->reveal($otherOwner,$id), DomainException::class);
	Assert::exception(fn()=>$service->receive($otherOwner,$id), DomainException::class);
	Assert::exception(fn()=>$service->save($otherOwner,$id,$fields), DomainException::class);
	Assert::exception(fn()=>$service->save($owner,null,array_replace($fields,['tracking_url'=>'https://www.alza.cz.example.org/'])), DomainException::class);
	$service->save($owner,$id,array_replace($fields,['label'=>'Změna','pin'=>'']));
	Assert::true($shipments->owned($owner,$id)->label === 'Změna' && $codes->reveal($owner,$id) === '001234','Úprava zásilky.');
	$service->receive($owner,$id);
	$service->receive($owner,$id);
	Assert::exception(fn()=>$codes->reveal($owner,$id), DomainException::class);
	Assert::same('delivered', $shipments->owned($owner,$id)->status->value, 'Uzavření zásilky.');
	$stmt = $db->prepare('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?');
	$stmt->execute([$id]);
	Assert::same(2, (int)$stmt->fetchColumn(), 'Opakované uzavření vytvořilo událost.');
});
