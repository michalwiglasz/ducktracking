<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Shipment\ShipmentStatus;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/ShipmentTestCase.php';

final class ShipmentServiceTest extends ShipmentTestCase
{
	public function testNormalizedDuplicates(): void
	{
		$fields = shipmentFields();
		$registry = $this->container->getByType(DuckTracking\Model\Carrier\CarrierRegistry::class);
		foreach (array_keys($registry->labels()) as $carrier) {
			$sample = array_replace($fields, ['carrier' => $carrier, 'tracking_url' => '', 'pin' => '', 'tracking_number' => " 00\u{00a0}A\t 123 "]);
			$normalized = $this->service->save($this->otherOwner, null, $sample);
			$record = $this->shipments->owned($this->otherOwner, $normalized);
			Assert::same('00A123', $record->trackingNumber);
			Assert::same($registry->get($carrier), $record->carrier);
			if ($carrier === 'in_store_pickup') {
				Assert::same(DuckTracking\Model\Shipment\ShipmentStatus::ReadyForPickup, $record->status);
				Assert::same($record->status, $this->events->history($this->otherOwner, $normalized)[0]->status);
			}
			Assert::exception(fn() => $this->service->save($this->otherOwner, null, array_replace($sample, ['tracking_number' => '00A123'])), DomainException::class);
		}
	}


	public function testOwnerIsolation(): void
	{
		$fields = shipmentFields();
		$id = $this->service->save($this->owner, null, $fields);
		Assert::notContains($id, array_column($this->shipments->overview($this->otherOwner), 'id'), 'Cizí zásilka v seznamu.');
		Assert::exception(fn() => $this->codes->reveal($this->otherOwner, $id), DomainException::class);
		Assert::exception(fn() => $this->service->receive($this->otherOwner, $id), DomainException::class);
		Assert::exception(fn() => $this->service->save($this->otherOwner, $id, $fields), DomainException::class);
	}


	public function testRejectForeignTrackingUrl(): void
	{
		$fields = shipmentFields();
		Assert::exception(fn() => $this->service->save($this->owner, null, array_replace($fields, ['tracking_url' => 'https://www.alza.cz.example.org/'])), DomainException::class);
	}


	public function testEditPreservesPin(): void
	{
		$fields = shipmentFields();
		$id = $this->service->save($this->owner, null, $fields);
		Assert::same('001234', $this->codes->reveal($this->owner, $id), 'PIN se změnil.');
		$this->service->save($this->owner, $id, array_replace($fields, ['label' => 'Změna', 'pin' => '']));
		Assert::same('Změna', $this->shipments->owned($this->owner, $id)->label);
		Assert::same('001234', $this->codes->reveal($this->owner, $id));
	}

	public function testEditPreservesDeliveryStatusAndHistory(): void
	{
		$fields = pplShipmentFields();
		$id = $this->service->save($this->owner, null, $fields);
		$this->service->receive($this->owner, $id);
		$this->service->save($this->owner, $id, array_replace($fields, ['label' => 'Změna', 'pin' => '']));

		Assert::same(ShipmentStatus::Delivered, $this->shipments->owned($this->owner, $id)->status);
		Assert::count(2, $this->events->history($this->owner, $id));
	}

	public function testMalformedTrackingUrlIsAFormError(): void
	{
		$fields = array_replace(pplShipmentFields(), ['tracking_url' => 'https:///parcel']);
		Assert::exception(fn() => $this->service->save($this->owner, null, $fields), DomainException::class, 'Zadejte platný odkaz.');
	}

	public function testStorePickupUsesTheCleanedTrackingUrlAndItsHost(): void
	{
		$trackingUrl = 'https://1.1.1.1/orders?id=42&utm_source=example';
		$fields = array_replace(shipmentFields(), [
			'carrier' => 'in_store_pickup',
			'sender' => '',
			'tracking_url' => 'https://eur.safelinks.protection.outlook.com/?url=' . rawurlencode($trackingUrl),
		]);
		$id = $this->service->save($this->owner, null, $fields);
		$shipment = $this->shipments->owned($this->owner, $id);

		Assert::same('https://1.1.1.1/orders?id=42', $shipment->trackingUrl);
		Assert::same('1.1.1.1', $shipment->sender);
		Assert::same(ShipmentStatus::ReadyForPickup, $shipment->status);
	}


	public function testReceiveOnce(): void
	{
		$fields = shipmentFields();
		$id = $this->service->save($this->owner, null, $fields);
		$this->service->receive($this->owner, $id);
		$this->service->receive($this->owner, $id);
		Assert::exception(fn() => $this->codes->reveal($this->owner, $id), DomainException::class);
		Assert::same('delivered', $this->shipments->owned($this->owner, $id)->status->value, 'Uzavření zásilky.');
		$stmt = $this->db->prepare('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?');
		$stmt->execute([$id]);
		Assert::same(2, (int) $stmt->fetchColumn(), 'Opakované uzavření vytvořilo událost.');
	}
}

(new ShipmentServiceTest)->run();
