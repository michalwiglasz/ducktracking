<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use Nette\Database\Connection;

final class ImportedMessageRepository
{
	public function __construct(private Connection $db) {}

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



	public function previous(int $owner, string $key): ?DeliveryOutcome
	{
		$value = $this->db->fetchField('SELECT outcome FROM import_messages WHERE user_id = ? AND delivery_key = ?', $owner, $key);
		return $value === null ? null : DeliveryOutcome::from($value);
	}

	public function record(array $fields): void
	{
		$this->db->query('INSERT INTO import_messages ?', $fields);
	}
}
