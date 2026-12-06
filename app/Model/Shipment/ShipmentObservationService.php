<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DateTimeImmutable;

final class ShipmentObservationService
{
	public function __construct(private ShipmentRepository $shipments, private PickupCredentialService $codes) {}

	public function accepts(Shipment $shipment, ShipmentStatus $status, DateTimeImmutable $at): bool
	{
		return ($shipment->lastNoticeAt === null || $shipment->lastNoticeAt <= $at) && $shipment->status->acceptsNotice($status);
	}

	public function apply(int $owner, Shipment $shipment, ShipmentStatus $status, DateTimeImmutable $at, array $fields): void
	{
		$fields['status'] = $status->value;
		$fields['last_notice_at'] = $at;
		if ($shipment->status !== $status) {
			$fields['status_at'] = $at;
		} else {
			unset($fields['status_at']);
		}
		$this->shipments->save($owner, $shipment->id, $fields);
		if (isset($fields['pickup_until'])) {
			$this->codes->expireAt($owner, $shipment->id, $fields['pickup_until']);
		}
	}
}
