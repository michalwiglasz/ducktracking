<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\EmailImportSource;
use DuckTracking\Model\Email\ImportOutcome;
use DuckTracking\Model\Email\ImportResult;
use DuckTracking\Model\Email\NoticeIgnored;
use DuckTracking\Model\Email\NoticeNeedsReview;
use DuckTracking\Model\Security\UserRepository;
use Nette\Database\Connection;

final class ImportedMessageService
{
	public function __construct(
		private Connection $db,
		private ImportedMessageRepository $messages,
		private UserRepository $users,
		private AllowedForwarderService $forwarders,
		private EmailImport $import,
		private string $key,
	) {
	}


	public function receive(#[\SensitiveParameter] IncomingEmail $message, bool $retryReview = false): ProcessedMessage
	{
		if ($retryReview && ($message->source !== 'imap' || $message->mailboxId === null)) {
			throw new DomainException('Opakovat lze jen zprávu z připojené schránky IMAP.');
		}
		$key = $this->deliveryKey($message->source, $message->deliveryId);
		return $this->db->transaction(function () use ($message, $key, $retryReview): ProcessedMessage {
			if (!$this->users->lock($message->owner)) {
				throw new DomainException('Neznámý vlastník příjmu.');
			}

			$previous = $this->messages->previous($message->owner, $key, $retryReview ? $message->mailboxId : null);
			if ($retryReview) {
				if ($previous !== DeliveryOutcome::NeedsReview) {
					return new ProcessedMessage($previous ?? DeliveryOutcome::NeedsReview);
				}
			} elseif ($previous !== null) {
				return new ProcessedMessage($previous);
			}

			$result = $this->process($message);
			$outcome = $result instanceof DeliveryOutcome ? $result : match ($result->outcome) {
				ImportOutcome::Created => DeliveryOutcome::Created,
				ImportOutcome::Updated => DeliveryOutcome::Updated,
				ImportOutcome::AlreadyImported => DeliveryOutcome::Duplicate,
			};
			$shipmentId = $result instanceof ImportResult ? $result->shipmentId : null;
			if ($retryReview) {
				$this->messages->updateReview($message->owner, $message->mailboxId, $key, $outcome, $shipmentId);
			} else {
				$this->messages->record([
					'user_id' => $message->owner,
					'delivery_key' => $key,
					'source' => $message->source,
					'mailbox_id' => $message->mailboxId,
					'shipment_id' => $shipmentId,
					'received_at' => $message->receivedAt?->setTimezone(new \DateTimeZone('UTC')),
					'outcome' => $outcome->value,
				] + $message->getHistoryHeaders());
			}
			return new ProcessedMessage($outcome, $result instanceof ImportResult ? $result->notificationIds : []);
		});
	}


	/**
	 * @param iterable<int> $uids
	 * @return list<int>
	 */
	public function reviewUids(Mailbox $box, int $validity, iterable $uids): array
	{
		$keys = $this->messages->reviewKeys($box->owner, $box->id);
		if ($keys === []) {
			return [];
		}
		$matches = array_fill_keys($keys, null);
		foreach ($uids as $uid) {
			$key = $this->deliveryKey('imap', $box->deliveryId($validity, $uid));
			if (array_key_exists($key, $matches)) {
				$matches[$key] = $uid;
			}
		}
		return array_values(array_filter($matches, static fn(?int $uid) => $uid !== null));
	}


	private function deliveryKey(string $source, string $deliveryId): string
	{
		return hash_hmac('sha256', "delivery\0" . $source . "\0" . $deliveryId, $this->key, true);
	}


	public function countMessages(int $owner): int
	{
		return $this->messages->countMessages($owner);
	}

	public function getHistory(int $owner, int $limit, int $offset): array
	{
		return $this->messages->getHistory($owner, $limit, $offset);
	}

	private function process(#[\SensitiveParameter] IncomingEmail $message): DeliveryOutcome|ImportResult
	{
		if (!$this->forwarders->permits($message->owner, $message->forwarderAddress)) {
			return DeliveryOutcome::SenderDenied;
		}

		if (strlen($message->eml) > EmailImport::MAX_BYTES) {
			return DeliveryOutcome::TooLarge;
		}

		try {
			$source = $message->source === 'imap' ? EmailImportSource::Imap : EmailImportSource::Manual;
			return $this->import->import($message->owner, $message->eml, $message->receivedAt, $source);
		} catch (NoticeIgnored) {
			return DeliveryOutcome::Ignored;
		} catch (NoticeNeedsReview) {
			return DeliveryOutcome::NeedsReview;
		}
	}
}
