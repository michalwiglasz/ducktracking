<?php
declare(strict_types=1);

use DuckTracking\TracyToPsrLoggerAdapter;
use Psr\Log\InvalidArgumentException;
use Tester\Assert;
use Tracy\ILogger;

require __DIR__ . '/../bootstrap.php';

$tracy = new class implements ILogger {
	public array $entries = [];

	public function log(mixed $value, string $level = self::INFO): void
	{
		$this->entries[] = [$level, $value];
	}
};
$logger = new TracyToPsrLoggerAdapter($tracy);
$logger->warning('Web Push diagnostic.', ['endpoint' => 'synthetic secret']);
$logger->notice('Optional extension missing.');
$logger->critical(new RuntimeException('sensitive exception details'));

Assert::same([
	[ILogger::WARNING, 'Web Push diagnostic.'],
	[ILogger::INFO, 'Optional extension missing.'],
	[ILogger::CRITICAL, RuntimeException::class],
], $tracy->entries);
Assert::exception(fn() => $logger->log('unknown', 'Invalid severity'), InvalidArgumentException::class);
