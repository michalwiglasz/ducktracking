<?php
declare(strict_types=1);

function datartEmail(string $kind, string $delivery = 'Osobní odběr'): string
{
	[$subject, $body, $state, $date] = match ($kind) {
		'confirmation' => ['Potvrzení objednávky číslo 000042',
			'Z Vaší objednávky s číslem 000042 máme radost. Očekáváme, že zboží bude připraveno nejdříve 2.1.2027 9:30.',
			'skladem', 'Thu, 31 Dec 2026 10:00:00 +0000'],
		'payment' => ['Máte zaplaceno! Přijatá platba k objednávce 000042', 'Potvrzujeme přijetí platby k objednávce 000042.',
			'skladem', 'Thu, 31 Dec 2026 11:00:00 +0000'],
		'transit' => ['Objednávka č. 000042 je na cestě na prodejnu',
			'Váš balíček s objednávkou číslo 000042 je na cestě na prodejnu Brno - Test - DATART. Až bude připravena, budeme Vás informovat.',
			'připravujeme', 'Fri, 1 Jan 2027 10:00:00 +0000'],
		'ready' => ['Vaše objednávka 000042 je připravena k vyzvednutí',
			'Vaše objednávka číslo 000042 už se na Vás těší na prodejně Brno - Test - DATART. Posledním dnem pro vyzvednutí objednávky je 6.1.2027. '
			. 'Váš PIN pro vyzvednutí je: 0042 Otevírací doba prodejny Adresa prodejny Brno - Test - DATART Testovací 1 602 00 Brno Způsob platby kartou.',
			'připraveno k odběru', 'Sat, 2 Jan 2027 10:00:00 +0000'],
		'invoice' => ['Daňový doklad k objednávce 000042', 'Fakturu k Vaší objednávce číslo 000042 naleznete v příloze.',
			'fakturováno', 'Mon, 4 Jan 2027 10:00:00 +0000'],
		'cancellation' => ['Vaše objednávka byla stornována', 'Potvrzujeme, že jste provedl storno Vaší objednávky číslo 000042 ze dne 2.1.2027.',
			null, 'Tue, 5 Jan 2027 10:00:00 +0000'],
	};
	if ($state !== null) {
		$body .= ' Název produktu Počet kusů Cena Adaptér ' . $state . ' 2 ks 300 Kč Nabíječka ' . $state
			. ' 1 ks 200 Kč Dopravné 0 Kč CELKEM 500 Kč';
		if ($kind !== 'ready') {
			$body .= " Způsob doručení $delivery Způsob platby kartou Dodací adresa Brno - Test - DATART";
		}
	}
	$email = str_replace('Thu, 31 Dec 2026 23:30:00 +0000', $date, message('noreply@datart.cz', $subject, $body));
	return $email;
}
