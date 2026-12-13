<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, OrderProducts, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

final class AlzaEmailParser extends CarrierEmailParser
{
	public function __construct(Alza $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['sluzebnicek@alza.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		if (($subject = Strings::match($message->subject, '~^Objednávka (\d{1,100}) byla zrušena$~iuD')) !== null) {
			$order = $message->field('~\bobjednávka (\d+) byla zrušena(?=[,.!]|$)~iu');
			return $this->cancellation($message, $subject[1], $order);
		}
		if (($subject = Strings::match($message->subject, '~^Zrušení objednávky (\d{1,100})$~iuD')) !== null) {
			$order = $message->field('~\b(\d+) Potvrzujeme zrušení objednávky\b~iu');
			if (Strings::match($message->text, '~\bpotvrzujeme, že je objednávka zrušena(?=[.!]|$)~iu') === null) {
				return null;
			}
			return $this->cancellation($message, $subject[1], $order);
		}
		$subject = Strings::match(
			$message->subject,
			'/^(Už to chystáme\. \/ Obj\. č\.|Informace o zpoždění objednávky č\.|Připraveno v AlzaBoxu \/ Obj\. č\.) (\d+)$/uD',
		);
		if ($subject === null) {
			return null;
		}
		$order = $message->field('/\bobjednávk[au] (\d+)\b/iu');
		if ($order !== $subject[2] || Strings::match($message->text, '/(?:Doprava\s*[-–]\s*AlzaBox|právě dorazila do AlzaBoxu)/iu') === null) {
			return null;
		}
		$status = match ($subject[1]) {
			'Už to chystáme. / Obj. č.' => ShipmentStatus::Preparing,
			'Připraveno v AlzaBoxu / Obj. č.' => ShipmentStatus::ReadyForPickup,
			default => null,
		};
		$eta = null;
		if (($m = Strings::match($message->text, '/Předpokládaný termín doručení (?:je nejpozději |\p{L}+ )(\d{1,2}\.\s*\d{1,2}\.) (?:do )?(\d{1,2}:\d{2})/iu')) !== null) {
			$eta = NoticeDate::local("$m[1] $m[2]", $message->sentAt);
		}
		$code = $status === ShipmentStatus::ReadyForPickup ? $this->pickupCode($message) : null;
		$until = $message->field('/K vyzvednutí do\s*:?\s*(?:\d{3} ?\d{3} (?:[\d ,.]+ Kč )?)?(?:\p{L}+ )?(\d{1,2}\.\s*\d{1,2}\.\s*(?:\d{4}\s+)?\d{1,2}:\d{2})/iu');
		return new ShipmentNotice($this->carrier->code, null, $status, $status?->value ?? 'delay_notice', $message->utcDate(),
			pickupCode: $code,
			pickupName: $message->field('/dorazila do AlzaBoxu - (.{1,245}?) na adrese/iu'),
			pickupAddress: $message->field('/dorazila do AlzaBoxu .{1,255}? na adrese (.{1,255}?)\s*\. \( mapa/iu'),
			pickupUntil: NoticeDate::local($until, $message->sentAt), trackingUrl: $this->orderUrl($message),
			orderReference: $order, estimatedDeliveryAt: $eta, label: $this->productLabel($message));
	}

	private function cancellation(EmailMessage $message, string $subjectOrder, ?string $order): ?ShipmentNotice
	{
		if ($order !== $subjectOrder) {
			return null;
		}

		return new ShipmentNotice(
			$this->carrier->code, null, ShipmentStatus::Cancelled, 'order_cancelled', $message->utcDate(),
			orderReference: $order, requiresExistingShipment: true,
		);
	}

	private function pickupCode(EmailMessage $message): ?string
	{
		$matches = Strings::matchAll($message->text, '/\bKód pro vyzvednutí\s*:?\s*(?:(?:Částka k úhradě )?K vyzvednutí do )?(\d{3} ?\d{3})\b(?!\s*Kč)/iu', patternOrder: true);
		$codes = array_unique(str_replace(' ', '', $matches[1]));
		return count($codes) === 1 ? reset($codes) : null;
	}

	private function productLabel(EmailMessage $message): ?string
	{
		$products = new OrderProducts;
		$price = OrderProducts::Price;
		$seen = [];
		foreach ($message->links as $url => $caption) {
			if (($code = Strings::match($url, '~^https://www\.alza\.cz/kod/([a-z0-9_-]+)(?:\?|$)~i')) === null) {
				continue;
			}
			$name = Strings::replace($caption, '/^\d+\s*[x×]\s+/u');
			if (Strings::match($name, '/^(?:Doprava|Sleva)\b/iu') !== null || isset($seen[strtolower($code[1])])) {
				continue;
			}
			$seen[strtolower($code[1])] = true;
			$pos = strpos($message->text, $caption);
			$amount = null;
			if ($pos !== false
				&& ($match = Strings::match($message->text, "~\\G (?:\\d+\\s*[x×] )?($price) Kč~u", offset: $pos + strlen($caption))) !== null) {
				$amount = $match[1];
			}
			$products->add($name, $amount);
		}
		if (!$seen) {
			$rows = Strings::matchAll($message->text, "~\\b\\d+\\s*[x×] (?!Doprava\\b|Sleva\\b)([^<>]{1,255}?) ($price) Kč~iu");
			foreach ($rows as [, $name, $amount]) {
				$products->add($name, $amount);
			}
		}
		return $products->label();
	}

	private function orderUrl(EmailMessage $message): ?string
	{
		foreach (array_keys($message->links) as $url) {
			if (($parts = Strings::match($url, '~^https://www\.alza\.cz/((?:my-account|muj-ucet)/(?:order-details|objednavka)-\d+\.htm)\?([^#]+)$~D')) !== null) {
				parse_str($parts[2], $query);
				if (is_string($query['x'] ?? null) && $query['x'] !== '' && !isset($query['aopid'])) {
					return 'https://www.alza.cz/' . $parts[1] . '?x=' . rawurlencode($query['x']);
				}
			}
		}
		return null;
	}
}
