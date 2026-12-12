<?php
declare(strict_types=1);

use DuckTracking\Model\Notification\{NotificationDeliveryRepository, NotificationDeliveryService, NotificationPayloadFactory, NotificationPreferenceService, NotificationPushTransport, NotificationTransportResult, WebPushAddress, WebPushSubscriptionService};
use DuckTracking\Model\Shipment\ShipmentRepository;
use Minishlink\WebPush\VAPID;
use Nette\DI\Container;
use Tester\Assert;

function notificationsWithTestDevice(Container $container, int $owner): NotificationDeliveryService
{
	$preferences = $container->getByType(NotificationPreferenceService::class);
	$subscriptions = $container->getByType(WebPushSubscriptionService::class);
	$preferences->save($owner, true, true);
	$subscriptions->register($owner, bin2hex(random_bytes(32)), [
		'endpoint' => 'https://fcm.googleapis.com/fcm/send/' . bin2hex(random_bytes(16)),
		'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => 'AAAAAAAAAAAAAAAAAAAAAA'],
	]);
	$transport = new class implements NotificationPushTransport {
		public function send(WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult
		{
			Assert::fail('A transaction must never send a push notification.');
		}
	};
	return new NotificationDeliveryService(
		$container->getByType(NotificationDeliveryRepository::class),
		$subscriptions,
		$preferences,
		$container->getByType(ShipmentRepository::class),
		$transport,
		new NotificationPayloadFactory('https://duck.example.org'),
		enabled: true,
	);
}
