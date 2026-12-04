<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DomainException;
use DuckTracking\Model\Shipment\{PickupCodes, ShipmentStatus};
use Nette\Database\Connection;

final class EmailImport
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function __construct(private EmailParser $parser, private Connection $db, private PickupCodes $codes, private string $key) {}

    public function import(int $owner, #[\SensitiveParameter] string $eml): ImportResult
    {
        if (strlen($eml) > self::MAX_BYTES) {
            throw new DomainException('Soubor může mít nejvýše 2 MB.');
        }
        $notice = $this->parser->parse($eml);
        if (!$notice || strlen($notice->trackingNumber ?? '') > 100 || strlen($notice->pickupCode ?? '') > 128 || strlen($notice->orderReference ?? '') > 100) {
            throw new DomainException('Zprávu se nepodařilo rozpoznat jako podporované avízo.');
        }
        // The MIME encoding and transport headers can change between exports of one notice.
        $identity = get_object_vars($notice);
        unset($identity['label']);
        foreach (['orderReference', 'estimatedDeliveryAt'] as $optional) {
            if ($identity[$optional] === null) {
                unset($identity[$optional]);
            }
        }
        // Inline forwards normally preserve the original date only to the minute.
        $identity['sentAt'] = $notice->sentAt?->format('Y-m-d H:i');
        $eventKey = hash_hmac('sha256', json_encode($identity, JSON_THROW_ON_ERROR), $this->key, true);
        return $this->db->transaction(function () use ($owner, $notice, $eventKey): ImportResult {
            $number = $notice->trackingNumber === null ? null : preg_replace('/\s+/u', '', $notice->trackingNumber);
            $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', $owner);
            if ($number === null) {
                $matches = $this->db->fetchAll('SELECT * FROM shipments WHERE user_id = ? AND carrier = ? AND order_reference = ? FOR UPDATE',
                    $owner, $notice->carrier, $notice->orderReference);
                if (count($matches) > 1) {
                    throw new DomainException('Objednávka má více zásilek. Avízo nelze jednoznačně přiřadit.');
                }
                $row = $matches[0] ?? null;
            } else {
                $row = $this->db->fetch('SELECT * FROM shipments WHERE user_id = ? AND carrier = ? AND tracking_key = ? FOR UPDATE',
                    $owner, $notice->carrier, $number);
            }
            $reference = $number ?? $notice->orderReference;
            if ($row && $this->db->fetchField("SELECT id FROM shipment_events WHERE shipment_id = ? AND source = 'email' AND event_key = ?",
                $row->id, $eventKey)) {
                return new ImportResult(ImportOutcome::AlreadyImported, $notice->carrier, $reference, $row->sender);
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
                'tracking_url' => $row->tracking_url ?? $notice->trackingUrl,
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
            $previous = $row ? ShipmentStatus::from($row->status) : ShipmentStatus::Registered;
            $status = $notice->status ?? $previous;
            $values['status'] = $status->value;
            $values['last_notice_at'] = $at;
            $values['status_at'] = $at;
            $current = !$row || (($row->last_notice_at === null || $row->last_notice_at <= $at)
                && $previous->acceptsNotice($status) && ($notice->status !== null || $previous->showsDeliveryEstimate()));
            if (!$row) {
                $this->db->query('INSERT INTO shipments ?', $values + ['source' => 'email', 'user_id' => $owner,
                    'carrier' => $notice->carrier, 'tracking_number' => $number, 'tracking_key' => $number, 'order_reference' => $notice->orderReference]);
                $id = (int) $this->db->getInsertId();
            } else {
                $id = (int) $row->id;
                if ($current) {
                    if ($row->status === $status->value) {
                        unset($values['status_at']);
                    }
                    $this->db->query('UPDATE shipments SET ? WHERE id = ?', $values, $id);
                }
            }
            $this->db->query('INSERT INTO shipment_events ?', $timing + ['shipment_id' => $id,
                'source' => 'email', 'event_kind' => $notice->eventKind, 'event_key' => $eventKey,
                'occurred_at' => $notice->sentAt, 'status' => $notice->status?->value, 'location' => $address]);
            if ($current && $notice->pickupUntil !== null) {
                $this->db->query('UPDATE shipment_pickup_credentials SET expires_at = ? WHERE shipment_id = ?', $notice->pickupUntil, $id);
            }
            if ($current && $notice->pickupCode !== null && $notice->status !== ShipmentStatus::Delivered) {
                $this->codes->saveFromEmail($owner, $id, $notice->pickupCode, $at);
            }
            return new ImportResult(
                $row ? ImportOutcome::Updated : ImportOutcome::Created,
                $notice->carrier,
                $reference,
                $current ? ($values['sender'] ?? null) : $row->sender,
            );
        });
    }
}
