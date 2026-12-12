<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Ikea extends Carrier
{
	public const UsesPickupWindow = true;

	public function __construct()
	{
		parent::__construct('ikea', 'IKEA', ['order.ikea.com', 'www.ikea.com']);
	}

	public function validateReference(string $number, string $order): void
	{
		if ($number === '' && $order === '') {
			throw new \DomainException('Vyplňte číslo objednávky IKEA nebo číslo zásilky.');
		}
	}

	public function trackingUrl(?string $provided, ?string $number, ?string $orderReference = null): ?string
	{
		if ($provided !== null && $provided !== '') {
			return $provided;
		}
		return preg_match('/^\d{10}$/D', $orderReference ?? '')
			? 'https://order.ikea.com/cz/history/#/lookup?orderId=' . $orderReference
			: null;
	}
}
