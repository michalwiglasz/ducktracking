<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DateTimeZone;

final class InlineForward
{
    /** Extract one forwarded header block and discard the forwarder's own text. */
    public static function decode(string $text): ?EmailMessage
    {
        $parts = preg_split('/^\h*[-–—]{2,}\h*(?:přeposlaná zpráva|forwarded message|original message|původní zpráva)\h*[-–—]{2,}\h*$/imu', $text);
        if (count($parts) !== 2) {
            return null;
        }
        $sections = preg_split('/\n\h*\n/u', ltrim($parts[1]), 2);
        if (count($sections) !== 2) {
            return null;
        }
        $headers = [];
        foreach (explode("\n", $sections[0]) as $line) {
            if (!preg_match('/^(Od|From|Předmět|Subject|Datum|Date|Sent|Odesláno):\h*(.+)$/iu', trim($line), $match)) {
                continue;
            }
            $name = match (mb_strtolower($match[1])) {
                'od', 'from' => 'from',
                'předmět', 'subject' => 'subject',
                default => 'date',
            };
            if (isset($headers[$name])) {
                return null;
            }
            $headers[$name] = trim($match[2]);
        }
        if (!isset($headers['from'], $headers['subject'], $headers['date'])) {
            return null;
        }
        $from = $headers['from'];
        if (preg_match('/^[^<>,;@]*<([^<>]+)>$/uD', $from, $match)) {
            $from = $match[1];
        }
        $date = self::date($headers['date']);
        if (!$date || !filter_var($from, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        // Gmail appends link targets to visible text in the plain-text copy.
        $body = preg_replace('~<(?:https?://|#m_)[^<>\s]*>~iu', ' ', $sections[1]);
        return new EmailMessage(strtolower($from), $headers['subject'], $date, trim(preg_replace('/\s+/u', ' ', $body)));
    }

    private static function date(string $value): ?DateTimeImmutable
    {
        $zone = new DateTimeZone('Europe/Prague');
        $value = preg_replace('/\h+/u', ' ', $value);
        if (preg_match('/^(?:(?:po|út|st|čt|pá|so|ne) )?(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4}) (?:v )?(\d{1,2}:\d{2})$/iuD', $value, $m)) {
            $date = DateTimeImmutable::createFromFormat('!j.n.Y G:i', "$m[1].$m[2].$m[3] $m[4]", $zone);
            return $date && !DateTimeImmutable::getLastErrors() ? $date : null;
        }
        // English mail clients include a calendar date, sometimes with an explicit UTC offset.
        $value = str_replace(' at ', ' ', $value);
        $parts = date_parse($value);
        if (!$parts['year'] || !$parts['month'] || !$parts['day'] || $parts['hour'] === false
            || $parts['warning_count'] || $parts['error_count']) {
            return null;
        }
        return new DateTimeImmutable($value, $zone);
    }
}
