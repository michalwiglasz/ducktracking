<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class ShipmentArchiveTest extends HttpTestCase
{
	public function testArchiveBoundary(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$detail = '/shipments/' . $shipmentId;
		$receive = $detail . '/receive';
		[$status] = $this->browser->request([], $receive);
		Assert::same(303, $status);
		Assert::same('delivered', $this->shipments->owned($this->owner, $shipmentId)->status->value);
		// Freeze MariaDB time on this connection to exercise the exact 72-hour boundary.
		$this->db->exec('SET timestamp = UNIX_TIMESTAMP()');
		$age = $this->db->prepare('UPDATE shipments SET status_at=UTC_TIMESTAMP() - INTERVAL 3 DAY WHERE id=?');
		$age->execute([$shipmentId]);
		Assert::contains($shipmentId, array_column($this->shipments->overview($this->owner), 'id'), 'Přesně 72 hodin patří do přehledu.');
		$this->db->prepare('UPDATE shipments SET status_at=status_at - INTERVAL 1 SECOND WHERE id=?')->execute([$shipmentId]);
		Assert::notContains($shipmentId, array_column($this->shipments->overview($this->owner), 'id'), 'Archivovaná zásilka v přehledu.');
		Assert::notContains($shipmentId, array_column($this->shipments->archive($this->otherOwner), 'id'), 'Archiv cizího účtu.');
		[$archiveStatus, $archivePage] = $this->browser->request(null, '/shipments/archive');
		Assert::same(200, $archiveStatus);
		Assert::contains($detail . '/undo', $archivePage);
		$this->db->exec('SET timestamp = DEFAULT');
	}


	public function testUndoReceipt(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$detail = '/shipments/' . $shipmentId;
		$receive = $detail . '/receive';
		[$status] = $this->browser->request([], $receive);
		Assert::same(303, $status);
		Assert::same('delivered', $this->shipments->owned($this->owner, $shipmentId)->status->value);
		$undo = $detail . '/undo';
		[, $page] = $this->browser->request();
		Assert::contains($undo, $page);
		Assert::notContains('001234', $page);
		Assert::exception(fn() => $this->service->undoReceipt($this->otherOwner, $shipmentId), DomainException::class);
		[$status] = $this->browser->request([], $undo);
		Assert::same(303, $status);
		Assert::same('registered', $this->shipments->owned($this->owner, $shipmentId)->status->value);
		Assert::same('001234', $this->codes->reveal($this->owner, $shipmentId));
		$this->service->undoReceipt($this->owner, $shipmentId);
		$this->service->receive($this->owner, $shipmentId);
		Assert::count(4, $this->events->history($this->owner, $shipmentId), 'Historie opakovaného potvrzení.');
	}
}

(new ShipmentArchiveTest)->run();
