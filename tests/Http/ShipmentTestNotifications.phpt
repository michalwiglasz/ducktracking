<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\NotificationKind;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class ShipmentTestNotificationsHttpTest extends HttpTestCase
{
	public function testMenuOffersSupportedTypesOnlyWhenNotificationsAreEnabled(): void
	{
		$this->browser->login($this->accounts);
		$id = $this->service->save($this->owner, null, shipmentFields());
		foreach (['/', '/shipments/' . $id] as $url) {
			[$status, $page] = $this->browser->request(null, $url);
			Assert::same(200, $status);
			if ($this->container->getParameter('notificationsEnabled')) {
				Assert::contains('action="/shipments/' . $id . '/test-notification" method="post"', $page);
				foreach (NotificationKind::cases() as $kind) {
					Assert::contains('name="kind" value="' . $kind->value . '"', $page);
				}
			} else {
				Assert::notContains('Zkušební oznámení', $page);
			}
		}
	}

	public function testActionRequiresLoginSameOriginPostSupportedKindAndOwnership(): void
	{
		$id = $this->service->save($this->owner, null, shipmentFields());
		$url = "/shipments/$id/test-notification";
		$data = ['kind' => NotificationKind::NewShipment->value];
		Assert::same(303, $this->browser->request($data, $url)[0]);
		Assert::contains('Location: http://127.0.0.1/login', $this->browser->responseHeaders);

		$this->browser->login($this->accounts);
		if (!$this->container->getParameter('notificationsEnabled')) {
			Assert::same(404, $this->browser->request($data, $url)[0]);
			return;
		}
		$foreign = $this->service->save($this->otherOwner, null, shipmentFields());
		Assert::same(405, $this->browser->request(null, $url)[0]);
		Assert::same(403, $this->browser->request($data, $url, 'cross-site')[0]);
		Assert::same(400, $this->browser->request(['kind' => 'typo'], $url)[0]);
		Assert::same(404, $this->browser->request($data, "/shipments/$foreign/test-notification")[0]);
		Assert::same(303, $this->browser->request($data, $url)[0]);
		Assert::contains('Location: http://127.0.0.1/shipments/' . $id . '?', implode("\n", $this->browser->responseHeaders));
	}
}

(new ShipmentTestNotificationsHttpTest)->run();
