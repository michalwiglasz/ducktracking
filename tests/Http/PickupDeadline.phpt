<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class PickupDeadlineTest extends HttpTestCase
{
	public function testHighlightReadyShipment(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$this->db->prepare("UPDATE shipments SET status='ready_for_pickup' WHERE id=?")->execute([$shipmentId]);
		[, $overview] = $this->browser->request();
		Assert::contains('bg-warning-subtle border-warning', $overview);
		Assert::notContains('bi-geo-alt-fill', $overview);
	}


	public function testDeadlineSections(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$detail = '/shipments/' . $shipmentId;

		$this->db->prepare("UPDATE shipments SET status='ready_for_pickup' WHERE id=?")->execute([$shipmentId]);
		$setDeadline = $this->db->prepare('UPDATE shipments SET pickup_until=? WHERE id=?');
		$now = new DateTimeImmutable('now', new DateTimeZone('Europe/Prague'));
		$utc = new DateTimeZone('UTC');
		foreach ([
			[$now->modify('-2 days'), 'Zmeškané', 'Lhůta pro vyzvednutí uplynula'],
			[$now->modify('tomorrow midnight'), 'K vyzvednutí', '(zítra)'],
			[$now->modify('+3 days'), 'K vyzvednutí', '(za 3 dny)'],
		] as [$deadline, $heading, $expected]) {
			$setDeadline->execute([$deadline->setTimezone($utc)->format('Y-m-d H:i:s'), $shipmentId]);
			[, $overview] = $this->browser->request();
			$doc = new DOMDocument;
			$doc->loadHTML($overview, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
			$xpath = new DOMXPath($doc);
			$cards = $xpath->query("//section[h2='$heading']//article[.//button[@data-reference='001122']]");
			Assert::count(1, $cards);
			Assert::contains($expected, $cards->item(0)->textContent);
			if ($heading === 'Zmeškané') {
				Assert::notContains('(za 3 dny)', $cards->item(0)->textContent);
				Assert::contains($expected, $this->browser->request(null, $detail)[1]);
			}
		}
	}


	public function testMissedAtExactDeadline(): void
	{
		$this->browser->login($this->accounts);
		$fields = pplShipmentFields();
		$shipmentId = $this->service->save($this->owner, null, $fields);
		$this->db->prepare("UPDATE shipments SET status='ready_for_pickup' WHERE id=?")->execute([$shipmentId]);
		$this->db->prepare('UPDATE shipments SET pickup_until=UTC_TIMESTAMP() WHERE id=?')->execute([$shipmentId]);
		$shipment = $this->shipments->owned($this->owner, $shipmentId);
		$cutoff = DateTimeImmutable::createFromInterface($shipment->pickupUntil);
		Assert::true($shipment->hasMissedPickup($cutoff));
		Assert::false($shipment->hasMissedPickup($cutoff->modify('-1 second')));
	}
}

(new PickupDeadlineTest)->run();
