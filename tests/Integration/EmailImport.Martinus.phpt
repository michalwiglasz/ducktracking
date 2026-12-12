<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\NoticeNeedsReview;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class EmailImportMartinusTest extends Tester\TestCase
{
	private Nette\Database\Connection $db;
	private EmailImport $import;
	private string $eml;
	private int $id;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);

		$this->eml = "From: objednavky@martinus.cz\r\nDate: Fri, 11 Dec 2026 10:30:00 +0100\r\nSubject: Zpráva k Vaší objednávce č. 000123\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nObjednavku c. 000123 mate pripraveny v prodejne (Test / tel. 123).";
		$this->id = $this->import->import(1, $this->eml)->shipmentId;
	}


	public function testDuplicateWithoutDeadline(): void
	{
		Assert::same(DuckTracking\Model\Email\ImportOutcome::AlreadyImported, $this->import->import(1, $this->eml)->outcome, 'Repeated Martinus notice.');
		$row = $this->db->fetch('SELECT * FROM shipments WHERE id=?', $this->id);
		Assert::null($row->pickup_until);
		Assert::same('09:30:00', $row->last_notice_at->format('H:i:s'));
	}


	public function testInvoiceClosesOwnedOrder(): void
	{
		$invoice = str_replace(['Zpráva k Vaší objednávce č. 000123', 'Fri, 11 Dec'], ['Faktura, která šetří přírodu', 'Sat, 12 Dec'], $this->eml);
		Assert::exception(fn() => $this->import->import(2, $invoice), NoticeNeedsReview::class);
		Assert::same($this->id, $this->import->import(1, $invoice)->shipmentId);
		Assert::same('delivered', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $this->id));
	}
}

(new EmailImportMartinusTest)->run();
