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

$shipment = 'Odesílatel: Testovací obchod Číslo zásilky: 00001234567 PIN pro změnu dispozic: 999111';
$shipped = 'Převzali jsme Vaši zásilku';
$fields = $shipment . ' PIN pro převzetí zásilky: 001234';
$failed = 'Doručení Vaší zásilky se nezdařilo';
$original = eml($failed, $fields);
$forwardedBody = "Poznámka: Číslo zásilky: 999\n–––––––––– Přeposlaná zpráva –––––––––\n"
	. "Od: PPL <support@ppl.cz>\nDatum: st 10. 6. 2026 v 1:30\nPředmět: PPL – $failed\nKomu: Test\n\n$fields";
$forward = static fn(string $text, string $type = 'text/plain') => "From: user@example.org\r\nSubject: Fwd: PPL\r\n"
	. "Date: Fri, 12 Jun 2026 10:00:00 +0000\r\nContent-Type: $type; charset=utf-8\r\n\r\n$text";

test('Dispoziční PIN není výdejní kód', function () use ($shipped, $shipment): void {
	$parser = emailParser();
	$notice = $parser->parse(eml($shipped, $shipment));
	Assert::same(ShipmentStatus::Shipped, $notice?->status);
	Assert::null($notice->pickupCode);
	Assert::same('00001234567', $notice->trackingNumber);
	Assert::same('Testovací obchod', $notice->sender);
});

test('Doručovací okno a úvodní nuly PINu', function () use ($fields): void {
	$parser = emailParser();
	$window = 'Dnes vám budeme v čase 13:47 - 14:47 doručovat zásilku.';
	$notice = $parser->parse(eml('Vaši zásilku budeme dnes doručovat', "$fields $window"));
	Assert::same('2026-06-10 11:47 UTC', $notice?->deliveryWindowStart?->format('Y-m-d H:i T'));
	Assert::same('12:47', $notice->deliveryWindowEnd?->format('H:i'));
	Assert::same('001234', $notice->pickupCode, 'Úvodní nuly výdejního kódu.');
});

test('Výzvy a připomínky v HTML', function () use ($fields): void {
	$parser = emailParser();
	foreach ([
		'Vaše zásilka na vás čeká ve výdejním místě' => 'ready_for_pickup',
		'Vaše zásilka na Vás stále čeká ve výdejním místě' => 'pickup_reminder',
		'Úložní doba vaší zásilky zítra skončí' => 'pickup_reminder',
	] as $subject => $kind) {
		$html = "<p>$fields</p><table><tr><th>Název:</th><td>Test box</td><th>Adresa:</th><td>Test 1</td></tr></table>"
			. '<p>Mapa: Otevírací doba: 08:00–20:00. Nejpozději však do 12.06.2026 15:00.</p>';
		$notice = $parser->parse(eml($subject, $html, type: 'text/html'));
		Assert::same(ShipmentStatus::ReadyForPickup, $notice?->status);
		Assert::same($kind, $notice->eventKind);
		Assert::same('Test box', $notice->pickupName);
		Assert::same('Test 1', $notice->pickupAddress);
		Assert::same('2026-06-12 13:00', $notice->pickupUntil?->format('Y-m-d H:i'));
	}
});

test('Neplatná nebo nejednoznačná zpráva', function () use ($fields, $shipped): void {
	$parser = emailParser();
	foreach ([eml('Novinky', $fields), eml($shipped, $fields, 'support@ppl.cz.example.org'),
		eml($shipped, 'Bez čísla'), eml($shipped, "$fields Číslo zásilky: 42")] as $unknown) {
		Assert::null($parser->parse($unknown), 'Nerozpoznané nebo nejednoznačné avízo.');
	}
});

test('Neúspěšný pokus ukončí okno', function () use ($original): void {
	$parser = emailParser();
	$expected = $parser->parse($original);
	Assert::same(ShipmentStatus::InTransit, $expected?->status);
	Assert::same('delivery_attempt_failed', $expected->eventKind);
	Assert::null($expected->deliveryWindowStart);
});

test('Neúspěšné doručení na výdejní místo načte náhradní místo', function () use ($fields): void {
	$html = '<p>Zásilku doručíme na jiné výdejní místo.</p>' . "<p>$fields Váha zásilky: 1 kg</p>"
		. '<h2>Na jaké výdejní místo bude zásilka doručena?</h2>'
		. '<dl><dt>Název:</dt><dd>Testovací Parcelshop</dd><dt>Adresa:</dt><dd>Ukázková 1, 100 00 Praha</dd>'
		. '<dt>Mapa:</dt><dd><a href="https://example.org/map">Zobrazit</a></dd></dl>';
	$notice = emailParser()->parse(eml('Zásilku se nepodařilo doručit na výdejní místo', $html, type: 'text/html'));
	Assert::same(ShipmentStatus::InTransit, $notice?->status);
	Assert::same('delivery_attempt_failed', $notice->eventKind);
	Assert::same('00001234567', $notice->trackingNumber);
	Assert::same('001234', $notice->pickupCode);
	Assert::same('Testovací Parcelshop', $notice->pickupName);
	Assert::same('Ukázková 1, 100 00 Praha', $notice->pickupAddress);
	Assert::null($notice->pickupUntil);
});

