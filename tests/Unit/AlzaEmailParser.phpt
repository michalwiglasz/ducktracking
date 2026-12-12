<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Popisek vychází z nejdražšího výrobku bez služeb', function (): void {
	$parser = emailParser();
	$alza = 'sluzebnicek@alza.cz';
	$notice = $parser->parse(message($alza, 'Už to chystáme. / Obj. č. 000042',
		'Objednávka 000042 Doprava - AlzaBox 4x Police 299 Kč 1x Skříň 1 199 Kč 1x Doprava - AlzaBox 39 Kč 1x Sleva na dopravné -39 Kč'));
	Assert::same('Skříň (+ 1 další)', $notice?->label, 'Alza bez HTML odkazů, vynechání služeb');
});

test('Storno po uplynutí lhůty', function (): void {
	$notice = emailParser()->parse(message('sluzebnicek@alza.cz', 'Objednávka 000042 byla zrušena',
		'Objednávka 000042 byla zrušena, jelikož nebyla vyzvednuta v termínu. Doručení na prodejnu - Test.'));
	Assert::same('cancelled', $notice?->status?->value);
	Assert::same('000042', $notice->orderReference);
	Assert::true($notice->requiresExistingShipment);
});

test('Částečné storno nezavírá objednávku', function (): void {
	$notice = emailParser()->parse(message('sluzebnicek@alza.cz', 'Zrušení objednávky 000042',
		'000042 Potvrzujeme zrušení objednávky. Potvrzujeme, že je objednávka zrušena částečně.'));
	Assert::null($notice);
});

test('Storno musí uvádět stejné číslo v těle a předmětu', function (): void {
	$notice = emailParser()->parse(message('sluzebnicek@alza.cz', 'Zrušení objednávky 000042',
		'000043 Potvrzujeme zrušení objednávky. Potvrzujeme, že je objednávka zrušena.'));
	Assert::null($notice);
});
