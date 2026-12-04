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
        if (!$notice || strlen($notice->trackingNumber) > 100 || strlen($notice->pickupCode ?? '') > 128) {
            throw new DomainException('Zprávu se nepodařilo rozpoznat jako podporované avízo.');
        }
        // The MIME encoding and transport headers can change between exports of one notice.
        $identity = get_object_vars($notice);
        // Inline forwards normally preserve the original date only to the minute.
        $identity['sentAt'] = $notice->sentAt?->format('Y-m-d H:i');
        $eventKey = hash_hmac('sha256', json_encode($identity, JSON_THROW_ON_ERROR), $this->key, true);
        return $this->db->transaction(function () use ($owner, $notice, $eventKey): ImportResult {
            $number = preg_replace('/\s+/u', '', $notice->trackingNumber);
            $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', $owner);
            $row = $this->db->fetch('SELECT * FROM shipments WHERE user_id = ? AND carrier = ? AND tracking_key = ? FOR UPDATE',
                $owner, $notice->carrier, $number);
            if ($row && $this->db->fetchField("SELECT id FROM shipment_events WHERE shipment_id = ? AND source = 'email' AND event_key = ?",
                $row->id, $eventKey)) {
                return new ImportResult(ImportOutcome::AlreadyImported, $notice->carrier, $number, $row->sender);
            }
            $at = $notice->sentAt ?? new DateTimeImmutable;
            $timing = [
                'delivery_window_start_at' => $notice->deliveryWindowStart,
                'delivery_window_end_at' => $notice->deliveryWindowEnd,
                'pickup_until' => $notice->pickupUntil,
            ];
            $address = $notice->pickupAddress ?? $notice->deliveryAddress;
            $values = array_filter($timing + [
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
            $values['status'] = $notice->status->value;
            $values['last_notice_at'] = $at;
            $values['status_at'] = $at;
            $current = !$row || (($row->last_notice_at === null || $row->last_notice_at <= $at)
                && ShipmentStatus::from($row->status)->acceptsNotice($notice->status));
            if (!$row) {
                $this->db->query('INSERT INTO shipments ?', $values + ['source' => 'email', 'user_id' => $owner,
                    'carrier' => $notice->carrier, 'tracking_number' => $number, 'tracking_key' => $number]);
                $id = (int) $this->db->getInsertId();
            } else {
                $id = (int) $row->id;
                if ($current) {
                    if ($row->status === $notice->status->value) {
                        unset($values['status_at']);
                    }
                    $this->db->query('UPDATE shipments SET ? WHERE id = ?', $values, $id);
                }
            }
            $this->db->query('INSERT INTO shipment_events ?', $timing + ['shipment_id' => $id,
                'source' => 'email', 'event_kind' => $notice->eventKind, 'event_key' => $eventKey,
                'occurred_at' => $notice->sentAt, 'status' => $notice->status->value, 'location' => $address]);
            if ($current && $notice->pickupUntil !== null) {
                $this->db->query('UPDATE shipment_pickup_credentials SET expires_at = ? WHERE shipment_id = ?', $notice->pickupUntil, $id);
            }
            if ($current && $notice->pickupCode !== null && $notice->status !== ShipmentStatus::Delivered) {
                $this->codes->saveFromEmail($owner, $id, $notice->pickupCode, $at);
            }
            return new ImportResult(
                $row ? ImportOutcome::Updated : ImportOutcome::Created,
                $notice->carrier,
                $number,
                $current ? ($values['sender'] ?? null) : $row->sender,
            );
        });
    }
}
