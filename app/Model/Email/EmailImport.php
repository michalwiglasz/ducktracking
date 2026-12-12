<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DomainException;
use DuckTracking\Model\Shipment\{PickupCredentialService, ShipmentEventService, ShipmentObservationService, ShipmentRepository, ShipmentStatus};
use Nette\Database\Connection;

final class EmailImport
{
	public const MAX_BYTES = 2 * 1024 * 1024;

	public function __construct(
		private EmailParser $parser,
		private Connection $db,
		private PickupCredentialService $codes,
		private ShipmentRepository $shipments,
		private ShipmentEventService $events,
		private ShipmentObservationService $observations,
		private string $key,
	) {}

	public function import(int $owner, #[\SensitiveParameter] string $eml, ?string $manualOrder = null): ImportResult
	{
		if (strlen($eml) > self::MAX_BYTES) {
			throw new DomainException('Soubor může mít nejvýše 2 MB.');
		}
		$notice = $this->parser->parse($eml);
		if (!$notice || strlen($notice->trackingNumber ?? '') > 100 || strlen($notice->pickupCode ?? '') > 128 || strlen($notice->orderReference ?? '') > 100) {
			throw new NoticeNeedsReview('Zprávu se nepodařilo rozpoznat jako podporované avízo.');
		}
		$order = $notice->orderReference;
		if ($notice->carrier === 'ikea' && $notice->eventKind === 'pickup_rescheduled') {
			if (!preg_match('/^\d{10}$/D', $manualOrder ?? '')) {
				throw new NoticeNeedsReview('Toto přeplánování IKEA neobsahuje číslo objednávky. Zadejte číslo již evidované objednávky IKEA a přiložte zprávu znovu.');
			}
			$order = $manualOrder;
		} elseif ($manualOrder !== null) {
			throw new NoticeNeedsReview('Číslo objednávky vyplňujte pouze při přeplánování IKEA bez čísla.');
		}
		$eventKey = $notice->eventKey($this->key);
		return $this->db->transaction(function () use ($owner, $notice, $eventKey, $order): ImportResult {
			$number = $notice->trackingNumber === null ? null : preg_replace('/\s+/u', '', $notice->trackingNumber);
			$row = $this->shipments->findForImport($owner, $notice->carrier, $number, $order);
			if (!$row && $notice->requiresExistingShipment) {
				throw new NoticeNeedsReview('Avízo lze přiřadit pouze k již evidované objednávce.');
			}
			$reference = $number ?? $order;
			if ($row && $this->events->containsEmail($row->id, $eventKey)) {
				if (($row->label ?? '') === '' && $notice->label !== null) {
					$this->shipments->save($owner, $row->id, ['label' => $notice->label]);
					return new ImportResult(ImportOutcome::Updated, $row->id, $notice->carrier, $reference, $row->sender);
				}
				return new ImportResult(ImportOutcome::AlreadyImported, $row->id, $notice->carrier, $reference, $row->sender);
			}
			$at = $notice->sentAt ?? new DateTimeImmutable;
			$timing = [
				'estimated_delivery_at' => $notice->estimatedDeliveryAt,
				'delivery_window_start_at' => $notice->deliveryWindowStart,
				'delivery_window_end_at' => $notice->deliveryWindowEnd,
				'pickup_until' => $notice->pickupUntil,
			];
			$address = $notice->pickupAddress ?? $notice->deliveryAddress;
			$values = array_filter($timing + [
				'label' => ($row->label ?? '') !== '' ? $row->label : $notice->label,
				'sender' => ($row->sender ?? '') !== '' ? $row->sender : $notice->sender,
				'tracking_url' => $row->trackingUrl ?? $notice->trackingUrl,
				'pickup_name' => $notice->pickupName,
				'pickup_address' => $address,
			], static fn($v) => $v !== null);
			if ($notice->deliveryWindowStart !== null) {
				$values['estimated_delivery_at'] = null;
			}
			if ($notice->eventKind === 'delivery_attempt_failed') {
				$values['estimated_delivery_at'] = $values['delivery_window_start_at'] = $values['delivery_window_end_at'] = null;
			}
			if ($notice->estimatedDeliveryAt !== null) {
				$values['delivery_window_start_at'] = $values['delivery_window_end_at'] = null;
			}
			$previous = $row?->status ?? ShipmentStatus::Registered;
			$status = $notice->status ?? $previous;
			$values['status'] = $status->value;
			$values['last_notice_at'] = $at;
			$values['status_at'] = $at;
			$current = !$row || ($this->observations->accepts($row, $status, $at) && ($notice->status !== null || $previous->showsDeliveryEstimate()));
			if (!$row) {
				$id = $this->shipments->save($owner, null, $values + ['source' => 'email', 'user_id' => $owner,
					'carrier' => $notice->carrier, 'tracking_number' => $number, 'tracking_key' => $number, 'order_reference' => $notice->orderReference]);
			} else {
				$id = (int) $row->id;
				if ($current) {
					$this->observations->apply($owner, $row, $status, $at, $values);
				} elseif (($row->label ?? '') === '' && $notice->label !== null) {
					$this->shipments->save($owner, $id, ['label' => $notice->label]);
				}
			}
			$this->events->recordEmail($timing + ['shipment_id' => $id,
				'event_kind' => $notice->eventKind, 'event_key' => $eventKey,
				'occurred_at' => $notice->sentAt, 'status' => $notice->status?->value, 'location' => $address]);
			if ($current && $notice->pickupCode !== null && $notice->status !== ShipmentStatus::Delivered) {
				$this->codes->saveFromEmail($owner, $id, $notice->pickupCode, $at);
			}
			return new ImportResult(
				$row ? ImportOutcome::Updated : ImportOutcome::Created,
				$id,
				$notice->carrier,
				$reference,
				$current ? ($values['sender'] ?? null) : $row->sender,
			);
		});
	}
}
