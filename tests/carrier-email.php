<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Email\EmailParser;

require dirname(__DIR__) . '/vendor/autoload.php';
$parser = Bootstrap::boot()->getByType(EmailParser::class);

function message(string $from, string $subject, string $body): string
{
	return "From: $from\r\nDate: Thu, 31 Dec 2026 23:30:00 +0000\r\n"
		. 'Subject: =?UTF-8?B?' . base64_encode($subject) . "?=\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body";
}

function verify(bool $ok, string $name): void
{
	if (!$ok) {
		throw new RuntimeException($name);
	}
}

$cleaner = new DuckTracking\Model\Email\UrlCleaner;
foreach (['http', 'https'] as $scheme) {
	$target = "$scheme://example.org/parcel?id=42";
	$wrapped = 'https://eur.safelinks.protection.outlook.com/?url=' . rawurlencode($target . '&utm_source=email');
	verify($cleaner->cleanUrl($wrapped) === $target, "Rozbalení Outlook odkazu pro $scheme");
}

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
verify($parser->parse(message($dpd, $dpdSubject, $annotated))?->pickupAddress === 'AlzaBox Test', 'Interní odkazy v přímé textové zprávě DPD.');
$html = str_replace('AlzaBox Test', '<a href="x-msg://9/#m_123_">AlzaBox</a> Test&lt;x-msg://9/#m_456_&gt;', $box)
	. ' <a href="https://example.org/track">Sledovat</a>';
$eml = str_replace('text/plain', 'text/html', message($dpd, $dpdSubject, $html));
$decoded = (new DuckTracking\Model\Email\MimeDecoder)->decode($eml);
verify($decoded?->links === ['https://example.org/track' => 'Sledovat']
	&& $parser->parse($eml)?->pickupAddress === 'AlzaBox Test', 'HTML zachová název výdejního místa a veřejný odkaz.');
foreach ($cases as [$from, $subject, $body, $kind, $fields]) {
	$notice = $parser->parse(message($from, $subject, $body));
	verify($notice?->eventKind === $kind, $subject);
	foreach ($fields as $field => $expected) {
		$actual = $notice->$field;
		verify(($actual instanceof DateTimeImmutable ? $actual->format('Y-m-d H:i') : $actual) === $expected, "$subject ($field)");
	}
	verify($parser->parse(message("$from.example.org", $subject, $body)) === null, 'Cizí odesílatel');
}
foreach ([
	[$balikovna, 'Balík DR000043E už na Vás čeká', 'Číslo balíku: DR000042E'],
	[$dpd, 'Váš balíček už vezeme do výdejního boxu', "$box Váš balík 00000000000043"],
	[$gls, 'GLS - Doručili jsme váš balík od Test', 'Potvrzujeme doručení balíku 000042. Číslo balíku: 000043'],
	[$alza, 'Už to chystáme. / Obj. č. 000042', 'Vaši objednávku 000042 doručí přepravce.'],
	[$packeta, 'Vaše zásilka je připravena k vyzvednutí', "$new Číslo zásilky Z 000 0000 043"],
] as [$from, $subject, $body]) {
	verify($parser->parse(message($from, $subject, $body)) === null, 'Nejednoznačná zásilka nebo jiný přepravce.');
}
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
	verify($notice !== null && $notice->pickupCode === $expected, 'AlzaBox – přiřazení výdejního kódu.');
}
echo "OK: 21 šablon, identity, termíny, PINy a odmítnutí nesprávných nebo nejednoznačných zpráv.\n";

$shop = 'objednavky@martinus.cz';
$subject = 'Potvrzení objednávky č. 000042';
$confirmation = 'Číslo vaší objednávky: 000042 Způsob doručení: Osobní odběr Objednané zboží: Kniha 250 Kč Místo odběru: Test Telefonní kontakt';
$notice = $parser->parse(message($shop, $subject, $confirmation));
verify($notice?->orderReference === '000042' && $notice->label === 'Kniha' && $notice->pickupName === 'Test', 'Objednávka Martinusu na prodejnu');
verify($parser->parse(message($shop, $subject, str_replace('Osobní odběr','Kurýr', $confirmation))) === null, 'Objednávka s doručením domů');
verify($parser->parse(message($shop, $subject, str_replace('000042','000043', $confirmation))) === null, 'Rozpor identit objednávky');
$ready = 'Objednavku c. 000042 mate pripraveny v prodejne (Test / tel. 123).';
$notice = $parser->parse(message($shop, 'Zpráva k Vaší objednávce č. 000042', $ready));
verify($notice?->status === DuckTracking\Model\Shipment\ShipmentStatus::ReadyForPickup && $notice->pickupUntil === null, 'Nevymýšlet chybějící lhůtu.');
$notice = $parser->parse(message($shop, 'Zpráva k Vaší objednávce č. 000042', "$ready Muzete ji prevzit do 3 kalendarnich dni."));
verify($notice?->pickupUntil?->format('Y-m-d H:i:s') === '2027-01-04 22:59:59', 'Kalendářní lhůta podle data v Praze.');
$dpdBox = $parser->parse(message($dpd, 'Dnes vám přivezeme balíček do boxu', "Váš balíček č. $number doručíme na adresu Test 1 mezi 13:47–14:47."));
verify($dpdBox?->deliveryAddress === 'Test 1' && $dpdBox->deliveryWindowEnd?->format('H:i') === '13:47', 'Rozvoz DPD do boxu.');
echo "OK: potvrzení Martinusu, osobní odběr, identita objednávky, úložní doba a rozvoz DPD.\n";

