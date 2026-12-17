<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

use DateTimeImmutable;
use DuckTracking\Model\Notification\NotificationDeliveryService;
use DuckTracking\Model\Shipment\{ShipmentEventRepository, ShipmentObservationService, ShipmentRepository, ShipmentStatus};
use Nette\Database\Connection;

final class ShipmentTrackingCheckService
{
	public function __construct(
		private Connection $db,
		private ShipmentTrackingCheckRepository $checks,
		private ShipmentRepository $shipments,
		private ShipmentEventRepository $events,
		private ShipmentObservationService $updates,
		private NotificationDeliveryService $notifications,
	) {}

	public function countForOwner(int $owner): int
	{
		return $this->checks->countForOwner($owner);
	}

	/** @return list<ShipmentTrackingSummary> */
	public function forOwner(int $owner, int $limit, int $offset): array
	{
		return $this->checks->forOwner($owner, $limit, $offset);
	}

	public function apply(ShipmentTrackingCheck $check, TrackingDocument $document, array $observations): bool
	{
		return $this->db->transaction(function () use ($check, $document, $observations) {
			$shipment = $this->shipments->findForImport($check->owner, $check->carrier, $check->number, null);
			if (!$shipment || $shipment->id !== $check->id || $shipment->status->isClosed() || !$this->checks->matches($check)) {
				return false;
			}
			$current = $observations[array_key_last($observations)];
			$hash = hash('sha256', serialize([$current->kind, $current->occurredAt, $current->status, $current->pickupUntil, $current->place, $current->address, $current->estimate]), true);
			$effective = $current->occurredAt ?? $document->observedAt;
			$status = $shipment->status;
			$until = $shipment->pickupUntil;
			foreach ($observations as $event) {
				if (!$event->occurredAt && $hash === $check->snapshotHash) {
					continue;
				}
				$key = hash('sha256', serialize([$check->carrier, $check->number, $event->kind,
					$event->occurredAt?->format('U.u') ?? $check->revision]), true);
				if (!$this->events->containsTracking($check->id, $key)) {
					$this->events->record(['shipment_id' => $check->id, 'source' => 'tracking', 'event_key' => $key,
						'event_kind' => $event->status->value, 'occurred_at' => $event->occurredAt, 'status' => $event->status->value,
						'pickup_until' => $event->pickupUntil, 'estimated_delivery_at' => $event->estimate,
						'location' => $event->address ?? $event->place]);
				}
			}
			$fields = array_filter(['pickup_until' => $current->pickupUntil, 'pickup_name' => $current->place,
				'pickup_address' => $current->address, 'estimated_delivery_at' => $current->estimate], static fn($v) => $v !== null);
			if ($this->updates->accepts($shipment, $current->status, $effective)
				&& ($hash !== $check->snapshotHash || $status !== $current->status || ($current->pickupUntil && $current->pickupUntil != $until))) {
				$status = $current->status;
				$until = $current->pickupUntil ?? $until;
				if ($current->estimate) {
					$fields['delivery_window_start_at'] = $fields['delivery_window_end_at'] = null;
				}
				$this->updates->apply($check->owner, $shipment, $status, $effective, $fields);
				$this->notifications->enqueue($check->owner, $check->id, $shipment->status, $status, $until);
			}
			$now = new DateTimeImmutable;
			$next = match (true) {
				$status->isClosed() => null,
				$status === ShipmentStatus::ReadyForPickup && $until && $until < $now => $now->modify('+1 day'),
				$status === ShipmentStatus::ReadyForPickup => $now->modify('+2 hours'),
				default => $now->modify('+4 hours'),
			};
			$this->checks->succeeded($check, $hash, $next);
			return true;
		});
	}
}
