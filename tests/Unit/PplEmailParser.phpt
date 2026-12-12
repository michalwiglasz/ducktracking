<?php
declare(strict_types=1);

use DuckTracking\Model\Shipment\ShipmentStatus;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

function eml(string $subject, string $body, string $from = 'support@ppl.cz', string $type = 'text/plain'): string
{
	return "From: PPL <$from>\r\nDate: Tue, 9 Jun 2026 23:30:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode('PPL – ' . $subject) . "?=\r\n"
		. "MIME-Version: 1.0\r\nContent-Type: $type; charset=utf-8\r\nContent-Transfer-Encoding: base64\r\n\r\n"
		. chunk_split(base64_encode($body));
}

test('PPL předání do přepravy, doručovací okno a výzvy', function (): void {
	$parser = emailParser();

	$fields = 'Odesílatel: Testovací obchod Číslo zásilky: 00001234567 PIN pro změnu dispozic: 999111';
	$shipped = 'Převzali jsme Vaši zásilku';
	$notice = $parser->parse(eml($shipped, $fields));
	Assert::true($notice?->status === ShipmentStatus::Shipped && $notice->pickupCode === null, 'Dispoziční PIN není výdejní kód.');
	Assert::true($notice->trackingNumber === '00001234567' && $notice->sender === 'Testovací obchod', 'Identita zásilky.');
	$fields .= ' PIN pro převzetí zásilky: 001234';
	$window = 'Dnes vám budeme v čase 13:47 - 14:47 doručovat zásilku.';
	$notice = $parser->parse(eml('Vaši zásilku budeme dnes doručovat', "$fields $window"));
	Assert::true($notice?->deliveryWindowStart?->format('Y-m-d H:i T') === '2026-06-10 11:47 UTC'
		&& $notice->deliveryWindowEnd?->format('H:i') === '12:47', 'Den avíza a pásmo doručovacího okna.');
	Assert::same('001234', $notice->pickupCode, 'Úvodní nuly výdejního kódu.');
	foreach ([
		'Vaše zásilka na vás čeká ve výdejním místě' => 'ready_for_pickup',
		'Vaše zásilka na Vás stále čeká ve výdejním místě' => 'pickup_reminder',
		'Úložní doba vaší zásilky zítra skončí' => 'pickup_reminder',
	] as $subject => $kind) {
		$html = "<p>$fields</p><table><tr><th>Název:</th><td>Test box</td><th>Adresa:</th><td>Test 1</td></tr></table>"
			. '<p>Mapa: Otevírací doba: 08:00–20:00. Nejpozději však do 12.06.2026 15:00.</p>';
		$notice = $parser->parse(eml($subject, $html, type: 'text/html'));
		Assert::true($notice?->status === ShipmentStatus::ReadyForPickup && $notice->eventKind === $kind
			&& $notice->pickupName === 'Test box' && $notice->pickupAddress === 'Test 1'
			&& $notice->pickupUntil?->format('Y-m-d H:i') === '2026-06-12 13:00', 'Výzva nebo připomínka.');
	}
	foreach ([eml('Novinky', $fields), eml($shipped, $fields, 'support@ppl.cz.example.org'),
		eml($shipped, 'Bez čísla'), eml($shipped, "$fields Číslo zásilky: 42")] as $unknown) {
		Assert::null($parser->parse($unknown), 'Nerozpoznané nebo nejednoznačné avízo.');
	}
});

