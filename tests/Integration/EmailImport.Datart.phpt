<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\{EmailImport, ImportOutcome, NoticeNeedsReview};
use DuckTracking\Model\Shipment\{PickupCredentialService, ShipmentRepository, ShipmentService};
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';
require __DIR__ . '/../Support/email.php';
require __DIR__ . '/../Support/datart.php';

final class DatartImportTest extends Tester\TestCase
{
	private EmailImport $import;
	private Connection $db;
	private ShipmentRepository $shipments;
	private ShipmentService $service;
	private PickupCredentialService $codes;

	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = temporaryDatabase($container);
		$this->import = $container->getByType(EmailImport::class);
		$this->shipments = $container->getByType(ShipmentRepository::class);
		$this->service = $container->getByType(ShipmentService::class);
		$this->codes = $container->getByType(PickupCredentialService::class);
	}

	public function testPickupLifecycle(): void
	{
		$id = $this->import->import(1, datartEmail('confirmation'))->shipmentId;
		foreach (['payment' => 'preparing', 'transit' => 'in_transit', 'ready' => 'ready_for_pickup', 'invoice' => 'delivered'] as $kind => $status) {
			$result = $this->import->import(1, datartEmail($kind));
			Assert::same($id, $result->shipmentId, $kind);
			Assert::same($status, $this->shipments->owned(1, $id)->status->value, $kind);
		}
		Assert::same(ImportOutcome::AlreadyImported, $this->import->import(1, datartEmail('invoice'))->outcome);
		Assert::same(5, $this->db->fetchField('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?', $id));
	}

	public function testCancellationClosesExistingPickup(): void
	{
		$id = $this->import->import(1, str_replace('6.1.2027', '6.1.2099', datartEmail('ready')))->shipmentId;
		Assert::same('****', $this->shipments->owned(1, $id)->codeMask);
		Assert::same($id, $this->import->import(1, datartEmail('cancellation'))->shipmentId);
		Assert::same('cancelled', $this->shipments->owned(1, $id)->status->value);
		Assert::null($this->shipments->owned(1, $id)->codeMask);
		Assert::same([], $this->codes->activeForOwner(1));
		Assert::exception(fn() => $this->service->receive(1, $id), DomainException::class, 'Stornovanou zásilku nelze potvrdit jako převzatou.');
		$this->import->import(1, str_replace('Mon, 4 Jan', 'Wed, 6 Jan', datartEmail('invoice')));
		Assert::same('cancelled', $this->shipments->owned(1, $id)->status->value);
		$this->db->query('UPDATE shipments SET status_at=UTC_TIMESTAMP() - INTERVAL 4 DAY WHERE id=?', $id);
		Assert::notContains($id, array_column($this->shipments->overview(1), 'id'));
		Assert::contains($id, array_column($this->shipments->archive(1), 'id'));
	}

	public function testClosingEmailCannotCreatePickup(): void
	{
		$this->import->import(1, datartEmail('ready'));
		Assert::exception(fn() => $this->import->import(2, datartEmail('invoice')), NoticeNeedsReview::class);
		Assert::exception(fn() => $this->import->import(2, datartEmail('cancellation')), NoticeNeedsReview::class);
	}

	public function testReimportFillsMissingLabelWithoutAddingAnotherEvent(): void
	{
		$eml = str_replace(
			['text/plain', 'skladem 2 ks'],
			['text/html', 'skladem <!-Skladem REZ--> 2 ks'],
			datartEmail('confirmation'),
		);
		$id = $this->import->import(1, $eml)->shipmentId;
		$this->db->query('UPDATE shipments SET label = NULL WHERE id = ?', $id);

		$result = $this->import->import(1, $eml);
		Assert::same(ImportOutcome::Updated, $result->outcome);
		Assert::same($id, $result->shipmentId);
		Assert::same('Nabíječka (+ 1 další)', $this->shipments->owned(1, $id)->label);
		Assert::same(1, $this->db->fetchField('SELECT COUNT(*) FROM shipment_events WHERE shipment_id=?', $id));
	}
}

(new DatartImportTest)->run();
