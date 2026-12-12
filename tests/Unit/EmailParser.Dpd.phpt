<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

$dpd = 'noreply@dpd.cz';
$number = '00000000000042';
$box = "Váš balík $number jsme vyzvedli u odesílatele Obchod a vezeme ho do výdejního místa AlzaBox Test Dáme vám vědět.";
$dpdSubject = 'Váš balíček už vezeme do výdejního boxu';

test('Interní odkazy zmizí z textové adresy', function () use ($dpd, $dpdSubject, $box): void {
	$parser = emailParser();
	$annotated = str_replace('AlzaBox Test', 'AlzaBox<x-msg://9/#m_123_> Test<#m_456_>', $box);
	Assert::same('AlzaBox Test', $parser->parse(message($dpd, $dpdSubject, $annotated))?->pickupAddress, 'Interní odkazy v přímé textové zprávě DPD.');
});

test('HTML zachová veřejný odkaz a název výdejny', function () use ($dpd, $dpdSubject, $box): void {
	$parser = emailParser();
	$html = str_replace('AlzaBox Test', '<a href="x-msg://9/#m_123_">AlzaBox</a> Test&lt;x-msg://9/#m_456_&gt;', $box)
		. ' <a href="https://example.org/track">Sledovat</a>';
	$eml = str_replace('text/plain', 'text/html', message($dpd, $dpdSubject, $html));
	$decoded = (new DuckTracking\Model\Email\MimeDecoder)->decode($eml);
	Assert::same(['https://example.org/track' => 'Sledovat'], $decoded?->links);
	Assert::same('AlzaBox Test', $parser->parse($eml)?->pickupAddress);
});

test('Rozvoz do boxu s časovým rozmezím odděleným pomlčkou', function () use ($dpd, $number): void {
	$parser = emailParser();
	$dpdBox = $parser->parse(message($dpd, 'Dnes vám přivezeme balíček do boxu', "Váš balíček č. $number doručíme na adresu Test 1 mezi 13:47–14:47."));
	Assert::same('Test 1', $dpdBox?->deliveryAddress);
	Assert::same('13:47', $dpdBox->deliveryWindowEnd?->format('H:i'));
});
