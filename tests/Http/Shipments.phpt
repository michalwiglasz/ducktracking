<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class ShipmentsTest extends HttpTestCase
{
	public function testLoginAndLogout(): void
	{
		[$status, $page] = $this->browser->request(null, '/login');
		Assert::notContains('name="csrf"', $page, 'Přihlášení nevyžaduje token.');
		[$status] = $this->browser->request(['_do' => 'login-submit'], '/login', 'cross-site');
		Assert::same(403, $status, 'CSRF neodmítnuto: ' . $status);
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request([], '/logout');
		Assert::same(303, $status, 'Odhlášení přes presenter.');
		[$status, $page] = $this->browser->request();
		Assert::notContains('Moje zásilky', $page);
		Assert::same(302, $status);
	}


	public function testOverview(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$id = $this->service->save($this->owner, null, $fields);
		$this->service->receive($this->owner, $id);
		[, $page] = $this->browser->request();
		Assert::contains('Moje zásilky', $page);
		Assert::contains('data-reference="TEST-01"', $page);
		Assert::contains('pull-refresh.js', $page);
		Assert::contains('id="pull-refresh"', $page);
		Assert::contains('theme.js', $page);
		Assert::notContains('id="frm-shipment"', $page, 'Formulář patří na samostatnou stránku.');
		Assert::contains('/email-import.js', $page);
	}


	public function testImportForm(): void
	{
		$this->browser->login($this->accounts);
		[$status, $importPage] = $this->browser->request(null, '/shipments/import');
		Assert::same(200, $status);
		Assert::contains('multipart/form-data', $importPage);
		Assert::contains('type="file"', $importPage);
	}


	public function testAddForm(): void
	{
		$this->browser->login($this->accounts);
		[$status, $addPage] = $this->browser->request(null, '/shipments/add');
		Assert::notContains('pull-refresh.js', $addPage);
		Assert::contains('theme.js', $addPage);
		foreach (['form-label', 'form-select', 'form-control', 'btn btn-primary'] as $class) {
			Assert::contains($class, $addPage, 'Bootstrap vykreslení formuláře: ' . $class);
		}
		Assert::same(200, $status);
		Assert::contains('Číslo zásilky nebo objednávky', $addPage);
		Assert::contains('name="reference"', $addPage);
		Assert::notContains('name="tracking_number"', $addPage);
		Assert::notContains('name="order_reference"', $addPage);
	}


	public function testCreateShipment(): void
	{
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request([
			'_do' => 'shipment-submit', 'submit' => 'Přidat zásilku', 'carrier' => 'ppl',
			'reference' => '00 1122', 'pin' => '001234', 'label' => 'Balík z formuláře',
		], '/shipments/add');
		Assert::same(303, $status, 'Vložení přes web selhalo.');
		$shipment = $this->shipments->overview($this->owner)[0];
		Assert::same('001122', $shipment->trackingNumber);
		Assert::null($shipment->orderReference);
		[, $page] = $this->browser->request();
		Assert::contains('data-bs-toggle="dropdown"', $page);
		Assert::notContains('001234', $page);
		Assert::contains('data-mask="******"', $page);
		Assert::contains('data-bs-toggle="modal"', $page);
	}


	public function testTrackingAndDetails(): void
	{
		$this->browser->login($this->accounts);
		$active = $this->shipments->owned($this->owner, $this->service->save($this->owner, null, pplShipmentFields()));
		$this->db->prepare("UPDATE shipments SET pickup_name='Testovací box', pickup_address='Ukázková 12', estimated_delivery_at='2026-01-02 12:00:00' WHERE id=?")->execute([$active->id]);
		[, $page] = $this->browser->request();
		Assert::contains('Testovací box, Ukázková 12', $page, 'Místo doručení na kartě zásilky.');
		Assert::notContains('Odhad doručení:', $page, 'Termíny zůstávají na detailu.');
		$detail = '/shipments/' . $active->id;
		$trackingLink = 'href="https://www.ppl.cz/vyhledat-zasilku?shipmentId=001122" target="_blank"';
		Assert::contains($detail, $page);
		Assert::contains('data-reference="001122"', $page);
		Assert::contains('Alza', $page);
		Assert::contains($trackingLink, $page);
		[$status, $page] = $this->browser->request(null, $detail);
		Assert::contains($trackingLink, $page, 'Sledování z detailu se otevře v nové kartě.');
		Assert::same(200, $status);
		Assert::contains('Historie zásilky', $page);
		Assert::contains('Ručně', $page);
		Assert::contains('2. 1. 2026 13:00', $page);
		$edit = $detail . '/edit';
		$receive = $detail . '/receive';
		$reveal = $detail . '/code';
		Assert::contains($edit, $page);
		Assert::contains($receive, $page);
		Assert::contains('/shipments/codes', $page);
		Assert::notContains('001234', $page);
		[, $codePage] = $this->browser->request(null, $reveal);
		Assert::notContains('001234', $codePage, 'Přímé otevření stránky nezveřejní PIN.');
		[$status] = $this->browser->request(null, $receive);
		Assert::same(405, $status, 'Převzetí přes GET musí být odmítnuto.');
	}


	public function testForeignShipment(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$this->service->save($this->otherOwner, null, $fields);
		$foreign = '/shipments/' . $this->shipments->overview($this->otherOwner)[0]->id;
		foreach ([$foreign, $foreign . '/edit', $foreign . '/code'] as $url) {
			[$status] = $this->browser->request(null, $url);
			Assert::same(404, $status, 'Izolace vlastníka na stránce ' . $url);
		}
		[$status] = $this->browser->request(['_do' => 'shipment-submit', 'carrier' => 'alza', 'reference' => '000042'], $foreign . '/edit');
		Assert::same(404, $status);
	}


	public function testEditShipment(): void
	{
		$this->browser->login($this->accounts);
		$active = $this->shipments->owned($this->owner, $this->service->save($this->owner, null, pplShipmentFields()));
		$detail = '/shipments/' . $active->id;
		$edit = $detail . '/edit';
		[, $page] = $this->browser->request(null, $edit);
		Assert::contains('value="001122"', $page, 'Předvyplnění úpravy zásilky.');
		[$status] = $this->browser->request([
			'_do' => 'shipment-submit', 'carrier' => 'ppl', 'reference' => '001122', 'label' => 'Upraveno z formuláře',
		], $edit);
		Assert::same(303, $status);
		Assert::same('Upraveno z formuláře', $this->shipments->owned($this->owner, $active->id)->label);
	}


	public function testStorePickupSavesOrderNumber(): void
	{
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request(['_do' => 'shipment-submit', 'carrier' => 'datart', 'reference' => '000042'], '/shipments/add');
		Assert::same(303, $status);
		$shipment = $this->shipments->overview($this->owner)[0];
		Assert::same('000042', $shipment->orderReference);
		Assert::null($shipment->trackingNumber);
	}


	public function testDuplicateOrderNumber(): void
	{
		$this->browser->login($this->accounts);
		$this->service->save($this->owner, null, array_replace(shipmentFields(), ['order_reference' => '000042']));
		[$status, $page] = $this->browser->request(['_do' => 'shipment-submit', 'carrier' => 'alza', 'reference' => '000042'], '/shipments/add');
		Assert::same(200, $status);
		Assert::contains('Tuto objednávku již evidujete.', $page);
		Assert::count(1, $this->shipments->overview($this->owner));
	}


	public function testEditKeepsSecondaryReference(): void
	{
		$this->browser->login($this->accounts);
		$id = $this->service->save($this->owner, null, array_replace(shipmentFields(), ['tracking_number' => 'TEST-PARCEL', 'order_reference' => '000042']));
		$edit = '/shipments/' . $id . '/edit';
		[, $page] = $this->browser->request(null, $edit);
		Assert::contains('value="000042"', $page);
		[$status] = $this->browser->request(['_do' => 'shipment-submit', 'carrier' => 'alza', 'reference' => '000043'], $edit);
		Assert::same(303, $status);
		$shipment = $this->shipments->owned($this->owner, $id);
		Assert::same('000043', $shipment->orderReference);
		Assert::same('TEST-PARCEL', $shipment->trackingNumber);
	}
}

(new ShipmentsTest)->run();
