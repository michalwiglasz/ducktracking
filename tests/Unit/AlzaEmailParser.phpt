<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Výdejní kód a popisek objednávky', function (): void {
	$parser = emailParser();
	$alza = 'sluzebnicek@alza.cz';
	$readySubject = 'Připraveno v AlzaBoxu / Obj. č. 000042';
	$readyBody = 'Objednávka 000042 právě dorazila do AlzaBoxu. ';
	foreach ([
		['Kód pro vyzvednutí: 001 234 K vyzvednutí do: Sobota 2. 1. 20:00', '001234'],
		['Kód pro vyzvednutí 001234 Kód pro vyzvednutí: 001 234', '001234'],
		['Kód pro vyzvednutí 001234 Kód pro vyzvednutí 987654', null],
		['Částka k úhradě 123456 Kč', null],
		['Kód pro vyzvednutí Částka k úhradě K vyzvednutí do 123456 Kč', null],
	] as [$body, $expected]) {
		$notice = $parser->parse(message($alza, $readySubject, $readyBody . $body));
		Assert::true($notice !== null && $notice->pickupCode === $expected, 'AlzaBox – přiřazení výdejního kódu.');
	}
	$notice = $parser->parse(message($alza, 'Už to chystáme. / Obj. č. 000042',
		'Objednávka 000042 Doprava - AlzaBox 4x Police 299 Kč 1x Skříň 1 199 Kč 1x Doprava - AlzaBox 39 Kč 1x Sleva na dopravné -39 Kč'));
	Assert::same('Skříň (+ 1 další)', $notice?->label, 'Alza bez HTML odkazů, vynechání služeb');
});
