<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\{EmailImport, ImportOutcome, NoticeNeedsReview};
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/email.php';
require __DIR__ . '/../Support/store-pickups.php';

final class StorePickupImportTest extends Tester\TestCase
{
	private EmailImport $import;
	private Connection $db;

	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);
	}

	/** @dataProvider pickupNotices */
	public function testMatchAndDeduplicatePickup(string $confirmation, string $ready): void
	{
		$id = $this->import->import(1, $confirmation)->shipmentId;
		Assert::same($id, $this->import->import(1, $ready)->shipmentId);
		Assert::same('ready_for_pickup', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $id));
		Assert::same(ImportOutcome::AlreadyImported, $this->import->import(1, $ready)->outcome);
		Assert::same(2, $this->db->fetchField('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?', $id));
	}

	public function testLuxorInvoiceClosesExistingOrder(): void
	{
		Assert::exception(fn() => $this->import->import(2, luxorInvoiceEmail()), NoticeNeedsReview::class);
		$id = $this->import->import(1, luxorPickupEmail(ready: true))->shipmentId;
		Assert::same($id, $this->import->import(1, luxorInvoiceEmail())->shipmentId);
		Assert::same('delivered', $this->db->fetchField('SELECT status FROM shipments WHERE id=?', $id));
	}

	protected function pickupNotices(): array
	{
		return [
			'luxor' => [luxorPickupEmail(), luxorPickupEmail(ready: true)],
			'penerini' => [peneriniPickupEmail(), peneriniPickupEmail(ready: true)],
		];
	}
}

(new StorePickupImportTest)->run();
