<?php
declare(strict_types=1);

namespace DuckTracking;

use Psr\Log\AbstractLogger;
use Psr\Log\InvalidArgumentException;
use Psr\Log\LogLevel;
use Stringable;
use Throwable;
use Tracy\ILogger;

final class TracyToPsrLoggerAdapter extends AbstractLogger
{
	public function __construct(private ILogger $logger) {}


	public function log($level, string|Stringable $message, array $context = []): void
	{
		$priority = match ($level) {
			LogLevel::EMERGENCY, LogLevel::ALERT, LogLevel::CRITICAL => ILogger::CRITICAL,
			LogLevel::ERROR => ILogger::ERROR,
			LogLevel::WARNING => ILogger::WARNING,
			LogLevel::NOTICE, LogLevel::INFO => ILogger::INFO,
			LogLevel::DEBUG => ILogger::DEBUG,
			default => throw new InvalidArgumentException('Unknown log level.'),
		};

		// Context can contain credentials and request data.
		$this->logger->log($message instanceof Throwable ? $message::class : (string) $message, $priority);
	}
}
