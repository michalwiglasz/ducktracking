<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\EmailImportSource;
use DuckTracking\Model\Email\ImportOutcome;
use DuckTracking\Model\Email\ImportResult;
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


	public function receive(#[\SensitiveParameter] IncomingEmail $message): ProcessedMessage
	{
		$key = hash_hmac('sha256', "delivery\0" . $message->source . "\0" . $message->deliveryId, $this->key, true);
		return $this->db->transaction(function () use ($message, $key): ProcessedMessage {
			if (!$this->users->lock($message->owner)) {
				throw new DomainException('Neznámý vlastník příjmu.');
			}

			$previous = $this->messages->previous($message->owner, $key);
			if ($previous !== null) {
				return new ProcessedMessage($previous);
			}

			$result = $this->process($message);
			$outcome = $result instanceof DeliveryOutcome ? $result : match ($result->outcome) {
				ImportOutcome::Created => DeliveryOutcome::Created,
				ImportOutcome::Updated => DeliveryOutcome::Updated,
				ImportOutcome::AlreadyImported => DeliveryOutcome::Duplicate,
			};
			$this->messages->record([
				'user_id' => $message->owner,
				'delivery_key' => $key,
				'source' => $message->source,
				'mailbox_id' => $message->mailboxId,
				'shipment_id' => $result instanceof ImportResult ? $result->shipmentId : null,
				'received_at' => $message->receivedAt?->setTimezone(new \DateTimeZone('UTC')),
				'outcome' => $outcome->value,
			] + $message->getHistoryHeaders());
			return new ProcessedMessage($outcome, $result instanceof ImportResult ? $result->notificationIds : []);
		});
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
		} catch (NoticeNeedsReview) {
			return DeliveryOutcome::NeedsReview;
		}
	}
}
