<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

final class ZasilkovnaEmailParser extends CarrierEmailParser
{
	private const MONTHS = ['ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];

	public function __construct(Zasilkovna $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['noreply@zasilkovna.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		if ($message->subject === 'Zásilku jste si úspěšně přesměrovali') {
			return $this->parseRedirection($message);
		}

		$kind = match ($message->subject) {
			'Převzali jsme zásilku', 'Zásilka byla převzata', 'Vaše zásilka byla přijata k přepravě' => 'shipped',
			'Zásilka je připravena k výdeji', 'Vaše zásilka je připravena k vyzvednutí' => 'ready_for_pickup',
			'Připomenutí nevyzvednuté zásilky', 'Upozornění: Zásilka připravena k výdeji', 'Poslední den uložení zásilky' => 'pickup_reminder',
			default => null,
		};
		$matches = Strings::matchAll($message->text, '/\bZ\s*\d(?:\s*\d){9}\b(?!\s*\d)/u', patternOrder: true);
		$numbers = array_unique(array_map(static fn(string $n) => str_replace(' ', '', $n), $matches[0]));
		if (!$kind || count($numbers) !== 1) {
			return null;
		}
		$number = $numbers[0];
		$status = $kind === 'shipped' ? ShipmentStatus::Shipped : ShipmentStatus::ReadyForPickup;
		$code = $message->field('/Heslo pro vydání zásilky je ([a-z0-9]+)\b/iu')
			?? $message->field('/nebo kódu: (\d(?:\s*\d){5})\b/u');
		return new ShipmentNotice($this->carrier->code, $number, $status, $kind, $message->utcDate(),
			sender: $message->field('/internetový obchod (.{1,255}?) nám předal/iu')
				?? $message->field('/od odes[ií]latele (.{1,255}?) (?:je pro vás|připraven)/iu')
				?? $message->field('/zásilk[au] od (.{1,255}?) (?:a brzy|právě dorazila|už netrpělivě)/iu'),
			pickupCode: $status === ShipmentStatus::ReadyForPickup && $code !== null ? str_replace(' ', '', $code) : null,
			deliveryAddress: $message->field('/\bpro doručení na vaši adresu:\s*(.{1,255}?)\s+Cestu zásilky můžete sledovat\b/iu'),
			pickupAddress: $message->field('/Adresa: (.{1,255}?) Zobrazit na mapě/iu')
				?? $message->field('/\b(Z-BOX .{1,248}?) Zobrazit na mapě/u'),
			pickupUntil: $this->deadline($message),
			trackingUrl: $this->carrier->trackingUrl(null, $number));
	}

	private function parseRedirection(EmailMessage $message): ?ShipmentNotice
	{
		$number = $message->field('/\bpřesměrování zásilky\s+Z?([0-9]{10})\s+od\b/iu');
		$address = $message->field('/\bNové místo:\s*(.{1,255}?)\s+(?=Prosíme vyčkejte\b|Jakmile bude zásilka\b)/iu');
		if ($number === null || $address === null) {
			return null;
		}

		$number = 'Z' . $number;
		return new ShipmentNotice($this->carrier->code, $number, ShipmentStatus::InTransit, 'delivery_redirected', $message->utcDate(),
			pickupAddress: $address,
			trackingUrl: $this->carrier->trackingUrl(null, $number));
	}

	private function deadline(EmailMessage $message): ?\DateTimeImmutable
	{
		$date = $message->field('/K vyzvednutí do (\d{1,2}\.\d{1,2}\.\d{4} \d{1,2}:\d{2})/iu');
		if (!$date && ($m = Strings::match($message->text, '/nejpozději dne (\d{1,2})\. (\p{L}+)/iu')) !== null) {
			$index = array_search(mb_strtolower($m[2]), self::MONTHS, true);
			if ($index !== false) {
				$date = $m[1] . '.' . ($index + 1) . '.';
			}
		}
		if (!$date && str_contains($message->text, 'zítra je poslední možnost')) {
			$date = $message->sentAt?->setTimezone(new \DateTimeZone('Europe/Prague'))->modify('+1 day')->format('j.n.Y');
		}
		return NoticeDate::local($date, $message->sentAt);
	}
}
