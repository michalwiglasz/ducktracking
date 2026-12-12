<?php
declare(strict_types=1);

namespace DuckTracking\Model\Calendar;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

final class CzechWorkingDays
{
	private const FixedHolidays = [
		'01-01', '05-01', '05-08', '07-05', '07-06', '09-28',
		'10-28', '11-17', '12-24', '12-25', '12-26',
	];

	public static function isWorkingDay(DateTimeImmutable $date): bool
	{
		$date = $date->setTimezone(new DateTimeZone('Europe/Prague'));
		if ((int) $date->format('N') >= 6 || in_array($date->format('m-d'), self::FixedHolidays, true)) {
			return false;
		}

		$easter = self::easterSunday($date);
		$day = $date->format('m-d');
		return $day !== $easter->modify('-2 days')->format('m-d')
			&& $day !== $easter->modify('+1 day')->format('m-d');
	}

	public static function addWorkingDays(DateTimeImmutable $date, int $days): DateTimeImmutable
	{
		if ($days < 0) {
			throw new InvalidArgumentException('Počet pracovních dnů musí být nezáporný.');
		}

		$date = $date->setTimezone(new DateTimeZone('Europe/Prague'));
		while ($days > 0) {
			$date = $date->modify('+1 day');
			if (self::isWorkingDay($date)) {
				$days--;
			}
		}

		return $date;
	}

	private static function easterSunday(DateTimeImmutable $date): DateTimeImmutable
	{
		$year = (int) $date->format('Y');
		$daysAfterMarch21 = easter_days($year, CAL_EASTER_ALWAYS_GREGORIAN);

		return $date->setDate($year, 3, 21)->modify("+$daysAfterMarch21 days");
	}
}
