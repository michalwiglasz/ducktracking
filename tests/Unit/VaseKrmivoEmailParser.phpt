<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

$shop = 'info@vase-krmivo.cz';
$confirm = 'Potvrzení Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042';
$update = 'Stav Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042';
$body = 'Číslo Vaší objednávky je 000000042 . Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou. '
	. 'Název Množství m/ks Cena bez DPH Cena s DPH Testovací krmivo (skladem) 1 50 Kč';

test('Potvrzení odběru na prodejně', function () use ($shop, $confirm, $body): void {
	$parser = emailParser();
	$notice = $parser->parse(message($shop, $confirm, $body));
	Assert::same('registered', $notice?->status->value);
	Assert::same('Vaše-krmivo.cz', $notice->sender);
	Assert::same('Prodejna Test', $notice->pickupName);
	Assert::same('000000042', $notice->orderReference);
	Assert::same('Testovací krmivo', $notice->label);
});

test('Neplatné potvrzení', function () use ($shop, $confirm, $body): void {
	$parser = emailParser();
	Assert::null($parser->parse(message($shop, $confirm, str_replace('Prodejna Test', 'PPL', $body))), 'Vaše-krmivo externí doprava');
	Assert::null($parser->parse(message($shop, $confirm, $body . ' Číslo Vaší objednávky je 000000043')), 'Vaše-krmivo nejednoznačné číslo');
	Assert::null($parser->parse(message('info@example.org', $confirm, $body)), 'Vaše-krmivo nesprávný odesílatel');
});

test('Sedmidenní lhůta od místního data', function () use ($shop, $update): void {
	$parser = emailParser();
	$body = 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.';
	$notice = $parser->parse(message($shop, $update, $body));
	Assert::same('ready_for_pickup', $notice?->status->value);
	Assert::same('Testovací 1, Test', $notice->pickupAddress);
	Assert::same('2027-01-08 22:59:59', $notice->pickupUntil?->format('Y-m-d H:i:s'));
});

test('Výzva k jiné objednávce nebo dopravě', function () use ($shop, $update): void {
	$parser = emailParser();
	$body = 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.';
	Assert::null($parser->parse(message($shop, $update, str_replace('000000042', '000000043', $body))), 'Vaše-krmivo rozpor v čísle objednávky');
	Assert::null($parser->parse(message($shop, $update, 'Vaše objednávka 000000042 byla změněna.')), 'Vaše-krmivo neznámý stav');
});

test('Výběr výrobku podle ceny', function () use ($shop, $confirm): void {
	$parser = emailParser();
	$notice = $parser->parse(message($shop, $confirm, 'Číslo Vaší objednávky je 000000042. Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou. Název Množství m/ks Cena bez DPH Cena s DPH Granule (skladem) 10 1 000,00 Kč 1 200 Kč Pelíšek (skladem) 1 400,00 Kč 480 Kč'));
	Assert::same('Pelíšek (+ 1 další)', $notice?->label, 'Vaše-krmivo porovná ceny za kus a počítá položky');
});
