<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class NotificationSettingsHttpTest extends HttpTestCase
{
	public function testLoginReturnsToTheRequestedShipmentDetail(): void
	{
		$id = $this->service->save($this->owner, null, shipmentFields());
		[$status] = $this->browser->request(null, "/shipments/$id");
		Assert::same(302, $status);
		$loginUrl = $this->locationPath();
		Assert::same('/login', $loginUrl['path']);

		[$status] = $this->browser->request([
			'_do' => 'login-submit',
			'username' => $this->accounts->username,
			'password' => $this->accounts->password,
			'submit' => 'Přihlásit',
		], $loginUrl['url']);
		Assert::same(303, $status);
		$detailUrl = $this->locationPath()['url'];

		[$status, $page] = $this->browser->request(null, $detailUrl);
		Assert::same(200, $status);
		Assert::contains('První objednávka', $page);
	}


	public function testLoginDoesNotRestoreAnotherOwnersShipment(): void
	{
		$id = $this->service->save($this->otherOwner, null, array_replace(shipmentFields(), ['label' => 'Cizí soukromá zásilka']));
		[$status] = $this->browser->request(null, "/shipments/$id");
		Assert::same(302, $status);
		$this->browser->login($this->accounts);

		[$status, $page] = $this->browser->request();
		Assert::same(200, $status);
		Assert::notContains('Cizí soukromá zásilka', $page);
	}


	public function testSettingsPageRequiresLogin(): void
	{
		[$status] = $this->browser->request(null, '/settings/notifications');

		Assert::same(302, $status);
	}


	public function testSettingsPageReflectsTheServerConfiguration(): void
	{
		$this->browser->login($this->accounts);
		[$status, $page] = $this->browser->request(null, '/settings/notifications');

		if ($this->container->getParameter('notificationsEnabled')) {
			Assert::same(200, $status);
			Assert::contains('Oznámení', $page);
			Assert::contains('Co chceš dostávat', $page);
			Assert::contains('web-push-connect', $page);
			Assert::contains('Příjem pošty', $page);
		} else {
			Assert::same(302, $status);
			Assert::same('/settings/mail', $this->locationPath()['path']);
		}
	}


	public function testRegistrationCannotBeTriggeredWithGet(): void
	{
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request(null, '/settings/notifications/register');

		Assert::same(405, $status);
	}


	public function testRegistrationIsDisabledWithoutServerConfiguration(): void
	{
		$this->browser->login($this->accounts);
		if (!$this->container->getParameter('notificationsEnabled')) {
			[$status] = $this->browser->requestJson([], '/settings/notifications/register');
			Assert::same(503, $status);
			return;
		}

		[$status] = $this->browser->requestJson([], '/settings/notifications/register');
		Assert::same(403, $status);
	}


	public function testLogoutRemainsPostOnly(): void
	{
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request(null, '/logout');

		Assert::same(405, $status);
	}


	private function locationPath(): array
	{
		foreach ($this->browser->responseHeaders as $header) {
			if (str_starts_with($header, 'Location: ')) {
				$location = parse_url(substr($header, strlen('Location: ')));
				$url = $location['path'] ?? '/';
				if (isset($location['query'])) {
					$url .= '?' . $location['query'];
				}
				return ['path' => $location['path'] ?? '/', 'url' => $url];
			}
		}

		Assert::fail('Přesměrování neobsahovalo cílovou adresu.');
	}


}

(new NotificationSettingsHttpTest)->run();
