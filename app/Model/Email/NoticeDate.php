<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DateTimeZone;

final class NoticeDate
{
    /** An omitted year is resolved from the original message, including the December/January boundary. */
    public static function local(?string $date, ?DateTimeImmutable $sentAt, string $time = '23:59:59'): ?DateTimeImmutable
    {
        if ($date === null || !preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})?(?:\s*(\d{1,2}:\d{2}))?$/D', $date, $m)) {
            return null;
        }
        $zone = new DateTimeZone('Europe/Prague');
        $sent = $sentAt?->setTimezone($zone);
        $year = ($m[3] ?? '') !== '' ? (int) $m[3] : (int) $sent?->format('Y');
        if (!$year) {
            return null;
        }
        if (empty($m[3]) && (int) $sent->format('n') === 12 && (int) $m[2] === 1) {
            $year++;
        }
        $time = isset($m[4]) ? $m[4] . ':00' : $time;
        $date = DateTimeImmutable::createFromFormat('!j.n.Y G:i:s', "$m[1].$m[2].$year $time", $zone);
        return $date && !DateTimeImmutable::getLastErrors() ? $date->setTimezone(new DateTimeZone('UTC')) : null;
    }
}