$ikea = 'do-not-reply@ikea.com';
$confirm = 'Číslo objednávky 0000000042 Klikni a vyzvedni Datum vyzvednutí: Pátek, 1. ledna 2027 10:00 – 12:00 '
	. 'Adresa výdejního místa (1 of 1) IKEA Výdejní sklad Testovací 1 Test CZ Objednané položky Množství Mezisoučet [TEST] TEST police 90,00 Kč';
$notice = $parser->parse(message($ikea, 'Potvrzení objednávky', $confirm));
verify($notice?->sender === 'IKEA' && $notice->orderReference === '0000000042' && $notice->label === 'TEST police' && $notice->status->value === 'preparing'
	&& $notice->pickupAddress === 'IKEA Výdejní sklad Testovací 1 Test' && $notice->deliveryWindowEnd?->format('H:i') === '11:00', 'IKEA potvrzení osobního odběru');
foreach (['PPL Parcelshop', 'AlzaBox', 'DPD Pickup', 'Cizí výdejna', 'IKEA Test;PPL Parcelshop'] as $external) {
	verify($parser->parse(message($ikea, 'Potvrzení objednávky', str_replace('IKEA Výdejní sklad', $external, $confirm))) === null, 'IKEA externí výdejna');
}
foreach ([str_replace('1 of 1', '1 of 2', $confirm), $confirm . ' Číslo objednávky 0000000043', $confirm . ' Adresa výdejního místa (1 of 1) AlzaBox Test CZ'] as $mixed) {
	verify($parser->parse(message($ikea, 'Potvrzení objednávky', $mixed)) === null, 'IKEA nejednoznačná objednávka');
}
$readySubject = 'Vaša objednávka 0000000042 je připravena k vyzvednutí';
$ready = 'Klikni a vyzvedni 0000000042 je připravena k vyzvednutí v obchodním domě IKEA. Objednávku si vyzvedněte nejpozději do dvou dnů. '
	. 'Váš zvolený časový slot: pátek 1. ledna 2027 od 10:00 do12:00 Vaše objednávka je připravena k vyzvednutí v obchodním domě IKEA: IKEA Test, Testovací 1 CZ Číslo objednávky: 0000000042';
$notifier = 'information@cm.order.email.ikea.com';
$notice = $parser->parse(message($notifier, $readySubject, $ready));
verify($notice?->sender === 'IKEA' && $notice->status->value === 'ready_for_pickup' && $notice->pickupUntil?->format('Y-m-d H:i:s') === '2027-01-03 22:59:59'
	&& $notice->deliveryWindowStart?->format('H:i') === '09:00' && $notice->pickupCode === null, 'IKEA výdejní okno, lhůta a číslo objednávky');
verify($parser->parse(message($notifier, str_replace('42', '43', $readySubject), $ready)) === null, 'IKEA nesouhlasí číslo v předmětu');
verify($parser->parse(message('example@example.org', $readySubject, $ready)) === null, 'IKEA neznámý odesílatel');
$collected = 'Vaše objednávka 0000000042 byla vyzvednuta dne pátek, 1.ledna 2027 v 11:15. Výdejní místo - obchodní dům - 123 Stav dopravy: Vyzvednuto Zákazníkem';
$notice = $parser->parse(message($ikea, 'Užíváte si své pohodlí?', $collected));
verify($notice?->sender === 'IKEA' && $notice->status->value === 'delivered' && $notice->sentAt?->format('Y-m-d H:i') === '2027-01-01 10:15', 'IKEA skutečné převzetí');
verify($parser->parse(message($ikea, 'Užíváte si své pohodlí?', str_replace('Výdejní místo - obchodní dům', 'Výdejní box', $collected))) === null, 'IKEA převzetí v externím boxu');
verify($parser->parse(message($notifier, 'Potvrzení přeplánování', 'Klikni a vyzvedni - obchodní dům Nové datum a čas: 1. 1. 2027 10:00 - 12:00')) === null, 'IKEA přeplánování bez čísla');
echo "OK: IKEA osobní odběr, smluvené okno, převzetí a odmítnutí externí dopravy.\n";

foreach ([
	[$alza, 'Už to chystáme. / Obj. č. 000042', 'Objednávka 000042 Doprava - AlzaBox', 'cf8bbd550fa1cb2253aa2290581e78490c207460a1734424d3a170285354db3a'],
	[$ikea, 'Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test CZ', 'bdd956235a2f92388cb57662828ff93768e9a41c5bcde6c3c41bc74062ac45cc'],
] as [$from, $subject, $body, $previousKey]) {
	$notice = $parser->parse(message($from, $subject, $body));
	verify(bin2hex($notice->eventKey('test')) === $previousKey, 'Doplnění odesílatele zachová identitu již importovaného avíza.');
}

