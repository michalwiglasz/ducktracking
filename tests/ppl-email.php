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
$failed = 'Doručení Vaší zásilky se nezdařilo';
$original = eml($failed, $fields);
$forwardedBody = "Poznámka: Číslo zásilky: 999\n–––––––––– Přeposlaná zpráva –––––––––\n"
	. "Od: PPL <support@ppl.cz>\nDatum: st 10. 6. 2026 v 1:30\nPředmět: PPL – $failed\nKomu: Test\n\n$fields";
$forward = static fn(string $text, string $type = 'text/plain') => "From: user@example.org\r\nSubject: Fwd: PPL\r\n"
	. "Date: Fri, 12 Jun 2026 10:00:00 +0000\r\nContent-Type: $type; charset=utf-8\r\n\r\n$text";
$expected = $parser->parse($original);
expect($expected?->status === ShipmentStatus::InTransit && $expected->eventKind === 'delivery_attempt_failed'
	&& $expected->deliveryWindowStart === null, 'Neúspěšný pokus ponechá zásilku v přepravě.');
expect($parser->parse($forward($forwardedBody)) == $expected, 'Přeposlané avízo použije původní čas, předmět i tělo.');
$appleHeader = "Začátek přeposílané zprávy:\n\n> Od: Zkušební účet <tester@example.org>\n"
	. "> Předmět: Fwd: PPL\n> Datum: 4. prosince 2026 v 19:35:12 SEČ\n> Komu: Import <import@example.org>\n>\n";
$nested = $appleHeader . '> ' . str_replace("\n", "\n> ", $forwardedBody);
expect($parser->parse($forward($nested)) == $expected, 'Dvojité přeposlání z Apple Mailu zachová původní avízo.');
$single = str_replace(['st 10. 6. 2026 v 1:30', '–––––––––– Přeposlaná zpráva –––––––––'], ['10. června 2026 v 1:30:00 SELČ', 'Začátek přeposílané zprávy:'], $forwardedBody);
expect($parser->parse($forward($single)) == $expected, 'České slovní datum Apple Mailu v letním čase.');
$mapTarget = '<https://maps.example.org/search/' . str_repeat('a', 280) . '>';
$place = " Název: Test & spol. Adresa: Testovací 12/A <#m_-123_>\n{$mapTarget}12345 Město <#m_-123_> Mapa: zde";
$addressNotice = $parser->parse($forward($forwardedBody . $place));
expect($addressNotice?->pickupName === 'Test & spol.' && $addressNotice->pickupAddress === 'Testovací 12/A 12345 Město',
	'Dlouhý cíl mapy a interní odkazy Gmailu nesmí přerušit čtení viditelné adresy.');
expect($addressNotice == $parser->parse($forward($forwardedBody . str_replace('<#m_-123_>', '<#m_-456_>', $place))),
	'Různé interní odkazy stejného avíza nemění identitu události.');
expect($addressNotice == $parser->parse($forward($forwardedBody . str_replace('<#m_-123_>', '<x-msg://9/#m_-123_>', $place))),
	'Interní cíle Apple Mailu v přeposlané adrese.');
$html = '<div>' . nl2br(htmlspecialchars($forwardedBody), false) . '</div>';
expect($parser->parse($forward($html, 'text/html')) == $expected, 'Přeposlané HTML avízo.');
$attached = "From: user@example.org\r\nSubject: Fwd: PPL\r\nContent-Type: multipart/mixed; boundary=testmail\r\n\r\n"
	. "--testmail\r\nContent-Type: text/plain\r\n\r\nPoznámka\r\n"
	. "--testmail\r\nContent-Type: message/rfc822\r\nContent-Disposition: attachment\r\n\r\n$original\r\n--testmail--\r\n";
expect($parser->parse($attached) == $expected, 'Originál přiložený jako zpráva MIME.');
expect($parser->parse(str_replace($original, $attached, str_replace('testmail', 'outer-boundary', $attached))) == $expected, 'Dvakrát přiložené avízo MIME.');
foreach ([str_replace('support@ppl.cz', 'support@ppl.cz.example.org', $forwardedBody),
	str_replace('10. 6. 2026', '31. 2. 2026', $forwardedBody), "$forwardedBody\n$forwardedBody", $fields] as $invalid) {
	expect($parser->parse($forward($invalid)) === null, 'Nejednoznačná nebo neúplná přeposlaná zpráva.');
}
echo "OK: MIME, přeposlání, šest šablon PPL, PINy, termíny a odmítnutí nejednoznačných zpráv.\n";
