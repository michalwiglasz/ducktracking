<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class VaseKrmivo extends Carrier
{
	public function __construct()
	{
		parent::__construct('vase-krmivo', 'Vaše-krmivo.cz', ['www.vase-krmivo.cz', 'vase-krmivo.cz']);
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && $order === '') {
			throw new \DomainException('Vyplňte číslo objednávky Vaše-krmivo.cz nebo číslo zásilky.');
		}
	}
}
