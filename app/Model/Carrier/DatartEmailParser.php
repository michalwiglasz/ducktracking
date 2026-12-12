<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class DatartEmailParser extends CarrierEmailParser
{
	public function __construct(Datart $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['noreply@datart.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		if (mb_strtolower($message->subject) === 'vaše objednávka byla stornována') {
			$order = $message->field('~storno Vaší objednávky číslo (\d{1,100}) ze dne~iu');
			return $order === null ? null : new ShipmentNotice(
				$this->carrier->code, null, ShipmentStatus::Cancelled, 'order_cancelled', $message->utcDate(),
				sender: $this->carrier->label, orderReference: $order, requiresExistingShipment: true,
			);
		}

		[$status, $kind] = match (true) {
			preg_match('~^Potvrzení objednávky číslo (\d{1,100})$~iuD', $message->subject, $subject) === 1 => [ShipmentStatus::Preparing, 'order_confirmation'],
			preg_match('~^Máte zaplaceno! Přijatá platba k objednávce (\d{1,100})$~iuD', $message->subject, $subject) === 1 => [ShipmentStatus::Preparing, 'payment_received'],
			preg_match('~^Objednávka č\. (\d{1,100}) je na cestě na prodejnu$~iuD', $message->subject, $subject) === 1 => [ShipmentStatus::InTransit, 'in_transit'],
			preg_match('~^Vaše objednávka (\d{1,100}) je připravena k vyzvednutí$~iuD', $message->subject, $subject) === 1 => [ShipmentStatus::ReadyForPickup, 'pickup_ready'],
			preg_match('~^(?:Daňový doklad k objednávce|Faktura k Vaší objednávce) (\d{1,100})$~iuD', $message->subject, $subject) === 1 => [ShipmentStatus::Delivered, 'pickup_collected'],
			default => [null, null],
		};
		if ($status === null) {
			return null;
		}
		$order = $message->field('~(?:objednávk[ayu] (?:s )?číslem|(?:objednávk[ay]|objednávkou|objednávce) číslo|přijetí platby k objednávce) (\d+)\b~iu');
		if ($order !== $subject[1]) {
			return null;
		}

		$shop = $message->field(match ($status) {
			ShipmentStatus::ReadyForPickup => '~už se na Vás těší na prodejně (.{1,235}? - DATART)\b~iu',
			ShipmentStatus::InTransit => '~je na cestě na prodejnu (.{1,235}? - DATART)\b~iu',
			default => '~Dodací adresa (.{1,235}? - DATART)\b~iu',
		});
		$ready = $status === ShipmentStatus::ReadyForPickup;
		if (!$this->isStorePickup($message, $ready && $shop !== null)
			|| (($ready || $status === ShipmentStatus::InTransit) && $shop === null)) {
			return null;
		}

		$address = $ready ? $message->field('~Adresa prodejny ' . preg_quote($shop, '~') . ' (.{1,255}?) Způsob platby~iu') : null;
		$pickupCode = $ready ? $message->field('~Váš PIN pro vyzvednutí je:\s*(\d{1,16})\b~iu') : null;
		$until = $ready ? $message->field('~Posledním dnem pro vyzvednutí objednávky je (\d{1,2}\.\s*\d{1,2}\.\s*\d{4})\b~iu') : null;
		$eta = $kind === 'order_confirmation'
			? $message->field('~zboží bude připraveno nejdříve (\d{1,2}\.\s*\d{1,2}\.\s*\d{4} \d{1,2}:\d{2})\b~iu')
			: null;

		return new ShipmentNotice(
			$this->carrier->code, null, $status, $kind, $message->utcDate(),
			sender: $this->carrier->label, pickupCode: $pickupCode, pickupName: $shop, pickupAddress: $address,
			pickupUntil: NoticeDate::local($until, $message->sentAt), trackingUrl: $this->orderUrl($message),
			orderReference: $order, estimatedDeliveryAt: NoticeDate::local($eta, $message->sentAt),
			label: $this->productLabel($message->text), requiresExistingShipment: $status === ShipmentStatus::Delivered,
		);
	}

	private function isStorePickup(EmailMessage $message, bool $readyAtStore): bool
	{
		preg_match_all('~(?:Způsob doručení|Zvolený způsob dopravy) ([^:]{1,120}?)(?= Způsob platby| Dodací adresa| CELKEM| Potřebujete poradit|$)~iu',
			$message->text, $delivery);
		if (!$delivery[1]) {
			return $readyAtStore && !preg_match('~Způsob doručení|Zvolený způsob dopravy~iu', $message->text);
		}
		foreach ($delivery[1] as $method) {
			if (!preg_match('~^(?:Osobní odběr|RYCHL\s*ART\s*[-–]\s*vyzvednutí do 30 minut)$~iuD', trim($method))) {
				return false;
			}
		}

		return true;
	}

	private function orderUrl(EmailMessage $message): ?string
	{
		$links = [];
		foreach ($message->links as $url => $caption) {
			if ($caption === 'Detail objednávky'
				&& preg_match('~^https://(?:www\.)?datart\.cz/zakaznicka-sekce/detail-objednavky\?orderId=[\w%-]+$~D', $url)) {
				$links[] = $url;
			}
		}

		return count($links) === 1 ? $links[0] : null;
	}

	private function productLabel(string $text): ?string
	{
		if (!preg_match('~Název produktu Počet kusů Cena (.+?) Dopravné~iu', $text, $table)) {
			return null;
		}
		$price = OrderProducts::Price;
		$products = new OrderProducts;
		preg_match_all("~\\G\\s*(.{1,255}?) (?:skladem|připravujeme|připraveno k odběru|fakturováno) (\\d+)(?: ks)? ($price) Kč\\b~iu",
			$table[1], $rows, PREG_SET_ORDER);
		foreach ($rows as [, $name, $quantity, $linePrice]) {
			$products->add($name, $linePrice, (int) $quantity);
		}

		return $products->label();
	}
}
