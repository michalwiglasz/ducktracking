<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Promise\PromiseInterface;
use Minishlink\WebPush\MessageSentReport;
use Psr\Http\Message\RequestInterface;

final class WebPushRequestTimeout
{
	private ?float $deadline = null;


	/** @param callable(): MessageSentReport $send */
	public function run(float $timeout, callable $send): MessageSentReport
	{
		$previous = $this->deadline;
		$this->deadline = microtime(true) + $timeout;
		try {
			return $send();
		} finally {
			$this->deadline = $previous;
		}
	}


	public function createHandler(): HandlerStack
	{
		$stack = HandlerStack::create();
		$stack->push(fn(callable $next) => function (RequestInterface $request, array $options) use ($next): PromiseInterface {
			if ($this->deadline !== null) {
				$remaining = $this->deadline - microtime(true);
				if ($remaining < 0.001) {
					return Create::rejectionFor(new ConnectException('Web Push request deadline exceeded.', $request));
				}
				$options['timeout'] = $remaining;
				$options['connect_timeout'] = min(1.0, $remaining);
			}
			return $next($request, $options);
		});
		return $stack;
	}
}
