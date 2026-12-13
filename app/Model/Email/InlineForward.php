<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DateTimeZone;
use Nette\Utils\Strings;

final class InlineForward
{
	public static function decode(string $text, string $subject, array $links): ?EmailMessage
	{
		$parser = new Forward\EmailForwardParser;
		for ($depth = 0; $depth < 8; $depth++) {
			$email = $parser->read($text, $subject, preferEmbeddedSubject: true)['email'] ?? null;
			if (empty($email['body']) || empty($email['subject']) || $email['body'] === $text) {
				return null;
			}
			$text = $email['body'];
			$subject = $email['subject'];
			if ($parser->parseSubject($subject) !== null) {
				continue;
			}
			// A second independent forward in the body cannot identify a single shipment.
			if (!empty($parser->read($text, preferEmbeddedSubject: true)['email']['from']['address'])) {
				return null;
			}
			$from = $email['from']['address'] ?? null;
			$date = self::date($email['date'] ?? '');
			if (!$from || !$date) {
				return null;
			}
			$text = Strings::replace($text, '~<https?://[^<>\s]*>~', ' ', utf8: true);
			return new EmailMessage(strtolower($from), $subject, $date, trim(Strings::replace($text, '/\s+/', ' ', utf8: true)), $links);
		}
		return null;
	}


	private static function date(string $value): ?DateTimeImmutable
	{
		$zone = new DateTimeZone('Europe/Prague');
		$value = Strings::replace($value, '/\h+/', ' ', utf8: true);
		if (($m = Strings::match($value, '/^(\d{1,2})\. (\p{L}+) (\d{4}) v (\d{1,2}:\d{2}:\d{2}) (SEČ|SELČ)$/D', utf8: true)) !== null) {
			$months = ['ledna', 'února', 'března', 'dubna', 'května', 'června', 'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];
			$month = array_search($m[2], $months, true);
			if ($month === false || !checkdate($month + 1, (int) $m[1], (int) $m[3])) {
				return null;
			}
			$date = DateTimeImmutable::createFromFormat('!j.n.Y G:i:s', $m[1] . '.' . ($month + 1) . ".$m[3] $m[4]", new DateTimeZone($m[5] === 'SEČ' ? '+01:00' : '+02:00'));
			return $date && !DateTimeImmutable::getLastErrors() ? $date : null;
		}
		if (($m = Strings::match($value, '/^(?:(?:po|út|st|čt|pá|so|ne) )?(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4}) (?:v )?(\d{1,2}:\d{2})$/iD', utf8: true)) !== null) {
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
