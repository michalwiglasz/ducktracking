<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\EmailImport;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class EmailImportIkeaTest extends Tester\TestCase
{
	private Nette\Database\Connection $db;
	private EmailImport $import;
	private string $ikeaConfirmation;
	private int $ikeaId;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);

		$this->ikeaConfirmation = "From: do-not-reply@ikea.com\r\nDate: Fri, 11 Dec 2026 10:00:00 +0100\r\nSubject: Potvrzení objednávky\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test, Testovací 1 CZ";
		$this->ikeaId = $this->import->import(1, $this->ikeaConfirmation)->shipmentId;
	}


	public function testDuplicateAndSeparateOwners(): void
	{
		Assert::same(DuckTracking\Model\Email\ImportOutcome::AlreadyImported, $this->import->import(1, $this->ikeaConfirmation)->outcome, 'Repeated IKEA confirmation.');
		Assert::notSame($this->ikeaId, $this->import->import(2, $this->ikeaConfirmation)->shipmentId, 'IKEA imports belong to the mailbox owner.');
	}


	public function testCollectionClosesOrder(): void
	{
		$ikeaCollected = str_replace(['Potvrzení objednávky', 'Číslo objednávky 0000000042 Klikni a vyzvedni Adresa výdejního místa (1 of 1) IKEA Test, Testovací 1 CZ'],
			['Užíváte si své pohodlí?', 'Objednávka 0000000042 byla vyzvednuta dne pátek, 11.prosince 2026 v 12:00. Výdejní místo - obchodní dům - 123 Stav dopravy: Vyzvednuto Zákazníkem'], $this->ikeaConfirmation);
		Assert::same($this->ikeaId, $this->import->import(1, $ikeaCollected)->shipmentId);
		Assert::same('delivered', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $this->ikeaId));
	}
}

(new EmailImportIkeaTest)->run();
