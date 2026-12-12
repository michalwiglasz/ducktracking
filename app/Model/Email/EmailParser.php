<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

final class EmailParser
{
	/** @param list<CarrierEmailParser> $parsers */
	public function __construct(
		private EmailDecoder $decoder,
		private UrlCleaner $urlCleaner,
		private array $parsers,
	) {
	}

	/** @return list<NoticeSender> */
	public function supportedSenders(): array
	{
		$senders = [];
		foreach ($this->parsers as $parser) {
			foreach ($parser->supportedSenders() as $address) {
				$senders[$parser->carrier->code . ':' . $address] = new NoticeSender($parser->carrier, $address);
			}
		}

		usort($senders, static fn(NoticeSender $a, NoticeSender $b): int =>
			strcasecmp($a->carrier->label, $b->carrier->label) ?: strcmp($a->address, $b->address)
		);
		return $senders;
	}

	public function parse(string $eml): ?ShipmentNotice
	{
		$message = $this->decoder->decode($eml);
		if (!$message) {
			return null;
		}
		$message = $this->urlCleaner->cleanMessage($message);
		foreach ($this->parsers as $parser) {
			if (($notice = $parser->parse($message)) !== null) {
				return $notice;
			}
		}
		return null;
	}
}
