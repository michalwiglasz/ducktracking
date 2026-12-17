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
		$status = match ($this->field($pool, $record, 'packetStatusId')) {
			31, '31' => ShipmentStatus::InTransit,
			2, '2' => ShipmentStatus::ReadyForPickup,
			3, '3' => ShipmentStatus::Delivered,
			default => throw new TrackingFailure('unmapped'),
		};
		$until = null;
		if ($status === ShipmentStatus::ReadyForPickup && ($value = $this->field($pool, $record, 'storedUntil')) !== null) {
			$until = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Prague')) : false;
			if (!$until || $until->format('Y-m-d') !== $value) {
				throw new TrackingFailure('invalid_date');
			}
			$until = $until->setTime(23, 59, 59)->setTimezone(new \DateTimeZone('UTC'));
		}
		[$place, $address] = $this->deliveryPlace($pool, $record);
		return [new TrackingObservation($status, $status->value, pickupUntil: $until, place: $place, address: $address)];
	}

	/** @return array{?string, ?string} */
	private function deliveryPlace(array $pool, array $record): array
	{
		$place = $this->optionalText($pool, $record, 'branchAddress');
		$address = $this->optionalText($pool, $record, 'branchAddressFull');
		if ($address === null) {
			$homeDelivery = $place !== null && Strings::match($place, '/\b(?:domů|na adresu)\b/iu') !== null;
			return [$homeDelivery ? 'Doručení na adresu' : $place, null];
		}

		$lines = array_filter(
			array_map(Strings::trim(...), explode("\n", Strings::normalizeNewLines($address))),
			static fn(string $line): bool => $line !== '',
		);
		// The display label can end with the same street shown in the full address.
		$street = $place === null ? null : Strings::after($place, ', ', -1);
		if ($street !== null && in_array($street, $lines, true)) {
			$place = Strings::before($place, ', ', -1);
		}
		$address = implode(', ', $lines);
		return [$place, mb_strlen($address) <= 255 ? $address : null];
	}

	private function optionalText(array $pool, array $record, string $field): ?string
	{
		$index = $record[$field] ?? null;
		$value = is_int($index) ? ($pool[$index] ?? null) : null;
		if (!is_string($value)) {
			return null;
		}
		$value = Strings::trim($value);
		return $value !== '' && mb_strlen($value) <= 255 ? $value : null;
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
