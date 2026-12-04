<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class CarrierRegistry
{
    /** @var array<string, Carrier> */
    private array $byCode = [];

    /** @param list<Carrier> $carriers */
    public function __construct(array $carriers)
    {
        foreach ($carriers as $carrier) {
            if (isset($this->byCode[$carrier->code])) {
                throw new \LogicException("Duplicitní služba dopravce $carrier->code.");
            }
            $this->byCode[$carrier->code] = $carrier;
        }
    }

    public function get(string $code): Carrier
    {
        return $this->byCode[$code] ?? throw new \DomainException('Neznámý dopravce.');
    }

    public function labels(): array
    {
        return array_map(static fn(Carrier $carrier) => $carrier->label, $this->byCode);
    }
}
