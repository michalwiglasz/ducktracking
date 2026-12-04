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
    ) {}
}
