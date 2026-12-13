<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Throwable;

final class MinishlinkWebPushTransport implements NotificationPushTransport
{
	public function __construct(
		private WebPushAccessor $webPush,
		private WebPushRequestTimeout $requestTimeout,
	) {}


	public function send(#[\SensitiveParameter] WebPushAddress $address, string $payload, int $ttl, string $topic, float $timeout): NotificationTransportResult
	{
		try {
			$subscription = new Subscription($address->endpoint, $address->p256dh, $address->auth, ContentEncoding::aes128gcm);
			$report = $this->requestTimeout->run($timeout, fn() => $this->webPush->get()->sendOneNotification(
				$subscription,
				$payload,
				options: ['TTL' => $ttl, 'topic' => $topic],
			));
			$response = $report->getResponse();
			if ($report->isSuccess()) {
				return new NotificationTransportResult(NotificationTransportOutcome::Accepted);
			}
			if ($report->isSubscriptionExpired()) {
				return new NotificationTransportResult(NotificationTransportOutcome::ExpiredSubscription);
			}
			$status = $response?->getStatusCode();
			if ($status === 429 || ($status !== null && $status >= 500) || $status === null) {
				return new NotificationTransportResult(NotificationTransportOutcome::TemporaryFailure,
					$this->retryAfter($response?->getHeaderLine('Retry-After')));
			}
			return new NotificationTransportResult(NotificationTransportOutcome::PermanentFailure);
		} catch (Throwable) {
			return new NotificationTransportResult(NotificationTransportOutcome::TemporaryFailure);
		}
	}


	private function retryAfter(?string $header): ?int
	{
		if ($header === null || $header === '') {
			return null;
		}
		if (ctype_digit($header)) {
			return min((int) $header, 86400);
		}
		$timestamp = strtotime($header);
		return $timestamp === false ? null : max(0, min($timestamp - time(), 86400));
	}
}
