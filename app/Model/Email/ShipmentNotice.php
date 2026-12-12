<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DuckTracking\Model\Shipment\ShipmentStatus;

final readonly class ShipmentNotice
{
	public function __construct(
		public string $carrier,
		public ?string $trackingNumber,
		public ?ShipmentStatus $status,
		public string $eventKind,
		public ?DateTimeImmutable $sentAt,
		public ?string $sender = null,
		public ?string $pickupCode = null,
		public ?string $deliveryAddress = null,
		public ?string $pickupName = null,
		public ?string $pickupAddress = null,
		public ?DateTimeImmutable $pickupUntil = null,
		public ?DateTimeImmutable $deliveryWindowStart = null,
		public ?DateTimeImmutable $deliveryWindowEnd = null,
		public ?string $trackingUrl = null,
		public ?string $orderReference = null,
		public ?DateTimeImmutable $estimatedDeliveryAt = null,
		public ?string $label = null,
		public bool $requiresExistingShipment = false,
		public ?int $pickupWorkingDays = null,
	) {}

	public function eventKey(#[\SensitiveParameter] string $key): string
	{
		// The MIME encoding and transport headers can change between exports of one notice.
		$identity = get_object_vars($this);
		unset($identity['label'], $identity['requiresExistingShipment']);
		// Keep the identity of notices already imported before working-day deadlines were supported.
		unset($identity['pickupWorkingDays']);
		// Store-operated pickup used a null sender in the original event keys.
		if (in_array($this->carrier, ['alza', 'ikea'], true)) {
			$identity['sender'] = null;
		}
		foreach (['orderReference', 'estimatedDeliveryAt'] as $optional) {
			if ($identity[$optional] === null) {
				unset($identity[$optional]);
			}
		}
		// Inline forwards normally preserve the original date only to the minute.
		$identity['sentAt'] = $identity['sentAt']?->format('Y-m-d H:i');
		return hash_hmac('sha256', json_encode($identity, JSON_THROW_ON_ERROR), $key, true);
	}
}
