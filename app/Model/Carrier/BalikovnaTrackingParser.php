<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Shipment\ShipmentStatus;
use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFailure, TrackingObservation, TrackingParser};

final class BalikovnaTrackingParser implements TrackingParser
{
	public function carrier(): string
	{
		return 'balikovna';
	}

	public function parse(TrackingDocument $document, string $number): array
	{
		$data = $document->json();
		if (($data['packageId'] ?? null) !== $number || ($data['somethingWentWrong'] ?? null) !== false || !is_array($data['packageStates'] ?? null)) {
			throw new TrackingFailure('invalid_detail');
		}
		$states = array_column($data['packageStates'], 'stateId');
		if (count($states) !== count($data['packageStates'])) {
			throw new TrackingFailure('invalid_detail');
		}
		if (($data['statusMessage'] ?? null) === null && $states === ['-3']) {
			throw new TrackingFailure('not_found');
		}
		if (($data['statusMessage'] ?? null) !== 'VYZVEDNUTÝ' || ($data['isReturning'] ?? null) !== false || !in_array('91', $states, true)) {
			throw new TrackingFailure('unmapped');
		}
		return [new TrackingObservation(ShipmentStatus::Delivered, 'delivered')];
	}
}
