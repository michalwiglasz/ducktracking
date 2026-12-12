<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeZone;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class VaseKrmivoEmailParser extends CarrierEmailParser
{
	public function __construct(VaseKrmivo $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['info@vase-krmivo.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		if (!preg_match('/^(Potvrzení|Stav) Vaší objednávky na www\.vase-krmivo\.cz, číslo: (\d{1,100})$/iuD', $message->subject, $subject)) {
			return null;
		}
		$order = $message->field('/(?:Číslo Vaší objednávky je|k Vaší objednávce|Vaše objednávka)\s+(\d+)\b/iu');
		if ($order !== $subject[2]) {
			return null;
		}

		if (mb_strtolower($subject[1]) === 'potvrzení') {
			$place = $message->field('/Zvolený způsob dopravy: (.{1,255}?) Zvolený způsob úhrady:/iu');
			if ($place === null || !str_starts_with($place, 'Prodejna ')) {
				return null;
			}
			$products = new OrderProducts;
			$table = explode('Název Množství m/ks Cena bez DPH Cena s DPH ', $message->text, 2);
			if (isset($table[1])) {
				$price = OrderProducts::Price;
				// The last column is the line total including VAT.
				preg_match_all("~\\G\\s*(.{1,255}?) \\(skladem\\) (\\d+) ($price) Kč(?: ($price) Kč)?~iu", $table[1], $rows, PREG_SET_ORDER);
				foreach ($rows as $row) {
					$products->add($row[1], $row[4] ?? $row[3], (int) $row[2]);
				}
			}
			return new ShipmentNotice($this->carrier->code, null, ShipmentStatus::Registered, 'order_confirmation', $message->utcDate(),
				sender: $this->carrier->label, pickupName: $place, orderReference: $order, label: $products->label());
		}

		$address = $message->field('/je připravena k osobnímu odběru na naší prodejně (.{1,255}?)\. Zboží si prosím vyzvedněte/iu');
		if ($address !== null) {
			$days = $message->field('/vyzvedněte během (\d{1,3}) dn[íů]\b/iu');
			$until = $days === null ? null : $message->sentAt?->setTimezone(new DateTimeZone('Europe/Prague'))->modify("+$days days");
			return new ShipmentNotice($this->carrier->code, null, ShipmentStatus::ReadyForPickup, 'pickup_ready', $message->utcDate(),
				sender: $this->carrier->label, pickupAddress: $address, pickupUntil: NoticeDate::local($until, $message->sentAt), orderReference: $order);
		}

		if (str_contains($message->text, 'přijali platbu (potvrzení platby)') && str_contains($message->text, 'Objednávka bude předána expedici ke kompletaci.')) {
			// Payment alone does not identify the delivery method.
			return new ShipmentNotice($this->carrier->code, null, ShipmentStatus::Preparing, 'payment_received', $message->utcDate(),
				sender: $this->carrier->label, orderReference: $order, requiresExistingShipment: true);
		}
		return null;
	}
}
