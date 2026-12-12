<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Stabilní identita starších avíz', function (): void {
	$parser = emailParser();
	$alza = 'sluzebnicek@alza.cz';
	$ikea = 'do-not-reply@ikea.com';
	foreach ([
		[$alza, 'Už to chystáme. / Obj. č. 000042', 'Objednávka 000042 Doprava - AlzaBox', 'cf8bbd550fa1cb2253aa2290581e78490c207460a1734424d3a170285354db3a'],
		[$ikea, 'Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test CZ', 'bdd956235a2f92388cb57662828ff93768e9a41c5bcde6c3c41bc74062ac45cc'],
	] as [$from, $subject, $body, $previousKey]) {
		$notice = $parser->parse(message($from, $subject, $body));
		Assert::same($previousKey, bin2hex($notice->eventKey('test')), 'Doplnění odesílatele zachová identitu již importovaného avíza.');
	}
});
