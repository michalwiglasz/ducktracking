<?php
declare(strict_types=1);

use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\NoticeNeedsReview;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

test('Martinus – párování avíz podle objednávky', function (): void {
	$container = developmentContainer();
	$db = temporaryDatabase($container);
	$import = $container->getByType(EmailImport::class);

	$eml = "From: objednavky@martinus.cz\r\nDate: Fri, 11 Dec 2026 10:30:00 +0100\r\nSubject: Zpráva k Vaší objednávce č. 000123\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nObjednavku c. 000123 mate pripraveny v prodejne (Test / tel. 123).";
	$id = $import->import(1, $eml)->shipmentId;
	Assert::true($import->import(1, $eml)->outcome === DuckTracking\Model\Email\ImportOutcome::AlreadyImported, 'Repeated Martinus notice.');
	$row = $db->fetch('SELECT * FROM shipments WHERE id=?', $id);
	Assert::true($row->pickup_until === null && $row->last_notice_at->format('H:i:s') === '09:30:00', 'Ready notice without deadline stores its timestamp in UTC.');

	$invoice = str_replace(['Zpráva k Vaší objednávce č. 000123', 'Fri, 11 Dec'], ['Faktura, která šetří přírodu', 'Sat, 12 Dec'], $eml);
	Assert::exception(fn() => $import->import(2, $invoice), NoticeNeedsReview::class);
	Assert::true($import->import(1, $invoice)->shipmentId === $id && $db->fetchField('SELECT status FROM shipments WHERE id=?', $id) === 'delivered', 'Invoice closes the matching order.');
});
