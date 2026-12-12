<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class LuxorEmailParser extends CarrierEmailParser
{
	public function __construct(Luxor $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['info@luxor.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		if (preg_match('~^Daňový doklad k objednávce č\. (\d{1,100})$~iuD', $message->subject, $subject)) {
			$order = $message->field('~\bobjednávce (?:č\. )?(\d+)\b~iu');
			return $order === $subject[1]
				? new ShipmentNotice($this->carrier->code, null, ShipmentStatus::Delivered, 'pickup_collected', $message->utcDate(),
					sender: $this->carrier->label, orderReference: $order, requiresExistingShipment: true)
				: null;
		}

		if (!preg_match('~^Vaše objednávka č\. (\d{1,100}) (byla přijata|je připravena na prodejně)$~iuD', $message->subject, $subject)) {
			return null;
		}
		$order = $message->field('~(?:Číslo vaší objednávky je |objednávk[ay] (?:pod )?č\. )(\d+)\b~iu');
		$shop = $message->field('~Informace o prodejně (Knihkupectví Luxor\b.{1,235}?)(?= Otevírací doba| Jak se k nám dostanete|$)~iu');
		$summary = $message->field('~(?:Vaše objednávka obsahuje|Na prodejně je připraveno):? (.+?) Celková cena~iu');
		if ($order !== $subject[1] || $shop === null || $summary === null
			|| !preg_match('~^(.+?) Vyzvednutí v prodejně \d+(?:[,.]\d{2})? Kč\b~iu', $summary, $items)) {
			return null;
		}

		$ready = mb_strtolower($subject[2]) === 'je připravena na prodejně';
		$eta = $ready ? null : $message->field('~Předpokládané doručení: (\d{1,2}\.\s*\d{1,2}\.\s*\d{4})\b~iu');
		$pickupDays = $ready ? $message->field('~Objednávka na vás počká (\d{1,3}) pracovn(?:í|ích) (?:den|dny|dní|dnů)\b~iu') : null;
		$links = [];
		foreach ($message->links as $url => $caption) {
			if ($caption === $order && preg_match('~^https://(?:www\.)?luxor\.cz/detail-objednavky/[\da-f]{8}(?:-[\da-f]{4}){3}-[\da-f]{12}$~iD', $url)) {
				$links[] = $url;
			}
		}
		return new ShipmentNotice($this->carrier->code, null, $ready ? ShipmentStatus::ReadyForPickup : ShipmentStatus::Preparing,
			$ready ? 'pickup_ready' : 'order_confirmation', $message->utcDate(), sender: $this->carrier->label,
			pickupName: $shop, estimatedDeliveryAt: NoticeDate::local($eta, $message->sentAt), orderReference: $order,
			trackingUrl: count($links) === 1 ? $links[0] : null, label: $this->productLabel($items[1], $message->links),
			pickupWorkingDays: $pickupDays === null ? null : (int) $pickupDays);
	}

	private function productLabel(string $items, array $links): ?string
	{
		$products = new OrderProducts;
		$price = OrderProducts::Price;
		preg_match_all("~\\G\\s*(.{1,255}?) ($price) Kč Počet:\\s*\\d+\\b~iu", $items, $rows, PREG_SET_ORDER);
		foreach ($rows as [, $name, $price]) {
			foreach ($links as $url => $caption) {
				if (preg_match('~^https://(?:www\.)?luxor\.cz/v/\d+/~i', $url)
					&& ($name === $caption || str_starts_with($name, "$caption "))) {
					$name = $caption;
					break;
				}
			}
			$products->add($name, $price);
		}
		return $products->label();
	}
}
