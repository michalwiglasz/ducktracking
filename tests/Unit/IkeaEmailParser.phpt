<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Vlastní odběr, externí výdejny a termíny', function (): void {
	$parser = emailParser();
	$ikea = 'do-not-reply@ikea.com';
	$confirm = 'Číslo objednávky 0000000042 Klikni a vyzvedni Datum vyzvednutí: Pátek, 1. ledna 2027 10:00 – 12:00 '
		. 'Adresa výdejního místa (1 of 1) IKEA Výdejní sklad Testovací 1 Test CZ Objednané položky Množství Mezisoučet [TEST] TEST police 90,00 Kč';
	$notice = $parser->parse(message($ikea, 'Potvrzení objednávky', $confirm));
	Assert::true($notice?->sender === 'IKEA' && $notice->orderReference === '0000000042' && $notice->label === 'TEST police' && $notice->status->value === 'preparing'
		&& $notice->pickupAddress === 'IKEA Výdejní sklad Testovací 1 Test' && $notice->deliveryWindowEnd?->format('H:i') === '11:00', 'IKEA potvrzení osobního odběru');
	foreach (['PPL Parcelshop', 'AlzaBox', 'DPD Pickup', 'Cizí výdejna', 'IKEA Test;PPL Parcelshop'] as $external) {
		Assert::null($parser->parse(message($ikea, 'Potvrzení objednávky', str_replace('IKEA Výdejní sklad', $external, $confirm))), 'IKEA externí výdejna');
	}
	foreach ([str_replace('1 of 1', '1 of 2', $confirm), $confirm . ' Číslo objednávky 0000000043', $confirm . ' Adresa výdejního místa (1 of 1) AlzaBox Test CZ'] as $mixed) {
		Assert::null($parser->parse(message($ikea, 'Potvrzení objednávky', $mixed)), 'IKEA nejednoznačná objednávka');
	}
	$readySubject = 'Vaša objednávka 0000000042 je připravena k vyzvednutí';
	$ready = 'Klikni a vyzvedni 0000000042 je připravena k vyzvednutí v obchodním domě IKEA. Objednávku si vyzvedněte nejpozději do dvou dnů. '
		. 'Váš zvolený časový slot: pátek 1. ledna 2027 od 10:00 do12:00 Vaše objednávka je připravena k vyzvednutí v obchodním domě IKEA: IKEA Test, Testovací 1 CZ Číslo objednávky: 0000000042';
	$notifier = 'information@cm.order.email.ikea.com';
	$notice = $parser->parse(message($notifier, $readySubject, $ready));
	Assert::true($notice?->sender === 'IKEA' && $notice->status->value === 'ready_for_pickup' && $notice->pickupUntil?->format('Y-m-d H:i:s') === '2027-01-03 22:59:59'
		&& $notice->deliveryWindowStart?->format('H:i') === '09:00' && $notice->pickupCode === null, 'IKEA výdejní okno, lhůta a číslo objednávky');
	Assert::null($parser->parse(message($notifier, str_replace('42', '43', $readySubject), $ready)), 'IKEA nesouhlasí číslo v předmětu');
	Assert::null($parser->parse(message('example@example.org', $readySubject, $ready)), 'IKEA neznámý odesílatel');
	$collected = 'Vaše objednávka 0000000042 byla vyzvednuta dne pátek, 1.ledna 2027 v 11:15. Výdejní místo - obchodní dům - 123 Stav dopravy: Vyzvednuto Zákazníkem';
	$notice = $parser->parse(message($ikea, 'Užíváte si své pohodlí?', $collected));
	Assert::true($notice?->sender === 'IKEA' && $notice->status->value === 'delivered' && $notice->sentAt?->format('Y-m-d H:i') === '2027-01-01 10:15', 'IKEA skutečné převzetí');
	Assert::null($parser->parse(message($ikea, 'Užíváte si své pohodlí?', str_replace('Výdejní místo - obchodní dům', 'Výdejní box', $collected))), 'IKEA převzetí v externím boxu');
	Assert::null($parser->parse(message($notifier, 'Potvrzení přeplánování', 'Klikni a vyzvedni - obchodní dům Nové datum a čas: 1. 1. 2027 10:00 - 12:00')), 'IKEA přeplánování bez čísla');
	$notice = $parser->parse(message($ikea, 'Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test CZ Objednané položky Množství Mezisoučet [A] Police 250,00 Kč x 10 2 500,00 Kč [B] Skříň 650,00 Kč Cena za zboží'));
	Assert::same('Skříň (+ 1 další)', $notice?->label, 'IKEA použije jednotkovou cenu');
	$notice = $parser->parse(message($notifier, $readySubject, $ready . ' Výrobky k vyzvednutí v obchodním domě IKEA: [Image of ] Police 100 Kč 100.100.10 Množství: 5 Piece [Image of ] Skříň 250 Kč 100.100.20 Množství: 1 Piece []'));
	Assert::same('Skříň (+ 1 další)', $notice?->label, 'Seznam výrobků ve výzvě IKEA');
});
