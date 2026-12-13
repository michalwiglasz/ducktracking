<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Shipment\ShipmentStatus;
use DuckTracking\Model\Tracking\{TrackingDocument, TrackingFailure, TrackingObservation, TrackingParser};
use Nette\Utils\Strings;

final class ZasilkovnaTrackingParser implements TrackingParser
{
	public function carrier(): string
	{
		return 'zasilkovna';
	}

	public function parse(TrackingDocument $document, string $number): array
	{
		if ($document->type !== 'text/html' || $document->body === '') {
			throw new TrackingFailure('invalid_document');
		}
		$dom = new \DOMDocument;
		$dom->loadHTML('<?xml encoding="UTF-8">' . $document->body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
		$nodes = (new \DOMXPath($dom))->query('//script[@id="__NUXT_DATA__"]');
		$pool = $nodes->length === 1 ? json_decode($nodes->item(0)->textContent, true) : null;
		if (!is_array($pool) || !array_is_list($pool)) {
			throw new TrackingFailure('invalid_document');
		}
		$matches = [];
		foreach ($pool as $record) {
			if (!isset($record['packetStatusId'], $record['barcode'])) {
				continue;
			}
			$barcode = $this->field($pool, $record, 'barcode');
			if ((is_string($barcode) || is_int($barcode)) && Strings::replace((string) $barcode, '/^Z/i') === Strings::replace($number, '/^Z/i')) {
				$matches[] = $record;
			}
		}
		if (count($matches) !== 1) {
			throw new TrackingFailure('invalid_identity');
		}
		$record = $matches[0];
		$status = $this->field($pool, $record, 'packetStatusId');
		if ($status === 3 || $status === '3') {
			return [new TrackingObservation(ShipmentStatus::Delivered, 'delivered')];
		}
		if ($status !== 2 && $status !== '2') {
			throw new TrackingFailure('unmapped');
		}
		$value = $this->field($pool, $record, 'storedUntil');
		$until = null;
		if ($value !== null) {
			$until = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Prague')) : false;
			if (!$until || $until->format('Y-m-d') !== $value) {
				throw new TrackingFailure('invalid_date');
			}
			$until = $until->setTime(23, 59, 59)->setTimezone(new \DateTimeZone('UTC'));
		}
		return [new TrackingObservation(ShipmentStatus::ReadyForPickup, 'ready_for_pickup', pickupUntil: $until)];
	}

	private function field(array $pool, array $record, string $field): mixed
	{
		$index = $record[$field] ?? null;
		if (!is_int($index) || !array_key_exists($index, $pool)) {
			throw new TrackingFailure('invalid_document');
		}
		return $pool[$index];
	}
}
