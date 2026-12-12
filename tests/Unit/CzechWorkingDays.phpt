<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Calendar\CzechWorkingDays;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class CzechWorkingDaysTest extends Tester\TestCase
{
	/** @dataProvider calendarDays */
	public function testWorkingDay(string $date, bool $working): void
	{
		Assert::same($working, CzechWorkingDays::isWorkingDay(new DateTimeImmutable($date . ' 12:00 Europe/Prague')));
	}

	/** @dataProvider intervals */
	public function testAddWorkingDays(string $start, int $days, string $expected): void
	{
		$end = CzechWorkingDays::addWorkingDays(new DateTimeImmutable($start), $days);
		Assert::same($expected, $end->format('Y-m-d'));
	}

	protected function calendarDays(): array
	{
		return [
			'new-year' => ['2026-01-01', false],
			'good-friday' => ['2026-04-03', false],
			'easter-monday' => ['2026-04-06', false],
			'labour-day' => ['2026-05-01', false],
			'victory-day' => ['2026-05-08', false],
			'cyril-and-methodius' => ['2027-07-05', false],
			'jan-hus' => ['2027-07-06', false],
			'statehood' => ['2026-09-28', false],
			'independence' => ['2026-10-28', false],
			'november-17' => ['2026-11-17', false],
			'christmas-eve' => ['2026-12-24', false],
			'christmas-day' => ['2026-12-25', false],
			'boxing-day' => ['2025-12-26', false],
			'saturday' => ['2026-12-12', false],
			'sunday' => ['2026-12-13', false],
			'monday' => ['2026-12-14', true],
			'next-good-friday' => ['2027-03-26', false],
			'next-easter-monday' => ['2027-03-29', false],
		];
	}

	protected function intervals(): array
	{
		return [
			'weekend' => ['2026-12-11 12:00 Europe/Prague', 1, '2026-12-14'],
			'christmas' => ['2026-12-23 12:00 Europe/Prague', 2, '2026-12-29'],
			'new-year' => ['2026-12-31 12:00 Europe/Prague', 1, '2027-01-04'],
			'easter' => ['2027-03-25 12:00 Europe/Prague', 5, '2027-04-05'],
			'prague-date' => ['2027-03-24 23:30 UTC', 1, '2027-03-30'],
			'skip-start-date' => ['2026-12-12 12:00 Europe/Prague', 1, '2026-12-14'],
		];
	}
}

(new CzechWorkingDaysTest)->run();
