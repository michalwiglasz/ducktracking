<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeZone;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class IkeaEmailParser extends CarrierEmailParser
{
	private const OrderSender = 'do-not-reply@ikea.com';
	private const PickupSender = 'information@cm.order.email.ikea.com';

	public function __construct(Ikea $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return [self::OrderSender, self::PickupSender];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		if ($message->from === self::OrderSender) {
			return match ($message->subject) {
				'Potvrzení objednávky' => $this->confirmation($message),
				'Užíváte si své pohodlí?' => $this->collected($message),
				default => null,
			};
		}
		if ($message->from === self::PickupSender
			&& preg_match('/^Vaš[ae] objednávka (\d{10}) je připravena k vyzvednutí$/iuD', $message->subject, $match)) {
			return $this->ready($message, $match[1]);
		}
		return null;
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
		$product = $this->productLabel($message, 'položky Množství Mezisoučet ', ' Cena za zboží', '\[[^\]]+\]');
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null, sender: $this->carrier->label, orderReference: $order,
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
		$product = $this->productLabel($message, 'Výrobky k vyzvednutí v obchodním domě IKEA: ', ' []', '\[Image of [^\]]*\]');
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null, sender: $this->carrier->label, orderReference: $order,
			status: ShipmentStatus::ReadyForPickup, eventKind: 'pickup_ready', sentAt: $message->utcDate(),
			pickupAddress: $place, deliveryWindowStart: $start, deliveryWindowEnd: $end, label: $product,
			pickupUntil: NoticeDate::local($until, $message->sentAt), trackingUrl: $this->carrier->trackingUrl(null, null, $order));
	}

	private function productLabel(EmailMessage $message, string $heading, string $end, string $itemMarker): ?string
	{
		$parts = explode($heading, $message->text, 2);
		if (!isset($parts[1])) {
			return null;
		}
		$list = explode($end, $parts[1], 2)[0];
		$price = OrderProducts::Price;
		preg_match_all("~$itemMarker ([^\\[\\]]+?) ($price) Kč~u", $list, $rows, PREG_SET_ORDER);
		$products = new OrderProducts;
		foreach ($rows as [, $name, $amount]) {
			$products->add($name, $amount);
		}
		return $products->label();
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
		return new ShipmentNotice(carrier: $this->carrier->code, trackingNumber: null, sender: $this->carrier->label, orderReference: $order,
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
