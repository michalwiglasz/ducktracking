<?php
declare(strict_types=1);

function luxorPickupEmail(bool $ready = false): string
{
	$subject = $ready ? 'Vaše objednávka č. 000042 je připravena na prodejně' : 'Vaše objednávka č. 000042 byla přijata';
	$body = $ready
		? 'Zboží z vaší objednávky č. 000042 je již připraveno k odběru. Objednávka na vás počká 5 pracovních dnů. Na prodejně je připraveno:'
		: 'Číslo vaší objednávky je 000042. Předpokládané doručení: 03.01.2027 Vaše objednávka obsahuje:';
	$body .= ' <a href="https://www.luxor.cz/v/100/atlas">Atlas</a> Autor 160 Kč Počet: 2'
		. ' <a href="https://www.luxor.cz/v/101/román">Román</a> Autor 250 Kč Počet: 1 Slevový kupón (20 Kč)'
		. ' Vyzvednutí v prodejně 0 Kč Hotově nebo kartou při převzetí 0 Kč Celková cena 550 Kč'
		. ' Informace o prodejně Knihkupectví Luxor, Testovací centrum Otevírací doba'
		. ' <a href="https://www.luxor.cz/detail-objednavky/00000000-0000-0000-0000-000000000042?utm_source=email">000042</a>';
	$email = str_replace('text/plain', 'text/html', message('info@luxor.cz', $subject, $body));
	return $ready ? str_replace('Thu, 31 Dec 2026', 'Sat, 2 Jan 2027', $email) : $email;
}

function peneriniPickupEmail(bool $ready = false): string
{
	$subject = $ready ? 'Objednávka 000042 připravena k vyzvednutí' : 'Přijatá objednávka č. 000042';
	$body = $ready
		? 'Vaše objednávka číslo 000042 je nachystána k vyzvednutí na adrese: Penerini coffee shop, Testovací 1, Brno. Vyzvednout zboží si můžete po–pá. Zásilka bude uložena k vyzvednutí po dobu 5 pracovních dnů.'
		: 'Pokud jste zvolili možnost vyzvednutí zboží na prodejně, prosíme, vyčkejte.';
	$body .= ' Kód objednávky: 000042 Datum: 8.12.2026 Obsah objednávky Kód Položka Mn. Cena za kus Sleva Cena'
		. ' KAVA/150 Testovací káva 150 g 2 120 Kč 20 % 192 Kč DARK/150 Tmavá káva 150 g 1 159 Kč 0 % 159 Kč'
		. ' Osobní odběr na prodejně v Brně 1 0 Kč 0 % 0 Kč Hotově nebo platební kartou přímo na prodejně 1 0 Kč 0 % 0 Kč CENA CELKEM: 351 Kč';
	$email = message('eshop@penerini.cz', $subject, $body);
	return $ready ? str_replace('Thu, 31 Dec 2026', 'Sat, 2 Jan 2027', $email) : $email;
}

function luxorInvoiceEmail(): string
{
	return str_replace('Thu, 31 Dec 2026', 'Mon, 4 Jan 2027', message('info@luxor.cz', 'Daňový doklad k objednávce č. 000042',
		'Daňový doklad k vaší objednávce č. 000042. Pro zásilku č. Z000123 objednávky č. 000042 vám zasíláme daňový doklad v příloze.'));
}
