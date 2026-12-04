<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Alza extends Carrier
{
    public function __construct()
    {
        parent::__construct('alza', 'Alza', ['www.alza.cz']);
    }

    public function validateReference(string $number, string $order): void
    {
        if ($number === '' && $order === '') {
            throw new \DomainException('Vyplňte číslo zásilky nebo číslo objednávky Alzy.');
        }
    }
}
