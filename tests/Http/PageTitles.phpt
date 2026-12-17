<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;
use Tester\DomQuery;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class PageTitlesTest extends HttpTestCase
{
	public function testLoginPageTitle(): void
	{
		$this->assertPageTitle('/login', 'Přihlášení');
	}


	/** @dataProvider appPages */
	public function testSignedInPageTitle(string $url, string $title): void
	{
		if ($url === '/settings/notifications' && !$this->container->getParameter('notificationsEnabled')) {
			$this->skip('Stránka oznámení vyžaduje zapnutou funkci.');
		}
		$this->browser->login($this->accounts);
		$this->assertPageTitle($url, $title);
	}


	protected function appPages(): array
	{
		return [
			'overview' => ['/', ''],
			'archive' => ['/shipments/archive', 'Archiv zásilek'],
			'add shipment' => ['/shipments/add', 'Přidat zásilku'],
			'import email' => ['/shipments/import', 'Importovat email'],
			'mail settings' => ['/settings/mail', 'Příjem pošty'],
			'mail history' => ['/settings/mail/history', 'Historie příjmu'],
			'tracking settings' => ['/settings/tracking', 'Sledování zásilek'],
			'notification settings' => ['/settings/notifications', 'Oznámení'],
		];
	}


	public function testShipmentDetailTitleUsesEscapedDescription(): void
	{
		$this->browser->login($this->accounts);
		$description = 'Ukázka </title> & <b>balík</b>';
		$id = $this->service->save($this->owner, null, array_replace(pplShipmentFields(), ['sender' => '', 'label' => $description]));
		$this->assertPageTitle('/shipments/' . $id, $description);
	}


	public function testShipmentEditPageTitle(): void
	{
		$this->browser->login($this->accounts);
		$id = $this->service->save($this->owner, null, pplShipmentFields());
		$this->assertPageTitle('/shipments/' . $id . '/edit', 'Upravit zásilku');
	}


	private function assertPageTitle(string $url, string $title): void
	{
		[$status, $html] = $this->browser->request(null, $url);
		Assert::same(200, $status);
		$titles = DomQuery::fromHtml($html)->find('head title');
		Assert::count(1, $titles);
		if ($title) {
			Assert::same($title . ' · DuckTracking', (string) $titles[0]);
		} else {
			Assert::same('DuckTracking', (string) $titles[0]);
		}
	}
}

(new PageTitlesTest)->run();
