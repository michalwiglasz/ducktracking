<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Martinus extends Carrier
{
	public function __construct()
	{
		parent::__construct('martinus', 'Martinus', ['www.martinus.cz'],
			'https://www.martinus.cz/my/orders/');
	}

	public function trackingUrl(?string $provided, ?string $number, ?string $orderReference = null): ?string
	{
		return parent::trackingUrl($provided, $orderReference ?: $number);
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && $order === '') {
			throw new \DomainException('Vyplňte číslo objednávky Martinusu nebo číslo zásilky.');
		}
	}
}
