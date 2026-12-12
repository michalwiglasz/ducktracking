<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

use DuckTracking\Model\Carrier\Carrier;

abstract class CarrierEmailParser
{
	protected function __construct(public readonly Carrier $carrier) {}

	/** @return non-empty-list<string> Original From addresses, normalized to lowercase. */
	abstract public function supportedSenders(): array;

	final public function checkSender(EmailMessage $message): bool
	{
		return in_array($message->from, $this->supportedSenders(), true);
	}

	final public function parse(EmailMessage $message): ?ShipmentNotice
	{
		return $this->checkSender($message) ? $this->parseNotice($message) : null;
	}

	abstract protected function parseNotice(EmailMessage $message): ?ShipmentNotice;
}
