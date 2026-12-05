<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

final readonly class ImportResult
{
    public function __construct(
        public ImportOutcome $outcome,
        public int $shipmentId,
        public string $carrier,
        public string $trackingNumber,
        public ?string $sender,
    ) {}
}
