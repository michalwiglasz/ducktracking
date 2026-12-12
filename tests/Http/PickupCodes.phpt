<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class PickupCodesTest extends HttpTestCase
{
	public function testMaskWithoutDecryption(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$detail = '/shipments/' . $shipmentId;
		$this->db->prepare('UPDATE shipment_pickup_credentials SET ciphertext=? WHERE shipment_id=?')->execute(['invalid-test-cipher', $shipmentId]);
		foreach (['/', $detail] as $path) {
			[$status, $masked] = $this->browser->request(null, $path);
			Assert::same(200, $status);
			Assert::contains('data-mask="******"', $masked);
		}
	}


	public function testPreserveSpaces(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$this->codes->save($this->owner, $shipmentId, '00  1234');
		[, $page] = $this->browser->request();
		Assert::contains('data-mask="**  ****"', $page);
		Assert::notContains('00  1234', $page);
	}


	public function testRequireSameOriginPost(): void
	{
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request(null, '/shipments/codes');
		Assert::same(405, $status, 'Odkrytí vyžaduje POST.');
		[$status] = $this->browser->request([], '/shipments/codes', 'same-site');
		Assert::same(403, $status, 'Odkrytí ověřuje CSRF.');
		$strictCookie = Nette\Http\Helpers::StrictCookieName;
		Assert::hasKey($strictCookie, $this->browser->cookies);
		Assert::same(200, $this->browser->request([], '/shipments/codes', null)[0]);
		unset($this->browser->cookies[$strictCookie]);
		Assert::same(403, $this->browser->request([], '/shipments/codes', null)[0], 'Bez hlavičky i záložní cookie se požadavek odmítne.');
	}


	public function testRevealOnlyActiveOwnedCodes(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$this->service->save($this->otherOwner, null, $fields);
		$id = $this->service->save($this->owner, null, shipmentFields());
		$this->service->receive($this->owner, $id);
		$this->codes->save($this->owner, $shipmentId, '00  1234');
		[, $json] = $this->browser->request([], '/shipments/codes');
		Assert::same([$shipmentId => '00  1234'], json_decode($json, true, flags: JSON_THROW_ON_ERROR), 'Jen aktivní PIN vlastníka.');
		[, $json] = $this->browser->request([], '/shipments/codes?shipmentId=' . $this->shipments->overview($this->otherOwner)[0]->id);
		Assert::same([], json_decode($json, true), 'Odkrytí cizí zásilky je prázdné.');
	}


	public function testExpiredCode(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$this->codes->save($this->owner, $shipmentId, '00  1234');
		$this->db->prepare('UPDATE shipment_pickup_credentials SET expires_at=UTC_TIMESTAMP() WHERE shipment_id=?')->execute([$shipmentId]);
		[, $json] = $this->browser->request([], '/shipments/codes');
		Assert::same([], json_decode($json, true));
		Assert::notContains('data-mask="**  ****"', $this->browser->request()[1]);
	}
}

(new PickupCodesTest)->run();
