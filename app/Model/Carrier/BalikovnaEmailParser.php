<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class BalikovnaEmailParser implements CarrierEmailParser
{
    public function __construct(private Balikovna $carrier) {}

    public function parse(EmailMessage $message): ?ShipmentNotice
    {
        if ($message->from !== 'balikovna@balikovna.cz') {
            return null;
        }
        $number = $message->field('/Číslo balíku: ([A-Z]{2}\d+[A-Z])\b/u');
        if (!$number) {
            return null;
        }
        $status = match ($message->subject) {
            "Váš balík $number je v našich rukách" => ShipmentStatus::Shipped,
            "Vezeme Vám balík $number" => ShipmentStatus::InTransit,
            "Balík $number už na Vás čeká" => ShipmentStatus::ReadyForPickup,
            "Potvrzení o převzetí balíku $number" => ShipmentStatus::Delivered,
            default => null,
        };
        if (!$status) {
            return null;
        }
        return new ShipmentNotice($this->carrier->code, $number, $status,
            $status === ShipmentStatus::InTransit ? 'out_for_delivery' : $status->value, $message->utcDate(),
            sender: $message->field('/balík od (.{1,255}?) (?:jsme převzali|na adres[eu])/iu') ?? $message->field('/Odesílatel: (.{1,255}?) Datum doručení/iu'),
            pickupCode: $message->field('/Kód pro vyzvednutí: ([a-z0-9]+)\b/iu'),
            deliveryAddress: $message->field('/Adresa doručení: (.{1,255}?) Podívejte/iu') ?? $message->field('/na adresu (.{1,255}?) \./iu'),
            pickupAddress: $message->field('/Adresa pro vyzvednutí: (.{1,255}?) Zjistěte/iu'),
            pickupUntil: NoticeDate::local($message->field('/Balík uložen: do (\d{1,2}\.\s*\d{1,2}\.\s*\d{4})/iu'), $message->sentAt),
            trackingUrl: $this->carrier->trackingUrl(null, $number));
    }
}
