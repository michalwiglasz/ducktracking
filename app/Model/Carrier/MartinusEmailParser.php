<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeImmutable;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

final class MartinusEmailParser implements CarrierEmailParser
{
	public function __construct(private Martinus $carrier) {}

	public function parse(EmailMessage $message): ?ShipmentNotice
	{
		if ($message->from !== 'objednavky@martinus.cz') {
			return null;
		}
		$kind = match (true) {
			(bool) preg_match('/^potvrzení objednávky č.\s*\d+$/iuD', $message->subject, $shop) => 'confirmation',
			(bool) preg_match('/^zpráva k vaší objednávce č.\s*\d+$/iuD', $message->subject, $shop) => 'message',
			(bool) preg_match('/^faktura, která šetří přírodu/iuD', $message->subject, $shop) => 'invoice',
			default => null,
		};
		if (!$kind) {
			return null;
		}

		$number = $message->field('/(?:objednávku č.|objednavku c.|číslo vaší objednávky:)\s*(\d+)\b/iu');
		if (!$number) {
			return null;
		}

		$sender = Strings::firstUpper(Strings::after($message->from, '@'));

		if ($kind === 'confirmation') {
			if (!preg_match('/Způsob doručení: ?Osobní odběr/iu', $message->text)) {
				return null;
			}

			$product = $message->field('/objednané zboží: ?(.+?) \d+ kč/iu');
			$pickupName = $message->field('/místo odběru: ?(.{1,255}?) telefonní/iu');

			return new ShipmentNotice(
				carrier: $this->carrier->code,
				trackingNumber: null,
				status: ShipmentStatus::Preparing,
				eventKind: $kind,
				sentAt: $message->sentAt,
				sender: $sender,
				pickupName: $pickupName,
				trackingUrl: $this->orderUrl($message),
				orderReference: $number,
				estimatedDeliveryAt: $this->eta($message),
				label: $product,
			);
		}

		if ($kind === 'message') {
			if (!str_contains($message->text, 'pripraveny v prodejne')) {
				return null;
			}

			$pickupUntilDays = (int) $message->field('/prevzit do (\d+) kalendarnich dni/iu');
			$pickupDate = $message->sentAt?->modify("+$pickupUntilDays days");
			$pickupName = $message->field('/v prodejne \((.{1,255}?) \/ tel\./iu');

			return new ShipmentNotice(
				carrier: $this->carrier->code,
				trackingNumber: null,
				status: ShipmentStatus::ReadyForPickup,
				eventKind: $kind,
				sentAt: $message->sentAt,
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
				sentAt: $message->sentAt,
				sender: $sender,
				orderReference: $number,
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
