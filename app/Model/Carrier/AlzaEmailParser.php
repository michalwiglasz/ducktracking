<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Model\Email\{CarrierEmailParser, EmailMessage, NoticeDate, ShipmentNotice};
use DuckTracking\Model\Shipment\ShipmentStatus;

final class AlzaEmailParser implements CarrierEmailParser
{
    public function parse(EmailMessage $message): ?ShipmentNotice
    {
        if ($message->from !== 'sluzebnicek@alza.cz'
            || !preg_match('/^(Už to chystáme\. \/ Obj\. č\.|Informace o zpoždění objednávky č\.|Připraveno v AlzaBoxu \/ Obj\. č\.) (\d+)$/uD', $message->subject, $subject)) {
            return null;
        }
        $order = $message->field('/\bobjednávk[au] (\d+)\b/iu');
        if ($order !== $subject[2] || !preg_match('/(?:Doprava\s*[-–]\s*AlzaBox|právě dorazila do AlzaBoxu)/iu', $message->text)) {
            return null;
        }
        $status = match ($subject[1]) {
            'Už to chystáme. / Obj. č.' => ShipmentStatus::Preparing,
            'Připraveno v AlzaBoxu / Obj. č.' => ShipmentStatus::ReadyForPickup,
            default => null,
        };
        $eta = null;
        if (preg_match('/Předpokládaný termín doručení (?:je nejpozději |\p{L}+ )(\d{1,2}\.\s*\d{1,2}\.) (?:do )?(\d{1,2}:\d{2})/iu', $message->text, $m)) {
            $eta = NoticeDate::local("$m[1] $m[2]", $message->sentAt);
        }
        $code = $status === ShipmentStatus::ReadyForPickup ? $this->pickupCode($message) : null;
        $until = $message->field('/K vyzvednutí do\s*:?\s*(?:\d{3} ?\d{3} (?:[\d ,.]+ Kč )?)?(?:\p{L}+ )?(\d{1,2}\.\s*\d{1,2}\.\s*(?:\d{4}\s+)?\d{1,2}:\d{2})/iu');
        return new ShipmentNotice('alza', null, $status, $status?->value ?? 'delay_notice', $message->utcDate(),
            pickupCode: $code,
            pickupName: $message->field('/dorazila do AlzaBoxu - (.{1,245}?) na adrese/iu'),
            pickupAddress: $message->field('/dorazila do AlzaBoxu .{1,255}? na adrese (.{1,255}?)\s*\. \( mapa/iu'),
            pickupUntil: NoticeDate::local($until, $message->sentAt), trackingUrl: $this->orderUrl($message),
            orderReference: $order, estimatedDeliveryAt: $eta, label: $this->firstProduct($message));
    }

    private function pickupCode(EmailMessage $message): ?string
    {
        preg_match_all('/\bKód pro vyzvednutí\s*:?\s*(?:(?:Částka k úhradě )?K vyzvednutí do )?(\d{3} ?\d{3})\b(?!\s*Kč)/iu', $message->text, $matches);
        $codes = array_unique(str_replace(' ', '', $matches[1]));
        return count($codes) === 1 ? reset($codes) : null;
    }

    private function firstProduct(EmailMessage $message): ?string
    {
        foreach ($message->links as $url => $caption) {
            if (preg_match('~^https://www\.alza\.cz/kod/[a-z0-9_-]+(?:\?|$)~i', $url)) {
                return mb_substr($caption, 0, 255);
            }
        }
        // Plain-text exports use quantity, product name and price in that order.
        if (preg_match('/\b\d+\s*[x×] (?!Doprava\b|Sleva\b)(.{1,255}?) [\d ]+(?:,\d{2})? Kč/u', $message->text, $match)) {
            return mb_substr(trim($match[1]), 0, 255);
        }
        return null;
    }

    private function orderUrl(EmailMessage $message): ?string
    {
        foreach (array_keys($message->links) as $url) {
            if (preg_match('~^https://www\.alza\.cz/((?:my-account|muj-ucet)/(?:order-details|objednavka)-\d+\.htm)\?([^#]+)$~D', $url, $parts)) {
                parse_str($parts[2], $query);
                if (is_string($query['x'] ?? null) && $query['x'] !== '' && !isset($query['aopid'])) {
                    return 'https://www.alza.cz/' . $parts[1] . '?x=' . rawurlencode($query['x']);
                }
            }
        }
        return null;
    }
}
