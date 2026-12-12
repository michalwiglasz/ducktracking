<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Penerini extends Carrier
{
	public function __construct()
	{
		parent::__construct('penerini', 'Penerini', ['www.penerini.cz', 'penerini.cz']);
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && $order === '') {
			throw new \DomainException('Vyplňte číslo objednávky Penerini nebo číslo zásilky.');
		}
	}
}
