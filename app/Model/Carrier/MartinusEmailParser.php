<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeImmutable;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

final class MartinusEmailParser extends CarrierEmailParser
{
	public function __construct(Martinus $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['objednavky@martinus.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		$kind = match (true) {
			($subjectMatch = Strings::match($message->subject, '/^potvrzení objednávky č\.\s*(\d+)$/iuD')) !== null => 'confirmation',
			($subjectMatch = Strings::match($message->subject, '/^zpráva k vaší objednávce č\.\s*(\d+)$/iuD')) !== null => 'message',
			($subjectMatch = Strings::match($message->subject, '/^faktura, která šetří přírodu/iuD')) !== null => 'invoice',
			default => null,
		};
		if (!$kind) {
			return null;
		}

		$number = $message->field('/(?:objednávku č\.|objednavku c\.|číslo vaší objednávky:)\s*(\d+)\b/iu');
		if (!$number || (isset($subjectMatch[1]) && $subjectMatch[1] !== $number)) {
			return null;
		}

		if ($kind === 'confirmation') {
			if (Strings::match($message->text, '/Způsob doručení: ?Osobní odběr/iu') === null) {
				return null;
			}

			$products = new OrderProducts;
			if (($list = Strings::match($message->text, '/objednané zboží:\s*(.+?)(?= Způsob platby:| Místo odběru:| Celková suma:|$)/iu')) !== null) {
				$price = OrderProducts::Price;
				$rows = Strings::matchAll($list[1], "~\\G\\s*(.+?) ($price) Kč~iu");
				foreach ($rows as [, $name, $amount]) {
					$products->add($name, $amount);
				}
			}
			$pickupName = $message->field('/místo odběru: ?(.{1,255}?) telefonní/iu');

			return new ShipmentNotice(
				carrier: $this->carrier->code,
				trackingNumber: null,
				status: ShipmentStatus::Preparing,
				eventKind: $kind,
				sentAt: $message->utcDate(),
				pickupName: $pickupName,
				trackingUrl: $this->orderUrl($message),
				orderReference: $number,
				estimatedDeliveryAt: $this->eta($message),
				label: $products->label(),
			);
		}

		if ($kind === 'message') {
			if (Strings::match($message->text, '/připraven[ýy] v prodejně|pripraveny v prodejne/iu') === null) {
				return null;
			}

			$pickupUntilDays = $message->field('/(?:převzít|prevzit) do (\d{1,3}) (?:kalendářních dní|kalendarnich dni)/iu');
			$pickupDate = $pickupUntilDays === null ? null : $message->sentAt?->setTimezone(new \DateTimeZone('Europe/Prague'))->modify("+$pickupUntilDays days");
			$pickupName = $message->field('/v prodejn[ěe] \((.{1,255}?) \/ tel\./iu');

			return new ShipmentNotice(
				carrier: $this->carrier->code,
				trackingNumber: null,
				status: ShipmentStatus::ReadyForPickup,
				eventKind: $kind,
				sentAt: $message->utcDate(),
				pickupName: $pickupName,
				pickupUntil: NoticeDate::local($pickupDate, $message->sentAt),
				orderReference: $number,
			);
		}

		if ($kind === 'invoice') {
			return new ShipmentNotice(
				carrier: $this->carrier->code,
				trackingNumber: null,
				status: ShipmentStatus::Delivered,
				eventKind: $kind,
				sentAt: $message->utcDate(),
				orderReference: $number,
				requiresExistingShipment: true,
			);
		}

		return null;
	}

	private function eta(EmailMessage $message): ?DateTimeImmutable
	{
		$etaString = $message->field('/\(zboží byste mohli mít doma ([^\)]+)\)/iu');
		return NoticeDate::local($etaString, $message->sentAt);
	}

	private function orderUrl(EmailMessage $message): ?string
	{
		foreach (array_keys($message->links) as $url) {
			if (str_starts_with($url, 'https://www.martinus.cz/my/orders/')) {
				return $url;
			}
		}
		return null;
	}
}
