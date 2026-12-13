<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\{NotificationPayloadFactory, NotificationPushTransport, NotificationTestService, NotificationTransportOutcome, NotificationTransportResult, WebPushAddress, WebPushSubscriptionService};
use Minishlink\WebPush\VAPID;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class NotificationTestServiceTest extends Tester\TestCase
{
	private Connection $db;
	private TestAccounts $accounts;
	private WebPushSubscriptionService $subscriptions;


	protected function setUp(): void
	{
		$container = developmentContainer();
		$this->db = $container->getByType(Connection::class);
		$this->accounts = new TestAccounts($this->db);
		$this->subscriptions = $container->getByType(WebPushSubscriptionService::class);
	}


	public function testSendsOnlyToTheOwnersDevicesWithoutAShipment(): void
	{
		$this->registerDevice($this->accounts->owner, 'https://one.example.org');
		$this->registerDevice($this->accounts->owner, 'https://two.example.org/app/');
		$this->registerDevice($this->accounts->other, 'https://other.example.org');
		$transport = new class implements NotificationPushTransport {
			public array $calls = [];

			public function send(WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult
			{
				$this->calls[] = [$address->owner, $payload];
				return new NotificationTransportResult(count($this->calls) === 1
					? NotificationTransportOutcome::TemporaryFailure
					: NotificationTransportOutcome::Accepted);
			}
		};
		$service = new NotificationTestService($this->subscriptions, new NotificationPayloadFactory, $transport);
		$report = $service->send($this->accounts->owner);

		Assert::same([$this->accounts->owner, $this->accounts->owner], array_column($transport->calls, 0));
		$notifications = array_map(static fn(array $call) => json_decode($call[1], true, flags: JSON_THROW_ON_ERROR)['notification'], $transport->calls);
		Assert::same(['Zkušební oznámení', 'Zkušební oznámení'], array_column($notifications, 'body'));
		Assert::same(['https://one.example.org/settings/notifications', 'https://two.example.org/app/settings/notifications'], array_column($notifications, 'navigate'));
		Assert::same(1, $report->sent);
		Assert::same(1, $report->failed);
		Assert::same(0, $report->skipped);
		Assert::same(0, $this->db->fetchField('SELECT COUNT(*) FROM notification_deliveries WHERE user_id=?', $this->accounts->owner));
	}


	private function registerDevice(int $owner, string $baseUrl): void
	{
		$this->subscriptions->register($owner, bin2hex(random_bytes(32)), [
			'endpoint' => 'https://web.push.apple.com/' . bin2hex(random_bytes(16)),
			'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
		], $baseUrl);
	}
}

(new NotificationTestServiceTest)->run();
