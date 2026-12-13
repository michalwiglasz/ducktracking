<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Notification\{MinishlinkWebPushTransport, NotificationTransportOutcome, WebPushAccessor, WebPushAddress, WebPushRequestTimeout};
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Minishlink\WebPush\{Subscription, VAPID, WebPush};
use Psr\Log\NullLogger;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

final class MinishlinkWebPushTransportTest extends Tester\TestCase
{
	public function testSendsEachRequestWithItsOwnOptionsAndDeadline(): void
	{
		$history = [];
		$timeout = new WebPushRequestTimeout;
		$handler = $timeout->createHandler();
		$handler->setHandler(new MockHandler([new Response(201), new Response(429, ['Retry-After' => '97']), new Response(201)]));
		$handler->push(Middleware::history($history));
		$client = new WebPush(clientOptions: ['handler' => $handler, 'timeout' => 4, 'connect_timeout' => 1.0], logger: new NullLogger);
		$accessor = new class($client) implements WebPushAccessor {
			public int $calls = 0;

			public function __construct(private WebPush $client) {}

			public function get(): WebPush
			{
				$this->calls++;
				return $this->client;
			}
		};
		$transport = new MinishlinkWebPushTransport($accessor, $timeout, new NullLogger);
		$address = new WebPushAddress(1, 1, 'https://fcm.googleapis.com/fcm/send/synthetic', VAPID::createVapidKeys()['publicKey'], 'AAAAAAAAAAAAAAAAAAAAAA', 'https://duck.example.org');
		Assert::same(0, $accessor->calls);

		$first = $transport->send($address, '{}', 100, 'first-topic', 0.8);
		$second = $transport->send($address, '{}', 25, 'second-topic', 2.5);
		Assert::same(NotificationTransportOutcome::Accepted, $first->outcome);
		Assert::same(NotificationTransportOutcome::TemporaryFailure, $second->outcome);
		Assert::same(97, $second->retryAfter);
		Assert::same(2, $accessor->calls);
		Assert::same('100', $history[0]['request']->getHeaderLine('TTL'));
		Assert::same('25', $history[1]['request']->getHeaderLine('TTL'));
		Assert::same('first-topic', $history[0]['request']->getHeaderLine('Topic'));
		Assert::same('second-topic', $history[1]['request']->getHeaderLine('Topic'));
		Assert::true($history[0]['options']['timeout'] > 0 && $history[0]['options']['timeout'] <= 0.8);
		Assert::true($history[1]['options']['timeout'] > 0.8 && $history[1]['options']['timeout'] <= 2.5);
		Assert::same($history[0]['options']['timeout'], $history[0]['options']['connect_timeout']);
		Assert::same(1.0, $history[1]['options']['connect_timeout']);

		$client->sendOneNotification(new Subscription($address->endpoint));
		Assert::same(4, $history[2]['options']['timeout']);
	}


	public function testExpiredDeadlineDoesNotStartANetworkRequest(): void
	{
		$timeout = new WebPushRequestTimeout;
		$handler = $timeout->createHandler();
		$handler->setHandler(new MockHandler([]));
		$client = new WebPush(clientOptions: ['handler' => $handler], logger: new NullLogger);
		$subscription = new Subscription('https://fcm.googleapis.com/fcm/send/synthetic');

		$report = $timeout->run(0.0, fn() => $client->sendOneNotification($subscription));

		Assert::false($report->isSuccess());
		Assert::same('Web Push request deadline exceeded.', $report->getReason());
	}
}

(new MinishlinkWebPushTransportTest)->run();
