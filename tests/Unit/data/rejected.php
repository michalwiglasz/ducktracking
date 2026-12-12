<?php
declare(strict_types=1);

$dpd = 'noreply@dpd.cz';
$gls = 'noreply@gls-czech.com';
$balikovna = 'balikovna@balikovna.cz';
$alza = 'sluzebnicek@alza.cz';
$packeta = 'noreply@zasilkovna.cz';
$number = '00000000000042';
$box = "Váš balík $number jsme vyzvedli u odesílatele Obchod a vezeme ho do výdejního místa AlzaBox Test Dáme vám vědět.";
$new = 'Číslo zásilky Z 000 0000 042 vaše zásilka od Test právě dorazila do Z-BOXu. Zásilku vyzvednete pomocí mobilní aplikace nebo kódu: 0 0 1 2 3 4 K vyzvednutí do 2.1.2027 12:00';

return [
	'balikovna-number' => [$balikovna, 'Balík DR000043E už na Vás čeká', 'Číslo balíku: DR000042E'],
	'dpd-number' => [$dpd, 'Váš balíček už vezeme do výdejního boxu', "$box Váš balík 00000000000043"],
	'gls-number' => [$gls, 'GLS - Doručili jsme váš balík od Test', 'Potvrzujeme doručení balíku 000042. Číslo balíku: 000043'],
	'alza-external' => [$alza, 'Už to chystáme. / Obj. č. 000042', 'Vaši objednávku 000042 doručí přepravce.'],
	'packeta-number' => [$packeta, 'Vaše zásilka je připravena k vyzvednutí', "$new Číslo zásilky Z 000 0000 043"],
];
