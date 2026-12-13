<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

final class DpdEmailParser extends CarrierEmailParser
{
	public function __construct(Dpd $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['noreply@dpd.cz'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		$kind = match (mb_strtolower($message->subject)) {
			'váš balíček dpd už je na cestě', 'váš balíček už vezeme do výdejního boxu' => 'in_transit',
			'dnes vám doručíme balíček' => 'out_for_delivery',
			'váš balík je připraven ve výdejním boxu' => 'ready_for_pickup',
			'dnes vám přivezeme balíček do boxu' => 'out_for_delivery',
			default => null,
		};
		$number = $message->field('/váš balí(?:ček|k) (?:č\. )?(\d{14})\b/iu');
		if (!$kind || !$number) {
			return null;
		}
		$start = $end = null;
		if ($kind === 'out_for_delivery' && $message->sentAt
			&& ($m = Strings::match($message->text, '/doručíme dnes mezi (\d{1,2}:\d{2})\s*(?:[-–]| a )\s*(\d{1,2}:\d{2})/iu')) !== null) {
			$day = $message->sentAt->setTimezone(new \DateTimeZone('Europe/Prague'))->format('j.n.Y');
			$start = NoticeDate::local("$day $m[1]", $message->sentAt);
			$end = NoticeDate::local("$day $m[2]", $message->sentAt);
			if (!$start || !$end || $end <= $start) {
				$start = $end = null;
			}
		}
		if ($kind === 'out_for_delivery' && $message->sentAt
			&& ($m = Strings::match($message->text, '/doručíme na adresu (.{1,255}?) mezi (\d{1,2}:\d{2})(?:[-–]| a )(\d{1,2}:\d{2})/iu')) !== null) {
			$day = $message->sentAt->setTimezone(new \DateTimeZone('Europe/Prague'))->format('j.n.Y');
			$start = NoticeDate::local("$day $m[2]", $message->sentAt);
			$end = NoticeDate::local("$day $m[3]", $message->sentAt);
			if (!$start || !$end || $end <= $start) {
				$start = $end = null;
			}
		}
		return new ShipmentNotice($this->carrier->code, $number,
			$kind === 'ready_for_pickup' ? ShipmentStatus::ReadyForPickup : ShipmentStatus::InTransit, $kind, $message->utcDate(),
			sender: $message->field('/(?:od odesílatele|u odesílatele|\d{14} od) (.{1,255}?) (?:Vám vezeme|a vezeme|doručíme dnes)/iu'),
			pickupCode: $message->field('/(?:Kód pro otevření schránky|připravit PIN): (\d+)\b/iu'),
			deliveryAddress: $message->field('/(?:vezeme) na adresu \(([^)]{1,255})\)/iu') ?? $message->field('/Doručovací adresa: (.{1,255}?) Pro převzetí/iu') ?? $message->field('/doručíme na adresu (.{1,255}?) mezi/iu'),
			pickupAddress: $message->field('/(?:do výdejního místa |na jiné výdejní místo: )(.{1,255}?) (?:Dáme vám|Kód pro otevření)/iu'),
			pickupUntil: NoticeDate::local($message->field('/zastavte do (\d{1,2}\.\d{1,2}\.\d{4} \d{1,2}:\d{2})/iu'), $message->sentAt),
			deliveryWindowStart: $start, deliveryWindowEnd: $end, trackingUrl: $this->carrier->trackingUrl(null, $number));
	}
}
