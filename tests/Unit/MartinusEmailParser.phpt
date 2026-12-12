<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/email.php';

test('Osobní odběr, číslo objednávky a úložní doba', function (): void {
	$parser = emailParser();
	$shop = 'objednavky@martinus.cz';
	$subject = 'Potvrzení objednávky č. 000042';
	$confirmation = 'Číslo vaší objednávky: 000042 Způsob doručení: Osobní odběr Objednané zboží: Kniha 250 Kč Místo odběru: Test Telefonní kontakt';
	$notice = $parser->parse(message($shop, $subject, $confirmation));
	Assert::true($notice?->orderReference === '000042' && $notice->label === 'Kniha' && $notice->pickupName === 'Test', 'Objednávka Martinusu na prodejnu');
	Assert::null($parser->parse(message($shop, $subject, str_replace('Osobní odběr','Kurýr', $confirmation))), 'Objednávka s doručením domů');
	Assert::null($parser->parse(message($shop, $subject, str_replace('000042','000043', $confirmation))), 'Rozpor identit objednávky');
	$ready = 'Objednavku c. 000042 mate pripraveny v prodejne (Test / tel. 123).';
	$notice = $parser->parse(message($shop, 'Zpráva k Vaší objednávce č. 000042', $ready));
	Assert::true($notice?->status === DuckTracking\Model\Shipment\ShipmentStatus::ReadyForPickup && $notice->pickupUntil === null, 'Nevymýšlet chybějící lhůtu.');
	$notice = $parser->parse(message($shop, 'Zpráva k Vaší objednávce č. 000042', "$ready Muzete ji prevzit do 3 kalendarnich dni."));
	Assert::same('2027-01-04 22:59:59', $notice?->pickupUntil?->format('Y-m-d H:i:s'), 'Kalendářní lhůta podle data v Praze.');
	$notice = $parser->parse(message('objednavky@martinus.cz', 'Potvrzení objednávky č. 000042', str_replace('Kniha 250 Kč', 'Kniha 250 Kč Atlas 1 099 Kč', $confirmation)));
	Assert::same('Atlas (+ 1 další)', $notice?->label, 'Nejdražší kniha Martinusu');
});
