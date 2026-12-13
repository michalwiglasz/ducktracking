<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Email\UrlCleaner;
use Nette\Database\Connection;
use Nette\Database\UniqueConstraintViolationException;
use Nette\InvalidArgumentException;
use Nette\Utils\Strings;

final class ShipmentService
{
	public function __construct(
		private Connection $db,
		private CarrierRegistry $carriers,
		private ShipmentRepository $shipments,
		private PickupCredentialService $codes,
		private ShipmentEventService $events,
	) {}

	public function saveWithReference(int $owner, ?int $id, array $fields): int
	{
		return $this->db->transaction(function () use ($owner, $id, $fields): int {
			$carrier = $this->carriers->get($fields['carrier']);
			$shipment = $id === null ? null : $this->shipments->owned($owner, $id, forUpdate: true);
			$sameCarrier = $shipment?->carrier->code === $carrier->code;
			$referenceField = $sameCarrier ? $shipment->editableReferenceField() : $carrier->manualReferenceField();
			$references = [
				'tracking_number' => $sameCarrier ? ($shipment->trackingNumber ?? '') : '',
				'order_reference' => $sameCarrier ? ($shipment->orderReference ?? '') : '',
			];
			$reference = trim($fields['reference']);
			if ($referenceField === 'order_reference' && (!$sameCarrier || $reference !== $shipment->orderReference)
				&& $this->shipments->orderReferenceExists($owner, $carrier->code, $reference)) {
				throw new DomainException('Tuto objednávku již evidujete.');
			}
			$references[$referenceField] = $reference;
			return $this->save($owner, $id, $references + $fields);
		});
	}

	public function save(int $owner, ?int $id, array $fields): int
	{
		$carrier = $this->carriers->get($fields['carrier']);
		$fields['order_reference'] = trim($fields['order_reference']);
		$fields['label'] = trim($fields['label']);
		$fields['sender'] = trim($fields['sender']);
		$fields['tracking_url'] = trim($fields['tracking_url'] ?? '');
		if ($fields['tracking_url'] !== '') {
			try {
				$fields['tracking_url'] = UrlCleaner::cleanUrl($fields['tracking_url']);
			} catch (InvalidArgumentException $e) {
				throw new DomainException('Zadejte platný odkaz.', previous: $e);
			}
		}

		if ($id === null) {
			$fields = $carrier->beforeCreate($fields);
		}
		try {
			$number = Strings::replace($fields['tracking_number'], '/\s+/', '', utf8: true);
		} catch (\Nette\Utils\RegexpException $e) {
			if ($e->getCode() !== PREG_BAD_UTF8_ERROR) {
				throw $e;
			}
			throw new DomainException('Neplatné číslo zásilky.', previous: $e);
		}
		$carrier->validateReference($number, $fields['order_reference']);
		$carrier->validateTrackingUrl($fields['tracking_url']);

		$values = [
			'carrier' => $carrier->code,
			'tracking_number' => $number === '' ? null : $number,
			'tracking_key' => $number === '' ? null : $number,
			'order_reference' => $fields['order_reference'] === '' ? null : $fields['order_reference'],
			'label' => $fields['label'] === '' ? null : $fields['label'],
			'sender' => $fields['sender'] === '' ? null : $fields['sender'],
			'tracking_url' => $fields['tracking_url'] ?: null,
		];
		if ($id === null) {
			$values['status'] = $fields['status'] ?? ShipmentStatus::Registered->value;
		}

		try {
			return $this->db->transaction(function () use ($owner, $id, $values, $fields) {
				$saved = $this->shipments->save($owner, $id, $values);
				if ($id === null) {
					$this->events->recordManualEvent($saved, ShipmentStatus::from($values['status']));
				}
				if ($fields['pin'] !== '') {
					$this->codes->save($owner, $saved, $fields['pin']);
				}
				return $saved;
			});
		} catch (UniqueConstraintViolationException $e) {
			throw new DomainException('Tuto zásilku již evidujete.', previous: $e);
		}
	}

	public function receive(int $owner, int $id): Shipment
	{
		return $this->db->transaction(function () use ($owner, $id) {
			if ($this->shipments->markReceived($owner, $id)) {
				$this->events->recordManualEvent($id, ShipmentStatus::Delivered);
			}
			return $this->shipments->owned($owner, $id);
		});
	}

	public function undoReceipt(int $owner, int $id): Shipment
	{
		return $this->db->transaction(function () use ($owner, $id) {
			$previous = $this->shipments->undoReceipt($owner, $id);
			if ($previous !== null) {
				$this->events->recordManualEvent($id, $previous, 'receipt_undone');
			}
			return $this->shipments->owned($owner, $id);
		});
	}

	public function delete(int $owner, int $id): Shipment
	{
		return $this->db->transaction(function () use ($owner, $id) {
			$deleted = $this->shipments->owned($owner, $id);
			$this->shipments->delete($owner, $id);
			return $deleted;
		});
	}
}
