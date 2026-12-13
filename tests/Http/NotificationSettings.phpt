<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\WebPushSubscriptionService;
use Minishlink\WebPush\VAPID;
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
			Assert::contains('Poslat zkušební oznámení na všechna zařízení', $page);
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


	public function testSendingATestNotificationRequiresLoginAndSameOriginPost(): void
	{
		$url = '/settings/notifications/test';
		Assert::same(303, $this->browser->request([], $url)[0]);
		Assert::same('/login', $this->locationPath()['path']);

		$this->browser->login($this->accounts);
		Assert::same(405, $this->browser->request(null, $url)[0]);
		Assert::same(403, $this->browser->request([], $url, 'cross-site')[0]);
		[$status] = $this->browser->request([], $url);
		if (!$this->container->getParameter('notificationsEnabled')) {
			Assert::same(503, $status);
			return;
		}
		Assert::same(303, $status);
		[, $page] = $this->browser->request(null, $this->locationPath()['url']);
		Assert::contains('K účtu zatím není připojené žádné zařízení.', $page);
	}


	public function testRegistrationOnLoopbackFollowsServerConfiguration(): void
	{
		$this->browser->login($this->accounts);
		if (!$this->container->getParameter('notificationsEnabled')) {
			[$status] = $this->browser->requestJson([], '/settings/notifications/register');
			Assert::same(503, $status);
			return;
		}

		[$status, $response] = $this->browser->requestJson(
			$this->subscription(),
			'/settings/notifications/register',
			origin: 'http://127.0.0.1:8083',
			host: '127.0.0.1:8083',
		);
		Assert::same(200, $status);
		Assert::same(['registered' => true], json_decode($response, true, flags: JSON_THROW_ON_ERROR));
		Assert::match('%A%Set-Cookie: dt_push_browser=%a%; HttpOnly; SameSite=Strict%A%', implode("\n", $this->browser->responseHeaders));

		$subscriptions = $this->container->getByType(WebPushSubscriptionService::class);
		$ids = $subscriptions->idsForOwner($this->owner);
		Assert::count(1, $ids);
		Assert::same('http://127.0.0.1:8083/', $subscriptions->getForDelivery($this->owner, $ids[0])?->baseUrl);
	}


	public function testRegistrationRejectsNonLoopbackHttpAndForeignOrigin(): void
	{
		if (!$this->container->getParameter('notificationsEnabled')) {
			$this->skip('Registrace se ověřuje se zapnutými oznámeními.');
		}
		$this->browser->login($this->accounts);
		$url = '/settings/notifications/register';
		$payload = $this->subscription();
		Assert::same(403, $this->browser->requestJson($payload, $url, origin: 'http://elsewhere.example')[0]);
		Assert::same(403, $this->browser->requestJson($payload, $url, origin: 'http://duck.example', host: 'duck.example')[0]);
		Assert::same([], $this->container->getByType(WebPushSubscriptionService::class)->idsForOwner($this->owner));
	}


	public function testLogoutRemainsPostOnly(): void
	{
		$this->browser->login($this->accounts);
		[$status] = $this->browser->request(null, '/logout');

		Assert::same(405, $status);
	}


	private function subscription(): array
	{
		return [
			'endpoint' => 'https://web.push.apple.com/' . bin2hex(random_bytes(16)),
			'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
		];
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
