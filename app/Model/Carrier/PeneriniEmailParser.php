<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class PeneriniEmailParser extends CarrierEmailParser
{
	public function __construct(Penerini $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['eshop@penerini.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		$ready = preg_match('~^Objednávka (\d{1,100}) připravena k vyzvednutí$~iuD', $message->subject, $subject) === 1;
		if (!$ready && !preg_match('~^Přijatá objednávka č\. (\d{1,100})$~iuD', $message->subject, $subject)) {
			return null;
		}
		$order = $message->field('~Kód objednávky:\s*(\d+)\b~iu');
		$price = OrderProducts::Price;
		$summary = $message->field('~Obsah objednávky Kód Položka Mn\. Cena za (?:kus|m\.\s*j\.) (?:Sleva )?Cena (.+?) CENA CELKEM:~iu');
		if ($order !== $subject[1] || $summary === null
			|| !preg_match("~^(.+?) Osobní odběr na prodejně v Brně 1 $price Kč(?: 0\\s*%)? $price Kč\\b~iu", $summary, $table)) {
			return null;
		}

		$address = $pickupDays = null;
		if ($ready) {
			$readyOrder = $message->field('~vaše objednávka číslo (\d+) je nachystána k vyzvednutí~iu');
			$address = $message->field('~k vyzvednutí na adrese:\s*Penerini coffee shop,\s*(.{1,230}?)\.\s*Vyzvednout~iu');
			if ($readyOrder !== $order || $address === null) {
				return null;
			}
			$pickupDays = $message->field('~Zásilka bude uložena k vyzvednutí po dobu (\d{1,3}) pracovn(?:í|ích) (?:den|dny|dní|dnů)\b~iu');
		}
		return new ShipmentNotice($this->carrier->code, null, $ready ? ShipmentStatus::ReadyForPickup : ShipmentStatus::Preparing,
			$ready ? 'pickup_ready' : 'order_confirmation', $message->utcDate(), sender: $this->carrier->label,
			pickupName: 'Prodejna Penerini v Brně', pickupAddress: $address,
			orderReference: $order, label: $this->productLabel($table[1]),
			pickupWorkingDays: $pickupDays === null ? null : (int) $pickupDays);
	}

	private function productLabel(string $table): ?string
	{
		// Plain-text conversions of HTML may interleave link targets and image markers with the rows.
		$table = preg_replace('~(?:<https?://[^>]+>|\[{1,2}https?://\S+)~i', '', $table) ?? $table;
		$price = OrderProducts::Price;
		$products = new OrderProducts;
		preg_match_all("~\\G\\s*[A-Z0-9][A-Z0-9_./-]* (.{1,255}?) \\d+(?: ks)? ($price) Kč(?: \\d+(?:[,.]\\d+)?\\s*%)? $price Kč\\b~u", $table, $rows, PREG_SET_ORDER);
		foreach ($rows as [, $name, $unitPrice]) {
			$products->add($name, $unitPrice);
		}
		return $products->label();
	}
}
