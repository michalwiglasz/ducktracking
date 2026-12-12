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
