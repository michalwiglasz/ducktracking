<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;
use Nette\Utils\Strings;

final class GlsEmailParser extends CarrierEmailParser
{
	public function __construct(Gls $carrier)
	{
		parent::__construct($carrier);
	}

	public function supportedSenders(): array
	{
		return ['noreply@gls-czech.com'];
	}

	protected function parseNotice(EmailMessage $message): ?ShipmentNotice
	{
		$status = match (true) {
			($shop = Strings::match($message->subject, '/^GLS - Převzali jsme váš balík od (.+)$/iuD')) !== null => ShipmentStatus::Shipped,
			($shop = Strings::match($message->subject, '/^GLS - Váš balík od (.+) je připraven k vyzvednutí$/iuD')) !== null => ShipmentStatus::ReadyForPickup,
			($shop = Strings::match($message->subject, '/^GLS - Doručili jsme váš balík od (.+)$/iuD')) !== null => ShipmentStatus::Delivered,
			default => null,
		};
		$number = $message->field('/(?:Číslo balíku:|Potvrzujeme doručení balíku|jsme doručili balík) (\d+)\b/iu');
		if (!$number || !$status) {
			return null;
		}
		return new ShipmentNotice($this->carrier->code, $number, $status, $status->value, $message->utcDate(),
			sender: trim($shop[1]),
			pickupCode: $status === ShipmentStatus::ReadyForPickup ? $message->field('/PIN kód:? (\d+)\b/iu') : null,
			pickupAddress: $message->field('/(?:Výdejní místo|Adresa): (.{1,255}?) (?:Bližší informace|Sledovat balík|Odesílatel:)/iu'),
			pickupUntil: NoticeDate::local($message->field('/nejpozději dne (\d{1,2}\.\s*\d{1,2}\.\s*\d{4})/iu'), $message->sentAt),
			trackingUrl: $this->carrier->trackingUrl(null, $number));
	}
}
