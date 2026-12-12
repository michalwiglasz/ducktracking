<?php
declare(strict_types=1);

use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\NoticeNeedsReview;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

test('VaseKrmivo – párování avíz podle objednávky', function (): void {
	$container = developmentContainer();
	$db = temporaryDatabase($container);
	$import = $container->getByType(EmailImport::class);

	$shopMail = static fn(string $kind, string $body, int $day): string =>
		"From: info@vase-krmivo.cz\r\nDate: $day Jan 2027 10:00:00 +0100\r\nSubject: $kind Vaší objednávky na www.vase-krmivo.cz, číslo: 000000042\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n$body";
	$confirm = $shopMail('Potvrzení', 'Číslo Vaší objednávky je 000000042. Zvolený způsob dopravy: Prodejna Test Zvolený způsob úhrady: Kartou.', 1);
	$paid = $shopMail('Stav', 'Právě jsme přijali platbu (potvrzení platby) k Vaší objednávce 000000042 . Objednávka bude předána expedici ke kompletaci.', 2);
	$ready = $shopMail('Stav', 'Vaše objednávka 000000042 je připravena k osobnímu odběru na naší prodejně Testovací 1, Test. Zboží si prosím vyzvedněte během 7 dní.', 3);
	$orderId = $import->import(1, $confirm)->shipmentId;
	Assert::exception(fn() => $import->import(2, $paid), NoticeNeedsReview::class);
	Assert::true($import->import(1, $paid)->shipmentId === $orderId && $db->fetchField('SELECT status FROM shipments WHERE id=?', $orderId) === 'preparing', 'Payment starts order preparation.');
	Assert::true($import->import(1, $ready)->shipmentId === $orderId && $db->fetchField('SELECT status FROM shipments WHERE id=?', $orderId) === 'ready_for_pickup', 'Pickup notice advances the same order.');
	Assert::true($import->import(1, $ready)->outcome === DuckTracking\Model\Email\ImportOutcome::AlreadyImported
		&& $db->fetchField('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?', $orderId) === 3, 'Duplicate pickup email preserves history.');
});
