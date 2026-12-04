<?php
declare(strict_types=1);

namespace DuckTracking\Model\Shipment;

use DomainException;
use Nette\Database\Connection;
use Nette\Database\UniqueConstraintViolationException;

final class ShipmentService
{
    public const CARRIERS = ['alza'=>'Alza', 'balikovna'=>'Balíkovna', 'dpd'=>'DPD', 'gls'=>'GLS', 'ppl'=>'PPL', 'zasilkovna'=>'Zásilkovna'];
    public const STATES = ['registered'=>'Evidováno','preparing'=>'Připravuje se','shipped'=>'Odesláno','in_transit'=>'Na cestě','ready_for_pickup'=>'K vyzvednutí','delivered'=>'Doručeno / vyzvednuto'];
    private const HOSTS = [
        'alza'=>['www.alza.cz'], 'balikovna'=>['www.balikovna.cz'], 'dpd'=>['www.dpd.com','tracking.dpd.de','my.dpd.cz'],
        'gls'=>['gls-group.eu','gls-group.com'], 'ppl'=>['www.ppl.cz'], 'zasilkovna'=>['tracking.packeta.com','tracking.zasilkovna.cz'],
    ];

    public function __construct(
        private Connection $db,
        private ShipmentRepository $shipments,
        private PickupCodes $codes,
    ) {}

    public function save(int $owner, ?int $id, array $fields): int
    {
        $carrier = $fields['carrier'];
        $number = trim($fields['tracking_number']);
        $order = trim($fields['order_reference']);
        $url = trim($fields['tracking_url']);
        if (!isset(self::CARRIERS[$carrier]) || ($number === '' && ($carrier !== 'alza' || $order === ''))) {
            throw new DomainException('Vyplňte číslo zásilky nebo číslo objednávky Alzy.');
        }
        if ($url !== '') {
            $parts = parse_url($url);
            if (!filter_var($url,FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https'
                || !in_array(strtolower($parts['host'] ?? ''),self::HOSTS[$carrier],true)
                || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || str_contains($url,'\\')) {
                throw new DomainException('Zadejte HTTPS odkaz na podporovanou doménu dopravce.');
            }
        }
        $trackingKey = $carrier === 'zasilkovna' ? preg_replace('/\s+/u','',$number) : $number;
        $values = [
            'carrier' => $carrier,
            'tracking_number' => $number === '' ? null : $number,
            'tracking_key' => $number === '' ? null : $trackingKey,
            'order_reference' => $order === '' ? null : $order,
            'label' => trim($fields['label']),
            'sender' => trim($fields['sender']),
            'tracking_url' => $url ?: null,
        ];
        try {
            return $this->db->transaction(function () use ($owner, $id, $values, $fields) {
                $saved = $this->shipments->save($owner, $id, $values);
                if ($id === null) {
                    $this->shipments->recordManualEvent($saved, 'registered');
                }
                if ($fields['pin'] !== '') {
                    $this->codes->save($owner, $saved, $fields['pin']);
                }
                return $saved;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw new DomainException('Tuto zásilku již evidujete.', previous: $e);
        }
    }

    public function receive(int $owner, int $id): void
    {
        $this->db->transaction(function () use ($owner, $id) {
            if ($this->shipments->markReceived($owner, $id)) {
                $this->codes->remove($owner, $id);
                $this->shipments->recordManualEvent($id, 'delivered');
            }
        });
    }
}
