<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DateTimeImmutable;
use DateTimeZone;
use Nette\Utils\Strings;

final class NoticeDate
{
	private static $months = [
		'ledna' => 1, 'leden' => 1,
		'února' => 2, 'únor' => 2,
		'března' => 3, 'březen' => 3,
		'dubna' => 4, 'duben' => 4,
		'května' => 5, 'květen' => 5,
		'června' => 6, 'červen' => 6,
		'července' => 7, 'červenec' => 7,
		'srpna' => 8, 'srpen' => 8,
		'září' => 9,
		'října' => 10, 'říjen' => 10,
		'listopadu' => 11, 'listopad' => 11,
		'prosince' => 12, 'prosinec' => 12,
	];

	/** An omitted year is resolved from the original message, including the December/January boundary. */
	public static function local(string|DateTimeImmutable|null $date, ?DateTimeImmutable $sentAt, string $time = '23:59:59'): ?DateTimeImmutable
	{
		if ($date === null) {
			return null;
		}

		if (is_string($date)) {
			$date = Strings::replace($date, '/' . self::monthsPattern() . '/i', function ($matches) {
				return self::$months[mb_strtolower($matches[1])] . '.';
			}, utf8: true);
			if (($m = Strings::match($date, '/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})?(?:\s*(\d{1,2}:\d{2}))?$/D')) === null) {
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

		} else {
			$zone = new DateTimeZone('Europe/Prague');
			[$h, $m, $s] = explode(':', $time);
			$date = $date->setTimezone($zone)->setTime((int) $h, (int) $m, (int) $s);
			return $date->setTimezone(new DateTimeZone('UTC'));
		}
	}

	private static function monthsPattern(): string
	{
		return '\b(' . implode('|', array_map('preg_quote', array_keys(self::$months))) . ')\b';
	}
}
