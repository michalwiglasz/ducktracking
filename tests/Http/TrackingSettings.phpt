<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Tracking\ShipmentTrackingCheckRepository;
use Tester\{Assert, DomQuery};

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class TrackingSettingsTest extends HttpTestCase
{
	private const Url = '/settings/tracking';


	public function testOverviewShowsOwnShipmentsWithResultsAndActions(): void
	{
		$id = $this->createShipment($this->owner, 'Moje sledovaná zásilka');
		$this->createShipment($this->otherOwner, 'Cizí sledovaná zásilka');
		$this->connection->query('UPDATE shipment_tracking_checks SET last_attempt_at=?, next_check_at=?, last_error=? WHERE shipment_id=?',
			'2026-12-17 16:10:00', '2026-12-17 20:10:00', 'unmapped', $id);
		$this->browser->login($this->accounts);

		[$status, $html] = $this->browser->request(null, self::Url);
		Assert::same(200, $status);
		Assert::contains('Moje sledovaná zásilka', $html);
		Assert::notContains('Cizí sledovaná zásilka', $html);
		Assert::contains('17. 12. 2026 17:10', $html);
		Assert::contains('17. 12. 2026 21:10', $html);
		Assert::contains('unmapped', $html);
		$page = DomQuery::fromHtml($html);
		Assert::count(1, $page->find('a[href="/settings/tracking"][aria-current="page"]'));
		[$menu] = $page->find('.dropdown-menu');
		Assert::count(1, $menu->find("a[href='/shipments/$id']"));
		[$external] = $menu->find('a[target="_blank"]');
		Assert::same('https://www.ppl.cz/vyhledat-zasilku?shipmentId=001122', (string) $external['href']);
		[$form] = $menu->find('form[method="post"]');
		Assert::same($this->checkUrl($id), parse_url((string) $form['action'], PHP_URL_PATH));
		Assert::count(1, $form->find('button[type="submit"]'));
	}


	public function testCheckRejectsForeignShipmentAndCrossSitePost(): void
	{
		$id = $this->createShipment($this->owner, 'Moje zásilka');
		$otherId = $this->createShipment($this->otherOwner, 'Cizí zásilka');
		$this->browser->login($this->accounts);
		Assert::same(404, $this->browser->request([], $this->checkUrl($otherId))[0]);
		Assert::same(403, $this->browser->request([], $this->checkUrl($id), 'cross-site')[0]);
		Assert::same(405, $this->browser->request(null, $this->checkUrl($id))[0]);
	}


	public function testCheckRespectsTheCronLock(): void
	{
		$id = $this->createShipment($this->owner, 'Moje zásilka');
		$this->browser->login($this->accounts);
		$checks = $this->container->getByType(ShipmentTrackingCheckRepository::class);
		Assert::true($checks->acquire());
		try {
			Assert::same(303, $this->browser->request([], $this->checkUrl($id))[0]);
			$headers = implode("\n", $this->browser->responseHeaders);
			[, $page] = $this->browser->request(null, $this->flashLocation($headers));
			Assert::contains('Právě probíhá jiná kontrola zásilek.', $page);
		} finally {
			$checks->release();
		}
	}


	public function testClosedShipmentDoesNotOfferAnotherCheck(): void
	{
		$id = $this->createShipment($this->owner, 'Uzavřená zásilka');
		$this->service->receive($this->owner, $id);
		$this->browser->login($this->accounts);
		[$status, $html] = $this->browser->request(null, self::Url);
		Assert::same(200, $status);
		Assert::contains('Uzavřená zásilka', $html);
		Assert::count(1, DomQuery::fromHtml($html)->find('.dropdown-menu button[disabled]'));
		Assert::same(404, $this->browser->request([], $this->checkUrl($id))[0]);
	}


	private function createShipment(int $owner, string $sender): int
	{
		return $this->service->save($owner, null, array_replace(pplShipmentFields(), ['sender' => $sender, 'label' => '']));
	}

	private function checkUrl(int $id): string
	{
		return self::Url . "/$id/check";
	}

	private function flashLocation(string $headers): string
	{
		$location = Nette\Utils\Strings::match($headers, '/^Location: ([^\r\n]+)/m')[1];
		$parts = parse_url($location);
		return $parts['path'] . (isset($parts['query']) ? '?' . $parts['query'] : '');
	}
}

(new TrackingSettingsTest)->run();