test('PPL přeposlané zprávy a neúspěšné doručení', function (): void {
	$parser = emailParser();
	$fields = 'Odesílatel: Testovací obchod Číslo zásilky: 00001234567 PIN pro změnu dispozic: 999111';
	$fields .= ' PIN pro převzetí zásilky: 001234';
	$failed = 'Doručení Vaší zásilky se nezdařilo';
	$original = eml($failed, $fields);
	$forwardedBody = "Poznámka: Číslo zásilky: 999\n–––––––––– Přeposlaná zpráva –––––––––\n"
		. "Od: PPL <support@ppl.cz>\nDatum: st 10. 6. 2026 v 1:30\nPředmět: PPL – $failed\nKomu: Test\n\n$fields";
	$forward = static fn(string $text, string $type = 'text/plain') => "From: user@example.org\r\nSubject: Fwd: PPL\r\n"
		. "Date: Fri, 12 Jun 2026 10:00:00 +0000\r\nContent-Type: $type; charset=utf-8\r\n\r\n$text";
	$expected = $parser->parse($original);
	Assert::true($expected?->status === ShipmentStatus::InTransit && $expected->eventKind === 'delivery_attempt_failed'
		&& $expected->deliveryWindowStart === null, 'Neúspěšný pokus ponechá zásilku v přepravě.');
	Assert::equal($expected, $parser->parse($forward($forwardedBody)), 'Přeposlané avízo použije původní čas, předmět i tělo.');
	$appleHeader = "Začátek přeposílané zprávy:\n\n> Od: Zkušební účet <tester@example.org>\n"
		. "> Předmět: Fwd: PPL\n> Datum: 4. prosince 2026 v 19:35:12 SEČ\n> Komu: Import <import@example.org>\n>\n";
	$nested = $appleHeader . '> ' . str_replace("\n", "\n> ", $forwardedBody);
	Assert::equal($expected, $parser->parse($forward($nested)), 'Dvojité přeposlání z Apple Mailu zachová původní avízo.');
	$single = str_replace(['st 10. 6. 2026 v 1:30', '–––––––––– Přeposlaná zpráva –––––––––'], ['10. června 2026 v 1:30:00 SELČ', 'Začátek přeposílané zprávy:'], $forwardedBody);
	Assert::equal($expected, $parser->parse($forward($single)), 'České slovní datum Apple Mailu v letním čase.');
	$mapTarget = '<https://maps.example.org/search/' . str_repeat('a', 280) . '>';
	$place = " Název: Test & spol. Adresa: Testovací 12/A <#m_-123_>\n{$mapTarget}12345 Město <#m_-123_> Mapa: zde";
	$addressNotice = $parser->parse($forward($forwardedBody . $place));
	Assert::true($addressNotice?->pickupName === 'Test & spol.' && $addressNotice->pickupAddress === 'Testovací 12/A 12345 Město',
		'Dlouhý cíl mapy a interní odkazy Gmailu nesmí přerušit čtení viditelné adresy.');
	Assert::equal($addressNotice, $parser->parse($forward($forwardedBody . str_replace('<#m_-123_>', '<#m_-456_>', $place))),
		'Různé interní odkazy stejného avíza nemění identitu události.');
	Assert::equal($addressNotice, $parser->parse($forward($forwardedBody . str_replace('<#m_-123_>', '<x-msg://9/#m_-123_>', $place))),
		'Interní cíle Apple Mailu v přeposlané adrese.');
	$html = '<div>' . nl2br(htmlspecialchars($forwardedBody), false) . '</div>';
	Assert::equal($expected, $parser->parse($forward($html, 'text/html')), 'Přeposlané HTML avízo.');
	$attached = "From: user@example.org\r\nSubject: Fwd: PPL\r\nContent-Type: multipart/mixed; boundary=testmail\r\n\r\n"
		. "--testmail\r\nContent-Type: text/plain\r\n\r\nPoznámka\r\n"
		. "--testmail\r\nContent-Type: message/rfc822\r\nContent-Disposition: attachment\r\n\r\n$original\r\n--testmail--\r\n";
	Assert::equal($expected, $parser->parse($attached), 'Originál přiložený jako zpráva MIME.');
	Assert::equal($expected, $parser->parse(str_replace($original, $attached, str_replace('testmail', 'outer-boundary', $attached))), 'Dvakrát přiložené avízo MIME.');
	foreach ([str_replace('support@ppl.cz', 'support@ppl.cz.example.org', $forwardedBody),
		str_replace('10. 6. 2026', '31. 2. 2026', $forwardedBody), "$forwardedBody\n$forwardedBody", $fields] as $invalid) {
		Assert::null($parser->parse($forward($invalid)), 'Nejednoznačná nebo neúplná přeposlaná zpráva.');
	}
});
