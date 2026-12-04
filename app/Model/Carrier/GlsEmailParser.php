<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class GlsEmailParser implements CarrierEmailParser
{
    public function __construct(private Gls $carrier) {}

    public function parse(EmailMessage $message): ?ShipmentNotice
    {
        if ($message->from !== 'noreply@gls-czech.com') {
            return null;
        }
        $subject = mb_strtolower($message->subject);
        $status = match (true) {
            str_starts_with($subject, 'gls - převzali jsme váš balík od ') => ShipmentStatus::Shipped,
            preg_match('/^gls - váš balík od .+ je připraven k vyzvednutí$/u', $subject) === 1 => ShipmentStatus::ReadyForPickup,
            str_starts_with($subject, 'gls - doručili jsme váš balík od ') => ShipmentStatus::Delivered,
            default => null,
        };
        $number = $message->field('/(?:Číslo balíku:|Potvrzujeme doručení balíku|jsme doručili balík) (\d+)\b/iu');
        if (!$number || !$status) {
            return null;
        }
        return new ShipmentNotice($this->carrier->code, $number, $status, $status->value, $message->utcDate(),
            sender: $message->field('/Odesílatel: (.{1,255}?) (?:Dobírka:|Výdejní místo:|Správa balíků)/iu'),
            pickupCode: $status === ShipmentStatus::ReadyForPickup ? $message->field('/PIN kód:? (\d+)\b/iu') : null,
            pickupAddress: $message->field('/(?:Výdejní místo|Adresa): (.{1,255}?) (?:Bližší informace|Sledovat balík|Odesílatel:)/iu'),
            pickupUntil: NoticeDate::local($message->field('/nejpozději dne (\d{1,2}\.\s*\d{1,2}\.\s*\d{4})/iu'), $message->sentAt),
            trackingUrl: $this->carrier->trackingUrl(null, $number));
    }
}
