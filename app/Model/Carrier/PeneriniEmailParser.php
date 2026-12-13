<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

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
		$ready = ($subject = Strings::match($message->subject, '~^Objednávka (\d{1,100}) připravena k vyzvednutí$~iuD')) !== null;
		if (!$ready && ($subject = Strings::match($message->subject, '~^Přijatá objednávka č\. (\d{1,100})$~iuD')) === null) {
			return null;
		}
		$order = $message->field('~Kód objednávky:\s*(\d+)\b~iu');
		$price = OrderProducts::Price;
		$summary = $message->field('~Obsah objednávky Kód Položka Mn\. Cena za (?:kus|m\.\s*j\.) (?:Sleva )?Cena (.+?) CENA CELKEM:~iu');
		if ($order !== $subject[1] || $summary === null
			|| ($table = Strings::match($summary, "~^(.+?) Osobní odběr na prodejně v Brně 1 $price Kč(?: 0\\s*%)? $price Kč\\b~iu")) === null) {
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
			$ready ? 'pickup_ready' : 'order_confirmation', $message->utcDate(),
			pickupName: 'Prodejna Penerini v Brně', pickupAddress: $address,
			orderReference: $order, label: $this->productLabel($table[1]),
			pickupWorkingDays: $pickupDays === null ? null : (int) $pickupDays);
	}

	private function productLabel(string $table): ?string
	{
		// Plain-text conversions of HTML may interleave link targets and image markers with the rows.
		$table = Strings::replace($table, '~(?:<https?://[^>]+>|\[{1,2}https?://\S+)~i');
		$price = OrderProducts::Price;
		$products = new OrderProducts;
		$rows = Strings::matchAll($table, "~\\G\\s*[A-Z0-9][A-Z0-9_./-]* (.{1,255}?) \\d+(?: ks)? ($price) Kč(?: \\d+(?:[,.]\\d+)?\\s*%)? $price Kč\\b~u");
		foreach ($rows as [, $name, $unitPrice]) {
			$products->add($name, $unitPrice);
		}
		return $products->label();
	}
}
