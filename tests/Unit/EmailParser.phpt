<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Šablony dopravců, kontrola odesílatelů a nejednoznačná avíza', function (): void {
	$parser = emailParser();
	$dpd = 'noreply@dpd.cz';
	$gls = 'noreply@gls-czech.com';
	$balikovna = 'balikovna@balikovna.cz';
	$alza = 'sluzebnicek@alza.cz';
	$packeta = 'noreply@zasilkovna.cz';
	$number = '00000000000042';
	$box = "Váš balík $number jsme vyzvedli u odesílatele Obchod a vezeme ho do výdejního místa AlzaBox Test Dáme vám vědět.";
	$cases = [
		[$dpd, 'Váš balíček DPD už je na cestě', "Váš balíček č. $number ze zahraničí od odesílatele Obchod Vám vezeme na adresu (Test 1).", 'in_transit', ['sender' => 'Obchod', 'deliveryAddress' => 'Test 1']],
		[$dpd, 'Váš balíček už vezeme do výdejního boxu', $box, 'in_transit', ['carrier' => 'dpd', 'pickupAddress' => 'AlzaBox Test', 'pickupCode' => null]],
		[$dpd, 'Dnes Vám doručíme balíček', "Váš balíček č. $number od Obchod doručíme dnes mezi 13:47-14:47.", 'out_for_delivery', ['deliveryWindowStart' => '2027-01-01 12:47', 'deliveryWindowEnd' => '2027-01-01 13:47']],
		[$dpd, 'Dnes vám přivezeme balíček do boxu', "Váš balíček č. $number jsme vyzvedli u odesílatele Obchod a vezeme ho do boxu (Test 1). Balíček doručíme na adresu (Test 1) dnes mezi 13:47 a 14:47.", 'out_for_delivery', ['deliveryWindowStart' => '2027-01-01 12:47', 'deliveryWindowEnd' => '2027-01-01 13:47']],
		[$dpd, 'Váš balík je připraven ve výdejním boxu', "Váš balík $number jsme doručili na jiné výdejní místo: Box Test Kód pro otevření schránky: 001234 Pro balík se prosíme zastavte do 3.1.2027 17:20", 'ready_for_pickup', ['pickupCode' => '001234', 'pickupUntil' => '2027-01-03 16:20']],
		[$gls, 'GLS - Převzali jsme váš balík od Test', 'PIN kód pro vyzvednutí vám zašleme. Číslo balíku: 000042 Odesílatel: Test 🔵 GLS 000042 Dobírka: 0', 'shipped', ['pickupCode' => null, 'sender' => 'Test']],
		[$gls, 'GLS - Váš balík od Test je připraven k vyzvednutí', 'Číslo balíku: 000042 PIN kód: 000123 Balík si můžete vyzvednout nejpozději dne 2. 1. 2027.', 'ready_for_pickup', ['pickupCode' => '000123', 'pickupUntil' => '2027-01-02 22:59']],
		[$gls, 'GLS - Doručili jsme váš balík od Test', 'Potvrzujeme doručení balíku 000042.', 'delivered', ['trackingNumber' => '000042']],
		[$balikovna, 'Váš balík DR000042E je v našich rukách', 'Váš balík od Test jsme převzali. Číslo balíku: DR000042E', 'shipped', ['sender' => 'Test']],
		[$balikovna, 'Vezeme Vám balík DR000042E', 'Číslo balíku: DR000042E', 'out_for_delivery', ['trackingNumber' => 'DR000042E']],
		[$balikovna, 'Balík DR000042E už na Vás čeká', 'Kód pro vyzvednutí: 00aX Číslo balíku: DR000042E Balík uložen: do 2. 1. 2027 Adresa pro vyzvednutí: Test 1 Zjistěte více', 'ready_for_pickup', ['pickupCode' => '00aX', 'pickupAddress' => 'Test 1']],
		[$balikovna, 'Potvrzení o převzetí balíku DR000042E', 'Číslo balíku: DR000042E', 'delivered', ['trackingNumber' => 'DR000042E']],
		[$alza, 'Už to chystáme. / Obj. č. 000042', 'Vaši objednávku 000042 začínáme zpracovávat. Předpokládaný termín doručení Pátek 1.1. do 13:00 Doprava - AlzaBox', 'preparing', ['sender' => 'Alza.cz', 'trackingNumber' => null, 'orderReference' => '000042', 'estimatedDeliveryAt' => '2027-01-01 12:00']],
		[$alza, 'Informace o zpoždění objednávky č. 000042', 'Objednávka 000042 Předpokládaný termín doručení je nejpozději 2.1. 15:00 Doprava - AlzaBox', 'delay_notice', ['sender' => 'Alza.cz', 'status' => null, 'estimatedDeliveryAt' => '2027-01-02 14:00']],
		[$alza, 'Připraveno v AlzaBoxu / Obj. č. 000042', 'Vaše objednávka 000042 právě dorazila do AlzaBoxu - Test na adrese Test 1 . ( mapa/navigace ) Kód pro vyzvednutí Částka k úhradě K vyzvednutí do 000 123 0 Kč Sobota 2.1. 20:00', 'ready_for_pickup', ['sender' => 'Alza.cz', 'pickupCode' => '000123', 'pickupAddress' => 'Test 1', 'pickupUntil' => '2027-01-02 19:00']],
	];
	$old = 'vaše zásilka číslo Z 000 0000 042 od odesilatele Test je pro vás připravena. Heslo pro vydání zásilky je 0AB12 . Adresa: Test 2 Zobrazit na mapě';
	$new = 'Číslo zásilky Z 000 0000 042 vaše zásilka od Test právě dorazila do Z-BOXu. Zásilku vyzvednete pomocí mobilní aplikace nebo kódu: 0 0 1 2 3 4 K vyzvednutí do 2.1.2027 12:00';
	foreach ([
		['Převzali jsme zásilku', 'internetový obchod Test nám předal vaši zásilku číslo Z 000 0000 042', 'shipped', ['sender' => 'Test']],
		['Zásilka byla převzata', 'Číslo zásilky Z0000000042 převzali vaši zásilku od Test a brzy ji doručíme', 'shipped', ['pickupCode' => null]],
		['Zásilka je připravena k výdeji', "$old nejpozději dne 2. ledna .", 'ready_for_pickup', ['pickupUntil' => '2027-01-02 22:59']],
		['Vaše zásilka je připravena k vyzvednutí', $new, 'ready_for_pickup', ['pickupCode' => '001234']],
		['Poslední den uložení zásilky', "$old zítra je poslední možnost", 'pickup_reminder', ['pickupUntil' => '2027-01-02 22:59']],
		['Připomenutí nevyzvednuté zásilky', $old, 'pickup_reminder', ['pickupCode' => '0AB12']],
		['Upozornění: Zásilka připravena k výdeji', $new, 'pickup_reminder', ['pickupUntil' => '2027-01-02 11:00']],
	] as [$subject, $body, $kind, $fields]) {
		$cases[] = [$packeta, $subject, $body, $kind, $fields + ['trackingNumber' => 'Z0000000042']];
	}
	$dpdSubject = 'Váš balíček už vezeme do výdejního boxu';
	$annotated = str_replace('AlzaBox Test', 'AlzaBox<x-msg://9/#m_123_> Test<#m_456_>', $box);
	Assert::same('AlzaBox Test', $parser->parse(message($dpd, $dpdSubject, $annotated))?->pickupAddress, 'Interní odkazy v přímé textové zprávě DPD.');
	$html = str_replace('AlzaBox Test', '<a href="x-msg://9/#m_123_">AlzaBox</a> Test&lt;x-msg://9/#m_456_&gt;', $box)
		. ' <a href="https://example.org/track">Sledovat</a>';
	$eml = str_replace('text/plain', 'text/html', message($dpd, $dpdSubject, $html));
	$decoded = (new DuckTracking\Model\Email\MimeDecoder)->decode($eml);
	Assert::true($decoded?->links === ['https://example.org/track' => 'Sledovat']
		&& $parser->parse($eml)?->pickupAddress === 'AlzaBox Test', 'HTML zachová název výdejního místa a veřejný odkaz.');
	foreach ($cases as [$from, $subject, $body, $kind, $fields]) {
		$notice = $parser->parse(message($from, $subject, $body));
		Assert::same($kind, $notice?->eventKind, $subject);
		foreach ($fields as $field => $expected) {
			$actual = $notice->$field;
			Assert::same($expected, $actual instanceof DateTimeImmutable ? $actual->format('Y-m-d H:i') : $actual, "$subject ($field)");
		}
		Assert::null($parser->parse(message("$from.example.org", $subject, $body)), 'Cizí odesílatel');
	}
	foreach ([
		[$balikovna, 'Balík DR000043E už na Vás čeká', 'Číslo balíku: DR000042E'],
		[$dpd, 'Váš balíček už vezeme do výdejního boxu', "$box Váš balík 00000000000043"],
		[$gls, 'GLS - Doručili jsme váš balík od Test', 'Potvrzujeme doručení balíku 000042. Číslo balíku: 000043'],
		[$alza, 'Už to chystáme. / Obj. č. 000042', 'Vaši objednávku 000042 doručí přepravce.'],
		[$packeta, 'Vaše zásilka je připravena k vyzvednutí', "$new Číslo zásilky Z 000 0000 043"],
	] as [$from, $subject, $body]) {
		Assert::null($parser->parse(message($from, $subject, $body)), 'Nejednoznačná zásilka nebo jiný přepravce.');
	}
	$dpdBox = $parser->parse(message($dpd, 'Dnes vám přivezeme balíček do boxu', "Váš balíček č. $number doručíme na adresu Test 1 mezi 13:47–14:47."));
	Assert::true($dpdBox?->deliveryAddress === 'Test 1' && $dpdBox->deliveryWindowEnd?->format('H:i') === '13:47', 'Rozvoz DPD do boxu.');
});
