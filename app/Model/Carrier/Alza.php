<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Alza extends Carrier
{
    public function __construct()
    {
        parent::__construct('alza', 'Alza', ['www.alza.cz']);
    }

    public function trackingUrl(?string $provided, ?string $number, ?string $orderReference = null): ?string
    {
        if ($provided !== null && $provided !== '') {
            return $provided;
        }
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9-]*$/D', $orderReference ?? '')) {
            return null;
        }
        return 'https://www.alza.cz/my-account/order-details-' . rawurlencode($orderReference) . '.htm';
    }

    public function validateReference(string $number, string $order): void
    {
        if ($number === '' && $order === '') {
            throw new \DomainException('Vyplňte číslo zásilky nebo číslo objednávky Alzy.');
        }
    }
}
