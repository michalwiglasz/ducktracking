<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Email\EmailParser;
use DuckTracking\Model\Shipment\ShipmentStatus;

require dirname(__DIR__) . '/vendor/autoload.php';
$parser = Bootstrap::boot()->getByType(EmailParser::class);

function expect(bool $condition, string $reason): void
{
    if (!$condition) {
        throw new RuntimeException($reason);
    }
}

function eml(string $subject, string $body, string $from = 'support@ppl.cz', string $type = 'text/plain'): string
{
    return "From: PPL <$from>\r\nDate: Tue, 9 Jun 2026 23:30:00 +0000\r\n"
        . 'Subject: =?UTF-8?B?' . base64_encode('PPL – ' . $subject) . "?=\r\n"
        . "MIME-Version: 1.0\r\nContent-Type: $type; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
        . chunk_split(base64_encode($body));
}

$fields = 'Odesílatel: Testovací obchod Číslo zásilky: 00001234567 PIN pro změnu dispozic: 999111';
$shipped = 'Převzali jsme Vaši zásilku';
$notice = $parser->parse(eml($shipped, $fields));
expect($notice?->status === ShipmentStatus::Shipped && $notice->pickupCode === null, 'Dispoziční PIN není výdejní kód.');
expect($notice->trackingNumber === '00001234567' && $notice->sender === 'Testovací obchod', 'Identita zásilky.');
$fields .= ' PIN pro převzetí zásilky: 001234';
$window = 'Dnes vám budeme v čase 13:47 - 14:47 doručovat zásilku.';
$notice = $parser->parse(eml('Vaši zásilku budeme dnes doručovat', "$fields $window"));
expect($notice?->deliveryWindowStart?->format('Y-m-d H:i T') === '2026-06-10 11:47 UTC'
    && $notice->deliveryWindowEnd?->format('H:i') === '12:47', 'Den avíza a pásmo doručovacího okna.');
expect($notice->pickupCode === '001234', 'Úvodní nuly výdejního kódu.');
foreach ([
    'Vaše zásilka na vás čeká ve výdejním místě' => 'ready_for_pickup',
    'Vaše zásilka na Vás stále čeká ve výdejním místě' => 'pickup_reminder',
    'Úložní doba vaší zásilky zítra skončí' => 'pickup_reminder',
] as $subject => $kind) {
    $html = "<p>$fields</p><table><tr><th>Název:</th><td>Test box</td><th>Adresa:</th><td>Test 1</td></tr></table>"
        . '<p>Mapa: Otevírací doba: 08:00–20:00. Nejpozději však do 12.06.2026 15:00.</p>';
    $notice = $parser->parse(eml($subject, $html, type: 'text/html'));
    expect($notice?->status === ShipmentStatus::ReadyForPickup && $notice->eventKind === $kind
        && $notice->pickupName === 'Test box' && $notice->pickupAddress === 'Test 1'
        && $notice->pickupUntil?->format('Y-m-d H:i') === '2026-06-12 13:00', 'Výzva nebo připomínka.');
}
foreach ([eml('Novinky', $fields), eml($shipped, $fields, 'support@ppl.cz.example.org'),
    eml($shipped, 'Bez čísla'), eml($shipped, "$fields Číslo zásilky: 42")] as $unknown) {
    expect($parser->parse($unknown) === null, 'Nerozpoznané nebo nejednoznačné avízo.');
}
echo "OK: MIME, pět šablon PPL, PINy, termíny a odmítnutí nejednoznačných zpráv.\n";
