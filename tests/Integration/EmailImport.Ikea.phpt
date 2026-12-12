<?php
declare(strict_types=1);

use DuckTracking\Model\Email\EmailImport;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

test('Ikea – párování avíz podle objednávky', function (): void {
	$container = developmentContainer();
	$db = temporaryDatabase($container);
	$import = $container->getByType(EmailImport::class);

	$ikeaConfirmation = "From: do-not-reply@ikea.com\r\nDate: Fri, 11 Dec 2026 10:00:00 +0100\r\nSubject: Potvrzení objednávky\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test, Testovací 1 CZ";
	$ikeaId = $import->import(1, $ikeaConfirmation)->shipmentId;
	Assert::true($import->import(1, $ikeaConfirmation)->outcome === DuckTracking\Model\Email\ImportOutcome::AlreadyImported, 'Repeated IKEA confirmation.');
	$ikeaCollected = str_replace(['Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test, Testovací 1 CZ'],
		['Užíváte si své pohodlí?', 'Objednávka 0000000042 byla vyzvednuta dne pátek, 11.prosince 2026 v 12:00. Výdejní místo - obchodní dům - 123 Stav dopravy: Vyzvednuto Zákazníkem'], $ikeaConfirmation);
	Assert::true($import->import(1, $ikeaCollected)->shipmentId === $ikeaId && $db->fetchField('SELECT status FROM shipments WHERE id=?', $ikeaId) === 'delivered', 'IKEA order reference links the collection event.');
	Assert::true($import->import(2, $ikeaConfirmation)->shipmentId !== $ikeaId, 'IKEA imports belong to the mailbox owner.');
});
