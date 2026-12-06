<?php
declare(strict_types=1);

namespace DuckTracking\Model\Tracking;

final class TrackingRegistry
{
	private array $fetchers = [];
	private array $parsers = [];

	public function __construct(array $fetchers, array $parsers)
	{
		foreach ($fetchers as $fetcher) {
			$this->fetchers[$fetcher->carrier()] = $fetcher;
		}
		foreach ($parsers as $parser) {
			$this->parsers[$parser->carrier()] = $parser;
		}
		if (count($this->fetchers) !== count($fetchers) || count($this->parsers) !== count($parsers)
			|| array_diff(['ppl', 'balikovna', 'zasilkovna'], array_keys($this->fetchers))
			|| array_diff_key($this->fetchers, $this->parsers) || array_diff_key($this->parsers, $this->fetchers)) {
			throw new \LogicException('Invalid tracking services.');
		}
	}

	public function carriers(): array
	{
		return array_keys($this->fetchers);
	}

	public function fetcher(string $carrier): TrackingFetcher
	{
		return $this->fetchers[$carrier];
	}

	public function parser(string $carrier): TrackingParser
	{
		return $this->parsers[$carrier];
	}
}
