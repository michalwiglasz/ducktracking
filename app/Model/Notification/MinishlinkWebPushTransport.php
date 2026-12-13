<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Minishlink\WebPush\ContentEncoding;
use Minishlink\WebPush\Subscription;
use Psr\Log\LoggerInterface;
use Throwable;

final class MinishlinkWebPushTransport implements NotificationPushTransport
{
	public function __construct(
		private WebPushAccessor $webPush,
		private WebPushRequestTimeout $requestTimeout,
		private LoggerInterface $logger,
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
			$status = $response?->getStatusCode();
			$this->logger->warning($status === null
				? 'Web Push request failed before receiving an HTTP response.'
				: sprintf('Web Push service rejected a request (HTTP %d).', $status));
			if ($report->isSubscriptionExpired()) {
				return new NotificationTransportResult(NotificationTransportOutcome::ExpiredSubscription);
			}
			if ($status === 429 || ($status !== null && $status >= 500) || $status === null) {
				return new NotificationTransportResult(NotificationTransportOutcome::TemporaryFailure,
					$this->retryAfter($response?->getHeaderLine('Retry-After')));
			}
			return new NotificationTransportResult(NotificationTransportOutcome::PermanentFailure);
		} catch (Throwable $e) {
			$this->logger->warning('Web Push could not send a request (' . $e::class . ').');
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