test('Původní čas a obsah v textu a HTML', function () use ($forwardedBody, $forward, $original): void {
	$parser = emailParser();
	$expected = $parser->parse($original);
	Assert::equal($expected, $parser->parse($forward($forwardedBody)), 'Přeposlané avízo použije původní čas, předmět i tělo.');
	$html = '<div>' . nl2br(htmlspecialchars($forwardedBody), false) . '</div>';
	Assert::equal($expected, $parser->parse($forward($html, 'text/html')), 'Přeposlané HTML avízo.');
});

test('Vnořené přeposlání a české datum v Apple Mailu', function () use ($forwardedBody, $forward, $original): void {
	$parser = emailParser();
	$expected = $parser->parse($original);
	$appleHeader = "Začátek přeposílané zprávy:\n\n> Od: Zkušební účet <tester@example.org>\n"
		. "> Předmět: Fwd: PPL\n> Datum: 4. prosince 2026 v 19:35:12 SEČ\n> Komu: Import <import@example.org>\n>\n";
	$nested = $appleHeader . '> ' . str_replace("\n", "\n> ", $forwardedBody);
	Assert::equal($expected, $parser->parse($forward($nested)), 'Dvojité přeposlání z Apple Mailu zachová původní avízo.');
	$single = str_replace(['st 10. 6. 2026 v 1:30', '–––––––––– Přeposlaná zpráva –––––––––'], ['10. června 2026 v 1:30:00 SELČ', 'Začátek přeposílané zprávy:'], $forwardedBody);
	Assert::equal($expected, $parser->parse($forward($single)), 'České slovní datum Apple Mailu v letním čase.');
});

test('Čištění adresy a stabilní identita avíza', function () use ($forwardedBody, $forward): void {
	$parser = emailParser();
	$mapTarget = '<https://maps.example.org/search/' . str_repeat('a', 280) . '>';
	$place = " Název: Test & spol. Adresa: Testovací 12/A <#m_-123_>\n{$mapTarget}12345 Město <#m_-123_> Mapa: zde";
	$addressNotice = $parser->parse($forward($forwardedBody . $place));
	Assert::same('Test & spol.', $addressNotice?->pickupName);
	Assert::same('Testovací 12/A 12345 Město', $addressNotice->pickupAddress);
	Assert::equal($addressNotice, $parser->parse($forward($forwardedBody . str_replace('<#m_-123_>', '<#m_-456_>', $place))),
		'Různé interní odkazy stejného avíza nemění identitu události.');
	Assert::equal($addressNotice, $parser->parse($forward($forwardedBody . str_replace('<#m_-123_>', '<x-msg://9/#m_-123_>', $place))),
		'Interní cíle Apple Mailu v přeposlané adrese.');
});

test('Jedna a dvě úrovně MIME příloh', function () use ($original): void {
	$parser = emailParser();
	$expected = $parser->parse($original);
	$attached = "From: user@example.org\r\nSubject: Fwd: PPL\r\nContent-Type: multipart/mixed; boundary=testmail\r\n\r\n"
		. "--testmail\r\nContent-Type: text/plain\r\n\r\nPoznámka\r\n"
		. "--testmail\r\nContent-Type: message/rfc822\r\nContent-Disposition: attachment\r\n\r\n$original\r\n--testmail--\r\n";
	Assert::equal($expected, $parser->parse($attached), 'Originál přiložený jako zpráva MIME.');
	Assert::equal($expected, $parser->parse(str_replace($original, $attached, str_replace('testmail', 'outer-boundary', $attached))), 'Dvakrát přiložené avízo MIME.');
});

test('Neplatné přeposlání', function () use ($fields, $forwardedBody, $forward): void {
	$parser = emailParser();
	foreach ([str_replace('support@ppl.cz', 'support@ppl.cz.example.org', $forwardedBody),
		str_replace('10. 6. 2026', '31. 2. 2026', $forwardedBody), "$forwardedBody\n$forwardedBody", $fields] as $invalid) {
		Assert::null($parser->parse($forward($invalid)), 'Nejednoznačná nebo neúplná přeposlaná zpráva.');
	}
});
