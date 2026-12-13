<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Shipment\ShipmentStatus;
use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFailure, TrackingObservation, TrackingParser};
use Nette\Utils\Strings;

final class PplTrackingParser implements TrackingParser
{
	public function carrier(): string
	{
		return 'ppl';
	}

	public function parse(TrackingDocument $document, string $number): array
	{
		$data = $document->json();
		if (($data['shipmentId'] ?? null) !== $number || !is_array($data['events'] ?? null)) {
			throw new TrackingFailure('invalid_detail');
		}
		$code = $data['lastEventCode'] ?? null;
		$status = $this->status($code);
		if (!$status || ($data['isBackToSender'] ?? false) !== false) {
			throw new TrackingFailure('unmapped');
		}
		$at = $this->date($data['lastEventDate'] ?? null);
		$history = [];
		foreach ($data['events'] as $event) {
			$past = $this->status($event['code'] ?? null);
			if (!$past) {
				continue;
			}
			$time = $this->date($event['eventDate'] ?? null);
			if ($time > $at) {
				throw new TrackingFailure('inconsistent_history');
			}
			if ($code !== $event['code'] || $time != $at) {
				$history[] = new TrackingObservation($past, $event['code'], $time);
			}
		}
		usort($history, static fn($a, $b) => $a->occurredAt <=> $b->occurredAt);
		$box = $status === ShipmentStatus::ReadyForPickup ? $data['accessPoint'] ?? [] : [];
		if (!is_array($box)) {
			throw new TrackingFailure('invalid_detail');
		}
		foreach (['name', 'street', 'city', 'zipCode'] as $field) {
			if (isset($box[$field]) && (!is_string($box[$field]) || mb_strlen($box[$field]) > 255)) {
				throw new TrackingFailure('invalid_detail');
			}
		}
		$address = implode(', ', array_filter([$box['street'] ?? '', trim(($box['zipCode'] ?? '') . ' ' . ($box['city'] ?? ''))]));
		if (mb_strlen($address) > 255) {
			throw new TrackingFailure('invalid_detail');
		}
		$estimate = ($data['showDeliveryDate'] ?? false) === true && $status->showsDeliveryEstimate() && isset($data['expectedDeliveryDate'])
			? $this->date($data['expectedDeliveryDate']) : null;
		$history[] = new TrackingObservation($status, $code, $at, place: $box['name'] ?? null, address: $address ?: null, estimate: $estimate);
		return $history;
	}

	private function status(mixed $code): ?ShipmentStatus
	{
		return match ($code) {
			'WaitingForShipment' => ShipmentStatus::Registered,
			'ShipmentInTransport.TakeOverFromSender' => ShipmentStatus::Shipped,
			'ShipmentInTransport', 'PreparingForDelivery', 'LoadingForDelivery' => ShipmentStatus::InTransit,
			'Delivered.Parcelshop' => ShipmentStatus::ReadyForPickup,
			'Delivered' => ShipmentStatus::Delivered,
			default => null,
		};
	}

	private function date(mixed $value): \DateTimeImmutable
	{
		if (!is_string($value) || Strings::match($value, '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:\.\d+)?(?:Z|[+-]\d\d:\d\d)$/D') === null) {
			throw new TrackingFailure('invalid_date');
		}
		try {
			$date = new \DateTimeImmutable($value);
		} catch (\Exception) {
			throw new TrackingFailure('invalid_date');
		}
		if (\DateTimeImmutable::getLastErrors()) {
			throw new TrackingFailure('invalid_date');
		}
		return $date->setTimezone(new \DateTimeZone('UTC'));
	}
}