$shop = 'info@vase-krmivo.cz';
$confirm = 'Potvrzení Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042';
$update = 'Stav Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042';
$body = 'Číslo Vaší objednávky je 000000042 . Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou. '
	. 'Název Množství m/ks Cena bez DPH Cena s DPH Testovací krmivo (skladem) 1 50 Kč';
$notice = $parser->parse(message($shop, $confirm, $body));
verify($notice?->status->value === 'registered' && $notice->sender === 'Vaše-krmivo.cz' && $notice->pickupName === 'Prodejna Test'
	&& $notice->orderReference === '000000042' && $notice->label === 'Testovací krmivo', 'Vaše-krmivo potvrzení na prodejnu');
verify($parser->parse(message($shop, $confirm, str_replace('Prodejna Test', 'PPL', $body))) === null, 'Vaše-krmivo externí doprava');
verify($parser->parse(message($shop, $confirm, $body . ' Číslo Vaší objednávky je 000000043')) === null, 'Vaše-krmivo nejednoznačné číslo');
verify($parser->parse(message('info@example.org', $confirm, $body)) === null, 'Vaše-krmivo nesprávný odesílatel');
$body = 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.';
$notice = $parser->parse(message($shop, $update, $body));
verify($notice?->status->value === 'ready_for_pickup' && $notice->pickupAddress === 'Testovací 1, Test'
	&& $notice->pickupUntil?->format('Y-m-d H:i:s') === '2027-01-08 22:59:59', 'Vaše-krmivo sedmidenní lhůta od místního data');
verify($parser->parse(message($shop, $update, str_replace('000000042', '000000043', $body))) === null, 'Vaše-krmivo rozpor v čísle objednávky');
verify($parser->parse(message($shop, $update, 'Vaše objednávka 000000042 byla změněna.')) === null, 'Vaše-krmivo neznámý stav');
echo "OK: Vaše-krmivo.cz, identita objednávky, prodejna, první položka a termín odběru.\n";

$products = new DuckTracking\Model\Email\OrderProducts;
verify($products->label() === null, 'Prázdný seznam výrobků');
$products->add('Police', '1 234,50');
foreach (range(1, 21) as $others) {
	$products->add('Jiná police', '1234,50');
	$suffix = $others <= 4 ? 'další' : 'dalších';
	verify($products->label() === "Police (+ $others $suffix)", 'Shodné ceny a skloňování počtu');
}
$products = new DuckTracking\Model\Email\OrderProducts;
$products->add(str_repeat('Č', 255), null);
$products->add('Známá cena', '200');
verify(mb_strlen($products->label()) === 255 && str_ends_with($products->label(), ' (+ 1 další)'), 'Délka popisku a chybějící cena');

$notice = $parser->parse(message($alza, 'Už to chystáme. / Obj. č. 000042',
	'Objednávka 000042 Doprava - AlzaBox 4x Police 299 Kč 1x Skříň 1 199 Kč 1x Doprava - AlzaBox 39 Kč 1x Sleva na dopravné -39 Kč'));
verify($notice?->label === 'Skříň (+ 1 další)', 'Alza bez HTML odkazů, vynechání služeb');
$notice = $parser->parse(message('objednavky@martinus.cz', 'Potvrzení objednávky č. 000042', str_replace('Kniha 250 Kč', 'Kniha 250 Kč Atlas 1 099 Kč', $confirmation)));
verify($notice?->label === 'Atlas (+ 1 další)', 'Nejdražší kniha Martinusu');
$notice = $parser->parse(message($ikea, 'Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test CZ Objednané položky Množství Mezisoučet [A] Police 250,00 Kč x 10 2 500,00 Kč [B] Skříň 650,00 Kč Cena za zboží'));
verify($notice?->label === 'Skříň (+ 1 další)', 'IKEA použije jednotkovou cenu');
$notice = $parser->parse(message($shop, $confirm, 'Číslo Vaší objednávky je 000000042. Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou. Název Množství m/ks Cena bez DPH Cena s DPH Granule (skladem) 10 1 000,00 Kč 1 200 Kč Pelíšek (skladem) 1 400,00 Kč 480 Kč'));
verify($notice?->label === 'Pelíšek (+ 1 další)', 'Vaše-krmivo porovná ceny za kus a počítá položky');
$notice = $parser->parse(message($notifier, $readySubject, $ready . ' Výrobky k vyzvednutí v obchodním domě IKEA: [Image of ] Police 100 Kč 100.100.10 Množství: 5 Piece [Image of ] Skříň 250 Kč 100.100.20 Množství: 1 Piece []'));
verify($notice?->label === 'Skříň (+ 1 další)', 'Seznam výrobků ve výzvě IKEA');
