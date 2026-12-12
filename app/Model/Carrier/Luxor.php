<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Luxor extends Carrier
{
	public function __construct()
	{
		parent::__construct('luxor', 'Luxor', ['www.luxor.cz', 'luxor.cz']);
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && $order === '') {
			throw new \DomainException('Vyplňte číslo objednávky Luxoru nebo číslo zásilky.');
		}
	}
}
