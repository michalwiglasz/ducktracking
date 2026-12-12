<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeImmutable;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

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
			(bool) preg_match('/^potvrzení objednávky č\.\s*(\d+)$/iuD', $message->subject, $subjectMatch) => 'confirmation',
			(bool) preg_match('/^zpráva k vaší objednávce č\.\s*(\d+)$/iuD', $message->subject, $subjectMatch) => 'message',
			(bool) preg_match('/^faktura, která šetří přírodu/iuD', $message->subject, $subjectMatch) => 'invoice',
			default => null,
		};
		if (!$kind) {
			return null;
		}

		$number = $message->field('/(?:objednávku č\.|objednavku c\.|číslo vaší objednávky:)\s*(\d+)\b/iu');
		if (!$number || (isset($subjectMatch[1]) && $subjectMatch[1] !== $number)) {
			return null;
		}

		$sender = 'Martinus.cz';

		if ($kind === 'confirmation') {
			if (!preg_match('/Způsob doručení: ?Osobní odběr/iu', $message->text)) {
				return null;
			}

			$products = new OrderProducts;
			if (preg_match('/objednané zboží:\s*(.+?)(?= Způsob platby:| Místo odběru:| Celková suma:|$)/iu', $message->text, $list)) {
				$price = OrderProducts::Price;
				preg_match_all("~\\G\\s*(.+?) ($price) Kč~iu", $list[1], $rows, PREG_SET_ORDER);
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
				sender: $sender,
				pickupName: $pickupName,
				trackingUrl: $this->orderUrl($message),
				orderReference: $number,
				estimatedDeliveryAt: $this->eta($message),
				label: $products->label(),
			);
		}

		if ($kind === 'message') {
			if (!preg_match('/připraven[ýy] v prodejně|pripraveny v prodejne/iu', $message->text)) {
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
				sender: $sender,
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
				sender: $sender,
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
