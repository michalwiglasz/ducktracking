<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use DuckTracking\Model\Email\EmailImport;
use DuckTracking\Model\Email\ImportOutcome;
use DuckTracking\Model\Email\ImportResult;
use DuckTracking\Model\Email\NoticeNeedsReview;
use Nette\Database\Connection;

final class AutomaticEmailImport
{
	public function __construct(
		private Connection $db,
		private AllowedForwarders $forwarders,
		private EmailImport $import,
		private string $key,
	) {
	}


	public function receive(#[\SensitiveParameter] IncomingEmail $message): DeliveryOutcome
	{
		$key = hash_hmac('sha256', "delivery\0" . $message->source . "\0" . $message->deliveryId, $this->key, true);
		return $this->db->transaction(function () use ($message, $key): DeliveryOutcome {
			if (!$this->db->fetchField('SELECT id FROM users WHERE id = ? FOR UPDATE', $message->owner)) {
				throw new DomainException('Neznámý vlastník příjmu.');
			}

			$previous = $this->db->fetchField('SELECT outcome FROM import_messages WHERE user_id = ? AND delivery_key = ?', $message->owner, $key);
			if ($previous !== null) {
				return DeliveryOutcome::from($previous);
			}

			$result = $this->process($message);
			$outcome = $result instanceof DeliveryOutcome ? $result : match ($result->outcome) {
				ImportOutcome::Created => DeliveryOutcome::Created,
				ImportOutcome::Updated => DeliveryOutcome::Updated,
				ImportOutcome::AlreadyImported => DeliveryOutcome::Duplicate,
			};
			$this->db->query('INSERT INTO import_messages ?', [
				'user_id' => $message->owner,
				'delivery_key' => $key,
				'source' => $message->source,
				'mailbox_id' => $message->mailboxId,
				'shipment_id' => $result instanceof ImportResult ? $result->shipmentId : null,
				'received_at' => $message->receivedAt?->setTimezone(new \DateTimeZone('UTC')),
				'outcome' => $outcome->value,
			] + $message->getHistoryHeaders());
			return $outcome;
		});
	}


	public function countMessages(int $owner): int
	{
		return (int) $this->db->fetchField('SELECT COUNT(*) FROM import_messages WHERE user_id = ?', $owner);
	}


	public function getHistory(int $owner, int $limit, int $offset): array
	{
		$rows = $this->db->fetchAll('SELECT processed_at, received_at, source, mailbox_id, shipment_id, outcome, subject, from_addresses, to_addresses FROM import_messages WHERE user_id = ?
			ORDER BY processed_at DESC, delivery_key DESC LIMIT ? OFFSET ?', $owner, $limit, $offset);
		return array_map(ImportedMessage::fromRow(...), $rows);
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
			return $this->import->import($message->owner, $message->eml);
		} catch (NoticeNeedsReview) {
			return DeliveryOutcome::NeedsReview;
		}
	}
}
