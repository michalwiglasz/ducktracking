<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeZone;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class IkeaEmailParser implements CarrierEmailParser
{
	public function __construct(private Ikea $carrier) {}

	public function parse(EmailMessage $message): ?ShipmentNotice
	{
		if ($message->from === 'do-not-reply@ikea.com') {
			return match ($message->subject) {
				'Potvrzení objednávky' => $this->confirmation($message),
				'Užíváte si své pohodlí?' => $this->collected($message),
				default => null,
			};
		}
		if ($message->from === 'information@cm.order.email.ikea.com' && $message->subject === 'Potvrzení přeplánování') {
			return $this->rescheduled($message);
		}
		if ($message->from === 'information@cm.order.email.ikea.com'
			&& preg_match('/^Vaš[ae] objednávka (\d{10}) je připravena k vyzvednutí$/iuD', $message->subject, $match)) {
			return $this->ready($message, $match[1]);
		}
		return null;
	}

	private function rescheduled(EmailMessage $message): ?ShipmentNotice
	{
		if ($message->field('/Klikni a vyzvedni - (.{1,80}?) Stav doručení:/iu') !== 'obchodní dům'
			|| !str_contains($message->text, 'Stav doručení: Zpracovává se')) {
			return null;
		}
		preg_match_all('/Nové datum a čas: (\d{1,2}\.\s*\d{1,2}\.\s*\d{4}) (\d{1,2}:\d{2}) [-–] (\d{1,2}:\d{2})/iu', $message->text, $slots, PREG_SET_ORDER);
		if (!$slots || count(array_unique(array_column($slots, 0))) !== 1) {
			return null;
		}
		[, $date, $startTime, $endTime] = $slots[0];
		$start = NoticeDate::local("$date $startTime", $message->sentAt);
		$end = NoticeDate::local("$date $endTime", $message->sentAt);
		if (!$start || !$end || $end <= $start) {
			return null;
		}
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null,
			status: ShipmentStatus::Preparing, eventKind: 'pickup_rescheduled', sentAt: $message->utcDate(),
			deliveryWindowStart: $start, deliveryWindowEnd: $end, requiresExistingShipment: true);
	}

	private function confirmation(EmailMessage $message): ?ShipmentNotice
	{
		$order = $message->field('/Číslo objednávky\*?:?\s+(\d{10})\b/iu');
		// Read every address before testing the operator, including third-party collection points.
		$place = $message->field('/Adresa výdejního místa \(\d+ of \d+\)\*? (.{1,255}?) CZ\b/iu');
		if (!$order || !$this->isIkeaLocation($place) || !str_contains($message->text, 'Klikni a vyzvedni')
			|| preg_match('/Adresa výdejního místa \((?!1 of 1\))/iu', $message->text)) {
			return null;
		}
		[$start, $end] = $this->slot($message);
		$product = $message->field('/položky Množství Mezisoučet \[[^\]]+\] (.{1,255}?) (?=\d[\d ]*,\d{2} Kč)/iu');
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null, orderReference: $order,
			status: ShipmentStatus::Preparing, eventKind: 'pickup_confirmation', sentAt: $message->utcDate(),
			pickupAddress: $place, deliveryWindowStart: $start, deliveryWindowEnd: $end, label: $product,
			trackingUrl: $this->carrier->trackingUrl(null, null, $order));
	}

	private function ready(EmailMessage $message, string $order): ?ShipmentNotice
	{
		$place = $message->field('/připravena k vyzvednutí v obchodním domě IKEA: (.{1,255}?) CZ\b/iu');
		if (!$this->isIkeaLocation($place) || $order !== $message->field('/Číslo objednávky:\s*(\d{10})\b/iu')
			|| $order !== $message->field('/Klikni a vyzvedni (\d{10}) je připravena/iu')) {
			return null;
		}
		[$start, $end] = $this->slot($message);
		$until = str_contains($message->text, 'vyzvedněte nejpozději do dvou dnů')
			? $message->sentAt?->setTimezone(new DateTimeZone('Europe/Prague'))->modify('+2 days')
			: null;
		$product = $message->field('/Výrobky k vyzvednutí v obchodním domě IKEA: \[Image of [^\]]*\] (.{1,255}?) (?=\d[\d ]* Kč)/iu');
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null, orderReference: $order,
			status: ShipmentStatus::ReadyForPickup, eventKind: 'pickup_ready', sentAt: $message->utcDate(),
			pickupAddress: $place, deliveryWindowStart: $start, deliveryWindowEnd: $end, label: $product,
			pickupUntil: NoticeDate::local($until, $message->sentAt), trackingUrl: $this->carrier->trackingUrl(null, null, $order));
	}

	private function collected(EmailMessage $message): ?ShipmentNotice
	{
		$order = $message->field('/objednávka (\d{10}) byla vyzvednuta dne/iu');
		$service = $message->field('/(Výdejní (?:místo(?: - [\p{L} ]+)?|box)) - \d+ Stav dopravy:/iu');
		if (!$order || $service !== 'Výdejní místo - obchodní dům' || !str_contains($message->text, 'Stav dopravy: Vyzvednuto Zákazníkem')) {
			return null;
		}
		$date = $message->field('/byla vyzvednuta dne \p{L}+, (\d{1,2}\.\s*\p{L}+ \d{4} v \d{1,2}:\d{2})/iu');
		$at = $date === null ? null : NoticeDate::local(str_replace(' v ', ' ', $date), $message->sentAt);
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null, orderReference: $order,
			status: ShipmentStatus::Delivered, eventKind: 'pickup_collected', sentAt: $at ?? $message->utcDate(),
			trackingUrl: $this->carrier->trackingUrl(null, null, $order));
	}

	private function isIkeaLocation(?string $place): bool
	{
		return $place !== null && str_starts_with($place, 'IKEA ')
			&& !str_contains($place, ';')
			&& !preg_match('/\b(?:PPL|AlzaBox|DPD|GLS|Zásilkovna|Balíkovna|Z-BOX)\b/iu', $place);
	}

	private function slot(EmailMessage $message): array
	{
		if (!preg_match('/(?:Datum vyzvednutí:|Váš zvolený časový slot:) \p{L}+,? (\d{1,2}\.\s*\p{L}+ \d{4}) (?:od )?(\d{1,2}:\d{2})\s*(?:–|-|do)\s*(\d{1,2}:\d{2})/iu', $message->text, $match)) {
			return [null, null];
		}
		$start = NoticeDate::local("$match[1] $match[2]", $message->sentAt);
		$end = NoticeDate::local("$match[1] $match[3]", $message->sentAt);
		return $start && $end && $start < $end ? [$start, $end] : [null, null];
	}
}
