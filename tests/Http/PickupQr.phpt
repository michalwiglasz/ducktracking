<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class PickupQrTest extends HttpTestCase
{
	public function testModalAndCarrierLogo(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$detail = '/shipments/' . $this->service->save($this->owner, null, $fields);
		$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
		$qrId = $this->service->save($this->owner, null, $qrFields);
		$qrDetail = '/shipments/' . $qrId;
		foreach (['/', $qrDetail] as $path) {
			[, $html] = $this->browser->request(null, $path);
			Assert::same(1, substr_count($html, 'id="shipment-modal"'));
			Assert::same(1, substr_count($html, 'data-action="qr"'));
			Assert::notContains('00  1234', $html);
			$document = new DOMDocument;
			$document->loadHTML($html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
			$xpath = new DOMXPath($document);
			$buttons = $xpath->query('//button[@data-bs-target="#shipment-modal" and @data-reference="QR-TEST"]');
			Assert::count(3, $buttons, 'QR, převzetí i smazání předávají číslo vybrané zásilky.');
			$logo = $xpath->evaluate('string(//article[.//button[@data-reference="QR-TEST"]]//img/@src)');
			Assert::same('/carriers/zasilkovna.svg', parse_url($logo, PHP_URL_PATH));
			Assert::match('~[?&]v=\d+~', $logo);
			foreach ($buttons as $button) {
				Assert::same($this->shipments->owned($this->owner, $qrId)->getDescription(), $button->getAttribute('data-description'));
				Assert::same($logo, $button->getAttribute('data-carrier-icon'));
			}
		}
	}


	public function testRequireSameOriginPost(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
		$qrId = $this->service->save($this->owner, null, $qrFields);
		$qrDetail = '/shipments/' . $qrId;
		$qrUrl = $qrDetail . '/pickup-qr';
		Assert::same(405, $this->browser->request(null, $qrUrl)[0], 'QR vyžaduje POST.');
		Assert::same(403, $this->browser->request([], $qrUrl, 'cross-site')[0], 'QR vyžaduje CSRF.');
	}


	public function testUnsupportedOrForeignShipment(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$detail = '/shipments/' . $this->service->save($this->owner, null, $fields);
		$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
		$foreignQr = $this->service->save($this->otherOwner, null, $qrFields);
		foreach (['/shipments/' . $foreignQr . '/pickup-qr', $detail . '/pickup-qr'] as $url) {
			Assert::same(404, $this->browser->request([], $url)[0], 'QR jen pro vlastníka a podporovaného dopravce.');
		}
	}


	public function testQrAndReadableCode(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
		$qrId = $this->service->save($this->owner, null, $qrFields);
		$qrDetail = '/shipments/' . $qrId;
		$qrUrl = $qrDetail . '/pickup-qr';
		[$status, $body] = $this->browser->request([], $qrUrl);
		$qr = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
		Assert::same(200, $status);
		Assert::same('00  1234', $qr['code']);
		Assert::contains('<svg', $qr['image']);
		$renderer = new DuckTracking\Presentation\Accessory\QrRenderer();
		$expectedSvg = $renderer->render('00  1234', DuckTracking\Presentation\Accessory\QrErrorCorrectionLevel::M);
		Assert::same($expectedSvg, $qr['image'], 'QR odpovídá obsahu a korekci M podle předlohy.');
	}


	public function testCollectedShipment(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$qrFields = array_replace($fields, ['carrier' => 'zasilkovna', 'tracking_number' => 'QR-TEST', 'tracking_url' => '', 'pin' => '00  1234']);
		$qrId = $this->service->save($this->owner, null, $qrFields);
		$qrDetail = '/shipments/' . $qrId;
		$qrUrl = $qrDetail . '/pickup-qr';
		$this->service->receive($this->owner, $qrId);
		Assert::same(404, $this->browser->request([], $qrUrl)[0]);
		Assert::notContains('data-action="qr"', $this->browser->request(null, $qrDetail)[1]);
	}


	public function testLuxorQrUsesOrderNumberAndRequiresActivePickup(): void
	{
		$this->browser->login($this->accounts);
		$id = $this->service->save($this->owner, null, array_replace(shipmentFields(), [
			'carrier' => 'luxor', 'order_reference' => '000042', 'tracking_url' => '', 'pin' => '',
		]));
		$url = '/shipments/' . $id . '/pickup-qr';
		Assert::same(404, $this->browser->request([], $url)[0]);
		$this->db->prepare("UPDATE shipments SET status='ready_for_pickup' WHERE id=?")->execute([$id]);

		[$status, $body] = $this->browser->request([], $url);
		Assert::same(200, $status);
		$qr = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
		Assert::same('000042', $qr['code']);
		Assert::same((new DuckTracking\Presentation\Accessory\QrRenderer)->render('000042'), $qr['image']);
		$this->db->prepare('UPDATE shipments SET pickup_until=UTC_TIMESTAMP() - INTERVAL 1 DAY WHERE id=?')->execute([$id]);
		Assert::same(404, $this->browser->request([], $url)[0]);
	}
}

(new PickupQrTest)->run();
