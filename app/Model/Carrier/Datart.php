<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Datart extends Carrier
{
	public function __construct()
	{
		parent::__construct('datart', 'DATART', ['www.datart.cz', 'datart.cz']);
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && $order === '') {
			throw new \DomainException('Vyplňte číslo objednávky DATARTu nebo číslo zásilky.');
		}
	}
}
