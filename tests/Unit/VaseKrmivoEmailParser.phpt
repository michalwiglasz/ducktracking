<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Prodejna, výběr výrobku a identita objednávky', function (): void {
	$parser = emailParser();
	$shop = 'info@vase-krmivo.cz';
	$confirm = 'Potvrzení Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042';
	$update = 'Stav Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042';
	$body = 'Číslo Vaší objednávky je 000000042 . Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou. '
		. 'Název Množství m/ks Cena bez DPH Cena s DPH Testovací krmivo (skladem) 1 50 Kč';
	$notice = $parser->parse(message($shop, $confirm, $body));
	Assert::true($notice?->status->value === 'registered' && $notice->sender === 'Vaše-krmivo.cz' && $notice->pickupName === 'Prodejna Test'
		&& $notice->orderReference === '000000042' && $notice->label === 'Testovací krmivo', 'Vaše-krmivo potvrzení na prodejnu');
	Assert::null($parser->parse(message($shop, $confirm, str_replace('Prodejna Test', 'PPL', $body))), 'Vaše-krmivo externí doprava');
	Assert::null($parser->parse(message($shop, $confirm, $body . ' Číslo Vaší objednávky je 000000043')), 'Vaše-krmivo nejednoznačné číslo');
	Assert::null($parser->parse(message('info@example.org', $confirm, $body)), 'Vaše-krmivo nesprávný odesílatel');
	$body = 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.';
	$notice = $parser->parse(message($shop, $update, $body));
	Assert::true($notice?->status->value === 'ready_for_pickup' && $notice->pickupAddress === 'Testovací 1, Test'
		&& $notice->pickupUntil?->format('Y-m-d H:i:s') === '2027-01-08 22:59:59', 'Vaše-krmivo sedmidenní lhůta od místního data');
	Assert::null($parser->parse(message($shop, $update, str_replace('000000042', '000000043', $body))), 'Vaše-krmivo rozpor v čísle objednávky');
	Assert::null($parser->parse(message($shop, $update, 'Vaše objednávka 000000042 byla změněna.')), 'Vaše-krmivo neznámý stav');
	$notice = $parser->parse(message($shop, $confirm, 'Číslo Vaší objednávky je 000000042. Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou. Název Množství m/ks Cena bez DPH Cena s DPH Granule (skladem) 10 1 000,00 Kč 1 200 Kč Pelíšek (skladem) 1 400,00 Kč 480 Kč'));
	Assert::same('Pelíšek (+ 1 další)', $notice?->label, 'Vaše-krmivo porovná ceny za kus a počítá položky');
});
