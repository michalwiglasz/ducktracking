<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use RuntimeException;
use Nette\Utils\Strings;

final class ImapClient
{
	private $socket;
	private int $tag = 0;

	public function __construct(private float $deadline)
	{
	}


	public function connect(string $host, string $username, #[\SensitiveParameter] string $password, string $folder): void
	{
		// Pin the connection to the validated address and verify TLS against the original hostname.
		$addresses = gethostbynamel($host) ?: [];
		$address = $addresses[0] ?? '';
		if (!filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_GLOBAL_RANGE)) {
			throw new RuntimeException('imap_host_unavailable');
		}
		$context = stream_context_create(['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host]]);
		$this->socket = @stream_socket_client('tls://' . $address . ':993', timeout: $this->timeout(), context: $context); // @ is escalated to exception
		if (!is_resource($this->socket)) {
			throw new RuntimeException('imap_connect_failed');
		}
		stream_set_timeout($this->socket, 8);
		$this->readLine();
		$tag = $this->nextTag();
		$this->write($tag . ' AUTHENTICATE PLAIN');
		if (!str_starts_with($this->readLine(), '+')) {
			throw new RuntimeException('imap_auth_failed');
		}
		$this->write(base64_encode("\0$username\0$password"));
		$this->readTagged($tag);
		$folder = '"' . addcslashes($folder, "\\\"") . '"';
		$select = $this->command('EXAMINE ' . $folder);
		if (($match = Strings::match($select, '/\[UIDVALIDITY (\d+)\]/')) === null) {
			throw new RuntimeException('imap_uidvalidity_missing');
		}
		$this->uidValidity = (int) $match[1];
	}


	private int $uidValidity;


	public function getUidValidity(): int
	{
		return $this->uidValidity;
	}


	/** @return list<int> */
	public function searchAfter(int $uid): array
	{
		return array_values(array_filter($this->searchUids(($uid + 1) . ':*'), static fn(int $value) => $value > $uid));
	}


	/** @return \Generator<int, int> */
	public function searchThrough(int $uid): \Generator
	{
		yield from $this->searchUids('1:' . $uid);
	}


	/** @return list<int> */
	private function searchUids(string $range): array
	{
		$response = $this->command('UID SEARCH UID ' . $range);
		$match = Strings::match($response, '/\* SEARCH(?: ([0-9 ]+))?/');
		$uids = array_filter(array_map('intval', explode(' ', $match[1] ?? '')), static fn(int $value) => $value > 0);
		sort($uids, SORT_NUMERIC);
		return $uids;
	}


	public function fetch(int $uid): ImapMessage
	{
		$tag = $this->nextTag();
		$this->write($tag . ' UID FETCH ' . $uid . ' (INTERNALDATE BODY.PEEK[]<0.' . (\DuckTracking\Model\Email\EmailImport::MAX_BYTES + 1) . '>)');
		$message = null;
		$receivedAt = null;
		while (true) {
			$line = $this->readLine();
			if (($date = Strings::match($line, '/\bINTERNALDATE "([^"]+)"/i')) !== null) {
				$receivedAt = \DateTimeImmutable::createFromFormat('!j-M-Y H:i:s O', trim($date[1]));
			}
			if (($match = Strings::match($line, '/\{(\d+)\}\r?\n$/')) !== null) {
				if ((int) $match[1] > \DuckTracking\Model\Email\EmailImport::MAX_BYTES + 1) {
					throw new RuntimeException('imap_literal_too_large');
				}
				$message = $this->readBytes((int) $match[1]);
				continue;
			}
			if (($match = Strings::match($line, '/^' . $tag . ' (OK|NO|BAD)\b/i')) !== null) {
				if (strtoupper($match[1]) !== 'OK' || !$receivedAt || $message === null) {
					throw new RuntimeException('imap_fetch_failed');
				}
				return new ImapMessage($message, $receivedAt);
			}
		}
	}


	private function command(string $command): string
	{
		$tag = $this->nextTag();
		$this->write($tag . ' ' . $command);
		return $this->readTagged($tag);
	}


	private function readTagged(string $tag): string
	{
		$result = '';
		while (true) {
			$line = $this->readLine();
			$result .= $line;
			if (($match = Strings::match($line, '/^' . preg_quote($tag, '/') . ' (OK|NO|BAD)\b/i')) !== null) {
				if ($match[1] !== 'OK') {
					throw new RuntimeException('imap_command_failed');
				}
				return $result;
			}
		}
	}


	private function nextTag(): string
	{
		return 'a' . ++$this->tag;
	}


	private function write(#[\SensitiveParameter] string $line): void
	{
		if (fwrite($this->socket, $line . "\r\n") !== strlen($line) + 2) {
			throw new RuntimeException('imap_write_failed');
		}
	}


	private function readLine(): string
	{
		stream_set_timeout($this->socket, $this->timeout());
		$line = fgets($this->socket, 131072);
		if ($line === false || !str_ends_with($line, "\n")) {
			throw new RuntimeException('imap_read_failed');
		}
		return $line;
	}


	private function readBytes(int $length): string
	{
		$body = '';
		while (strlen($body) < $length) {
			stream_set_timeout($this->socket, $this->timeout());
			$chunk = fread($this->socket, min(8192, $length - strlen($body)));
			if ($chunk === false || $chunk === '') {
				throw new RuntimeException('imap_body_read_failed');
			}
			$body .= $chunk;
		}
		return $body;
	}


	private function timeout(): int
	{
		$seconds = (int) floor($this->deadline - microtime(true));
		return $seconds > 0 ? min($seconds, 5) : throw new RuntimeException('imap_timeout');
	}


	public function close(): void
	{
		if (is_resource($this->socket)) {
			fclose($this->socket);
		}
	}
}
