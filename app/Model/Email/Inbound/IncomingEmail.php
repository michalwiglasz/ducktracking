<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use InvalidArgumentException;
use Nette\Utils\RegexpException;
use Nette\Utils\Strings;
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
		public ?\DateTimeImmutable $receivedAt = null,
		public ?int $mailboxId = null,
	) {
		if ($owner < 1 || Strings::match($source, '~^[a-z0-9][a-z0-9._-]{0,63}$~D') === null || $deliveryId === '') {
			throw new InvalidArgumentException('Neplatná identita doručení.');
		}
	}


	public function getHistoryHeaders(): array
	{
		// Read only the outer header block, including for rejected or oversized deliveries.
		$prefix = substr($this->eml, 0, 65536);
		[$headers] = Strings::split($prefix, '/\r\n\r\n|\n\n|\r\r/', limit: 2);
		$message = (new MailMimeParser)->parse($headers . "\r\n\r\n", false);
		$result = ['subject' => self::historySubject($message->getHeaderValue('Subject') ?? '')];
		foreach (['From' => 'from_addresses', 'To' => 'to_addresses'] as $name => $column) {
			$addresses = [];
			foreach ($message->getAllHeadersByName($name) as $header) {
				if ($header instanceof AddressHeader) {
					foreach ($header->getAddresses() as $part) {
						$email = $part->getEmail();
						if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
							$addresses[] = $email;
						}
					}
				}
			}
			$result[$column] = $addresses ? mb_strimwidth(implode(', ', array_unique($addresses)), 0, 1024, '…') : null;
		}
		return $result;
	}


	private static function historySubject(string $subject): ?string
	{
		try {
			$subject = trim(Strings::replace($subject, '/[\p{C}\s]+/u', ' '));
			if (Strings::match($subject, '/\b(pin|k[oó]d|heslo|password|passcode|code)\b/iu') !== null) {
				return 'Předmět může obsahovat výdejní kód';
			}
			$subject = Strings::replace($subject, '/[\p{L}\p{N}_-]+/u',
				static fn(array $token) => Strings::match($token[0], '/\p{N}/u') !== null ? '…' : $token[0]);
			return $subject === '' ? null : mb_substr($subject, 0, 512);
		} catch (RegexpException $e) {
			if ($e->getCode() === PREG_NO_ERROR) {
				throw $e;
			}
			return null;
		}
	}


	public static function fromImap(int $owner, string $deliveryId, string $mailbox, #[\SensitiveParameter] string $eml, ?\DateTimeImmutable $receivedAt = null, ?int $mailboxId = null): self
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

		return new self($owner, 'imap', $deliveryId, $address, $eml, $receivedAt, $mailboxId);
	}
}
