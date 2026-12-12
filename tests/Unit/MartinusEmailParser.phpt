<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

$shop = 'objednavky@martinus.cz';
$subject = 'Potvrzení objednávky č. 000042';
$confirmation = 'Číslo vaší objednávky: 000042 Způsob doručení: Osobní odběr Objednané zboží: Kniha 250 Kč Místo odběru: Test Telefonní kontakt';
$ready = 'Objednavku c. 000042 mate pripraveny v prodejne (Test / tel. 123).';

test('Osobní odběr na prodejně', function () use ($shop, $subject, $confirmation): void {
	$parser = emailParser();
	$notice = $parser->parse(message($shop, $subject, $confirmation));
	Assert::same('000042', $notice?->orderReference);
	Assert::same('Kniha', $notice->label);
	Assert::same('Test', $notice->pickupName);
});

test('Jiná doprava a nesouhlasící číslo', function () use ($shop, $subject, $confirmation): void {
	$parser = emailParser();
	Assert::null($parser->parse(message($shop, $subject, str_replace('Osobní odběr','Kurýr', $confirmation))), 'Objednávka s doručením domů');
	Assert::null($parser->parse(message($shop, $subject, str_replace('000042','000043', $confirmation))), 'Rozpor identit objednávky');
});

test('Výzva bez lhůty', function () use ($shop, $ready): void {
	$parser = emailParser();
	$notice = $parser->parse(message($shop, 'Zpráva k Vaší objednávce č. 000042', $ready));
	Assert::same(DuckTracking\Model\Shipment\ShipmentStatus::ReadyForPickup, $notice?->status);
	Assert::null($notice->pickupUntil);
});

test('Lhůta uvedená ve zprávě', function () use ($shop, $ready): void {
	$parser = emailParser();
	$notice = $parser->parse(message($shop, 'Zpráva k Vaší objednávce č. 000042', "$ready Muzete ji prevzit do 3 kalendarnich dni."));
	Assert::same('2027-01-04 22:59:59', $notice?->pickupUntil?->format('Y-m-d H:i:s'), 'Kalendářní lhůta podle data v Praze.');
});

test('Nejdražší kniha v objednávce', function () use ($confirmation): void {
	$parser = emailParser();
	$notice = $parser->parse(message('objednavky@martinus.cz', 'Potvrzení objednávky č. 000042', str_replace('Kniha 250 Kč', 'Kniha 250 Kč Atlas 1 099 Kč', $confirmation)));
	Assert::same('Atlas (+ 1 další)', $notice?->label, 'Nejdražší kniha Martinusu');
});
