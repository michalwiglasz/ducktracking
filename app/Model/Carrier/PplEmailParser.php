<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DateTimeImmutable;
use DateTimeZone;
use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class PplEmailParser implements CarrierEmailParser
{
    public function __construct(private Ppl $carrier) {}

    public function parse(EmailMessage $message): ?ShipmentNotice
    {
        if ($message->from !== 'support@ppl.cz') {
            return null;
        }
        $subject = preg_replace('/^ppl\s*[–—-]\s*/u', '', mb_strtolower($message->subject));
        $phase = match ($subject) {
            'převzali jsme vaši zásilku' => [ShipmentStatus::Shipped, 'shipped'],
            'doručení vaší zásilky se nezdařilo' => [ShipmentStatus::InTransit, 'delivery_attempt_failed'],
            'vaši zásilku budeme dnes doručovat' => [ShipmentStatus::InTransit, 'out_for_delivery'],
            'vaše zásilka na vás čeká ve výdejním místě' => [ShipmentStatus::ReadyForPickup, 'ready_for_pickup'],
            'vaše zásilka na vás stále čeká ve výdejním místě',
            'úložní doba vaší zásilky zítra skončí' => [ShipmentStatus::ReadyForPickup, 'pickup_reminder'],
            default => null,
        };
        $text = $message->text;
        preg_match_all('/Číslo zásilky:\s*(\d+)\b/iu', $text, $matches);
        $numbers = array_values(array_unique($matches[1]));
        if ($phase === null || count($numbers) !== 1) {
            return null;
        }
        [$status, $kind] = $phase;
        $zone = new DateTimeZone('Europe/Prague');
        $start = $end = null;
        if ($kind === 'out_for_delivery' && $message->sentAt
            && preg_match('/dnes vám budeme v čase (\d{1,2}:\d{2})\s*[-–—]\s*(\d{1,2}:\d{2}) doručovat/iu', $text, $window)) {
            $day = $message->sentAt->setTimezone($zone)->format('d.m.Y');
            $start = $this->date("$day $window[1]", $zone);
            $end = $this->date("$day $window[2]", $zone);
            if (!$start || !$end || $end <= $start) {
                $start = $end = null;
            }
        }
        $until = $this->field('/nejpozději (?:však do )?(\d{1,2}\.\d{1,2}\.\d{4} \d{1,2}:\d{2})/iu', $text);
        return new ShipmentNotice(
            carrier: $this->carrier->code,
            trackingNumber: $numbers[0],
            status: $status,
            eventKind: $kind,
            sentAt: $message->sentAt?->setTimezone(new DateTimeZone('UTC')),
            sender: $this->field('/Odesílatel:\s*(.{1,255}?) Číslo zásilky:/iu', $text),
            pickupCode: $this->field('/PIN pro převzetí zásilky:\s*(\d+)\b/iu', $text),
            deliveryAddress: $this->field('/Místo doručení:\s*(.{1,255}?) Váha zásilky:/iu', $text),
            pickupName: $this->field('/Název:\s*(.{1,255}?) Adresa:/iu', $text),
            pickupAddress: $this->field('/Adresa:\s*(.{1,255}?) Mapa:/iu', $text),
            pickupUntil: $until === null ? null : $this->date($until, $zone),
            deliveryWindowStart: $start,
            deliveryWindowEnd: $end,
            trackingUrl: $this->carrier->trackingUrl(null, $numbers[0]),
        );
    }

    private function field(string $pattern, string $text): ?string
    {
        return preg_match($pattern, $text, $match) ? trim($match[1]) : null;
    }

    private function date(string $value, DateTimeZone $zone): ?DateTimeImmutable
    {
        $date = DateTimeImmutable::createFromFormat('!d.m.Y H:i', $value, $zone);
        return $date && !DateTimeImmutable::getLastErrors() ? $date->setTimezone(new DateTimeZone('UTC')) : null;
    }
}
