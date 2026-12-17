<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DomainException;
use DuckTracking\Model\Calendar\CzechWorkingDays;
use DuckTracking\Model\Notification\NotificationDeliveryService;
use DuckTracking\Model\Shipment\{PickupCredentialService, ShipmentEventService, ShipmentObservationService, ShipmentRepository, ShipmentStatus};
use Nette\Database\Connection;
use Nette\Utils\Strings;
use ZBateson\MailMimeParser\Header\ReceivedHeader;
use ZBateson\MailMimeParser\MailMimeParser;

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
		private NotificationDeliveryService $notifications,
		private string $key,
	) {}

	public function import(
		int $owner,
		#[\SensitiveParameter] string $eml,
		?DateTimeImmutable $receivedAt = null,
		EmailImportSource $source = EmailImportSource::Manual,
	): ImportResult
	{
		if (strlen($eml) > self::MAX_BYTES) {
			throw new DomainException('Soubor může mít nejvýše 2 MB.');
		}
		$notice = $this->parser->parse($eml);
		if (!$notice || strlen($notice->trackingNumber ?? '') > 100 || strlen($notice->pickupCode ?? '') > 128 || strlen($notice->orderReference ?? '') > 100) {
			throw new NoticeNeedsReview('Zprávu se nepodařilo rozpoznat jako podporované avízo.');
		}
		$eventKey = $notice->eventKey($this->key);
		$pickupUntil = $notice->pickupUntil;
		if ($pickupUntil === null && $notice->pickupWorkingDays !== null) {
			$receivedAt ??= $this->emlReceivedAt($eml) ?? $notice->sentAt;
			if ($receivedAt !== null) {
				$pickupUntil = NoticeDate::local(CzechWorkingDays::addWorkingDays($receivedAt, $notice->pickupWorkingDays), null);
			}
		}
		return $this->db->transaction(function () use ($owner, $notice, $eventKey, $pickupUntil, $source): ImportResult {
			$number = $notice->trackingNumber === null ? null : Strings::replace($notice->trackingNumber, '/\s+/', '', utf8: true);
			$row = $this->shipments->findForImport($owner, $notice->carrier, $number, $notice->orderReference);
			if (!$row && $notice->requiresExistingShipment) {
				if ($notice->carrier === 'alza' && $notice->status === ShipmentStatus::Cancelled) {
					throw new NoticeIgnored('Storno Alzy přeskočeno. Odpovídající objednávka není v evidenci.');
				}
				throw new NoticeNeedsReview('Avízo lze přiřadit pouze k již evidované objednávce.');
			}
			$reference = $number ?? $notice->orderReference;
			$missingDetails = [];
			if (($row->label ?? '') === '' && $notice->label !== null) {
				$missingDetails['label'] = $notice->label;
			}
			if ($row && $this->events->containsEmail($row->id, $eventKey)) {
				if ($missingDetails) {
					$this->shipments->save($owner, $row->id, $missingDetails);
					return new ImportResult(ImportOutcome::Updated, $row->id, $notice->carrier, $reference, $row->sender);
				}
				return new ImportResult(ImportOutcome::AlreadyImported, $row->id, $notice->carrier, $reference, $row->sender);
			}
			$at = $notice->sentAt ?? new DateTimeImmutable;
			$timing = [
				'estimated_delivery_at' => $notice->estimatedDeliveryAt,
				'delivery_window_start_at' => $notice->deliveryWindowStart,
				'delivery_window_end_at' => $notice->deliveryWindowEnd,
				'pickup_until' => $pickupUntil,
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
			if (in_array($notice->eventKind, ['delivery_attempt_failed', 'delivery_redirected'], true)) {
				$values['estimated_delivery_at'] = $values['delivery_window_start_at'] = $values['delivery_window_end_at'] = null;
			}
			if ($notice->eventKind === 'delivery_redirected') {
				$values['pickup_name'] = $notice->pickupName;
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
				} elseif ($missingDetails) {
					$this->shipments->save($owner, $id, $missingDetails);
				}
			}
			$this->events->recordEmail($timing + ['shipment_id' => $id,
				'event_kind' => $notice->eventKind, 'event_key' => $eventKey,
				'occurred_at' => $notice->sentAt, 'status' => $notice->status?->value, 'location' => $address]);
			if ($current && $notice->pickupCode !== null && !$status->isClosed()) {
				$this->codes->saveFromEmail($owner, $id, $notice->pickupCode, $at);
			}
			$notificationIds = $current && $source === EmailImportSource::Imap
				? $this->notifications->enqueue($owner, $id, $row?->status, $status, $pickupUntil ?? $row?->pickupUntil)
				: [];
			return new ImportResult(
				$row ? ImportOutcome::Updated : ImportOutcome::Created,
				$id,
				$notice->carrier,
				$reference,
				$current ? ($values['sender'] ?? null) : $row->sender,
				$notificationIds,
			);
		});
	}

	private function emlReceivedAt(#[\SensitiveParameter] string $eml): ?DateTimeImmutable
	{
		[$headers] = Strings::split($eml, '/\r\n\r\n|\n\n|\r\r/', limit: 2);
		$message = (new MailMimeParser)->parse($headers . "\r\n\r\n", false);
		foreach ($message->getAllHeadersByName('Received') as $header) {
			if ($header instanceof ReceivedHeader && ($date = $header->getDateTime()) !== null) {
				return DateTimeImmutable::createFromMutable($date);
			}
		}

		return null;
	}
}
