<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email\Inbound;

use DomainException;
use Nette\Database\Connection;

final class MailboxSettings
{
	public function __construct(private Connection $db, private array $config)
	{
	}


	public function choices(int $owner): array
	{
		$choices = [];
		foreach ($this->config as $key => $profile) {
			if ($profile['owner'] !== $owner) {
				continue;
			}
			foreach (array_keys($profile['folders']) as $folder) {
				$choices[hash('sha256', "$key\0$folder")] = [$key, $folder];
			}
		}
		return $choices;
	}


	public function enable(int $owner, string $choice): void
	{
		[$key, $folder] = $this->choices($owner)[$choice] ?? throw new DomainException('Neplatná schránka.');
		$this->db->query('INSERT INTO mailboxes (user_id, config_key, folder) VALUES (?, ?, ?)
			ON DUPLICATE KEY UPDATE id=id', $owner, $key, $folder);
	}


	public function active(int $owner): array
	{
		return $this->db->fetchAll('SELECT id, config_key, folder, last_success_at, last_error_code FROM mailboxes WHERE user_id = ? ORDER BY config_key, folder', $owner);
	}


	public function disable(int $owner, int $id): void
	{
		$this->db->query('DELETE FROM mailboxes WHERE user_id = ? AND id = ?', $owner, $id);
	}
}
