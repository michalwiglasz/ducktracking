<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DuckTracking\Model\Shipment\ShipmentStatus;

final readonly class ShipmentNotice
{
    public function __construct(
        public string $carrier,
        public string $trackingNumber,
        public ShipmentStatus $status,
        public string $eventKind,
        public ?DateTimeImmutable $sentAt,
        public ?string $sender,
        public ?string $pickupCode,
        public ?string $deliveryAddress,
        public ?string $pickupName,
        public ?string $pickupAddress,
        public ?DateTimeImmutable $pickupUntil,
        public ?DateTimeImmutable $deliveryWindowStart,
        public ?DateTimeImmutable $deliveryWindowEnd,
        public ?string $trackingUrl,
    ) {}
}
