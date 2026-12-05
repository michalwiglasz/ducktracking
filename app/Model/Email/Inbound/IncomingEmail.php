<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use InvalidArgumentException;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\MailMimeParser;

final readonly class IncomingEmail
{
	public function __construct(
		public int $owner,
		public string $source,
		public string $deliveryId,
		public ?string $forwarderAddress,
		#[\SensitiveParameter] public string $eml,
	) {
		if ($owner < 1 || !preg_match('~^[a-z0-9][a-z0-9._-]{0,63}$~D', $source) || $deliveryId === '') {
			throw new InvalidArgumentException('Neplatná identita doručení.');
		}
	}


	public static function fromImap(int $owner, string $deliveryId, string $mailbox, #[\SensitiveParameter] string $eml): self
	{
		$message = (new MailMimeParser)->parse($eml, false);
		$to = $message->getAllHeadersByName('To');
		$address = null;
		if (count($to) === 1 && $to[0] instanceof AddressHeader && filter_var($mailbox, FILTER_VALIDATE_EMAIL)) {
			$headers = $to[0]->hasAddress($mailbox) ? $message->getAllHeadersByName('From') : $to;
			if (count($headers) === 1 && $headers[0] instanceof AddressHeader && count($headers[0]->getAddresses()) === 1) {
				$address = $headers[0]->getEmail();
			}
		}

		return new self($owner, 'imap', $deliveryId, $address, $eml);
	}
}
