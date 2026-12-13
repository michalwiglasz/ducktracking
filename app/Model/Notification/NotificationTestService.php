<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DomainException;

final class NotificationTestService
{
	public function __construct(
		private WebPushSubscriptionService $subscriptions,
		private NotificationPayloadFactory $payloads,
		private NotificationPushTransport $transport,
	) {}


	public function send(int $owner): NotificationDeliveryReport
	{
		$deadline = microtime(true) + 10;
		$ids = $this->subscriptions->idsForOwner($owner);
		$total = count($ids);
		$sent = $failed = 0;
		foreach ($ids as $index => $id) {
			try {
				$address = $this->subscriptions->getForDelivery($owner, $id);
			} catch (DomainException) {
				continue;
			}
			if ($address === null) {
				continue;
			}

			$timeLeft = $deadline - microtime(true);
			if ($timeLeft < 0.2) {
				break;
			}
			$timeout = min(3.0, $timeLeft, max(0.2, $timeLeft / ($total - $index)));
			$payload = $this->payloads->createTest($address->baseUrl);
			$result = $this->transport->send($address, $payload->toJson(), 120, $payload->tag, $timeout);
			if ($result->outcome === NotificationTransportOutcome::Accepted) {
				$sent++;
			} else {
				$failed++;
			}
		}
		return new NotificationDeliveryReport($sent, $failed, $total - $sent - $failed);
	}
}
