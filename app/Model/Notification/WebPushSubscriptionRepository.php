<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use Nette\Database\Connection;

final class WebPushSubscriptionRepository
{
	public function __construct(private Connection $db)
	{
	}


	public function findForBrowser(int $owner, string $browserKey): ?WebPushSubscription
	{
		$row = $this->db->fetch('SELECT id, user_id, browser_key, subscription_key, nonce, ciphertext, key_version
			FROM web_push_subscriptions WHERE user_id = ? AND browser_key = ?', $owner, $browserKey);
		return $row === null ? null : WebPushSubscription::fromRow($row);
	}


	public function store(int $owner, string $browserKey, string $subscriptionKey, string $nonce, string $ciphertext): void
	{
		$this->db->transaction(function () use ($owner, $browserKey, $subscriptionKey, $nonce, $ciphertext): void {
			$current = $this->db->fetch('SELECT id, user_id, subscription_key FROM web_push_subscriptions WHERE browser_key = ? FOR UPDATE', $browserKey);
			if ($current !== null && (int) $current->user_id !== $owner) {
				throw new WebPushSubscriptionConflict;
			}

			if ($current !== null && hash_equals($current->subscription_key, $subscriptionKey)) {
				$this->db->query('UPDATE web_push_subscriptions SET nonce = ?, ciphertext = ?, updated_at = UTC_TIMESTAMP()
					WHERE id = ? AND user_id = ?', $nonce, $ciphertext, $current->id, $owner);
				return;
			}

			if ($current !== null) {
				$this->db->query('DELETE FROM web_push_subscriptions WHERE id = ? AND user_id = ?', $current->id, $owner);
			}

			$this->db->query('INSERT INTO web_push_subscriptions
				(user_id, browser_key, subscription_key, nonce, ciphertext, key_version, created_at, updated_at)
				VALUES (?, ?, ?, ?, ?, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())',
				$owner,
				$browserKey,
				$subscriptionKey,
				$nonce,
				$ciphertext,
			);
		});
	}


	/** @return list<int> */
	public function idsForOwner(int $owner): array
	{
		$ids = [];
		foreach ($this->db->query('SELECT id FROM web_push_subscriptions WHERE user_id = ? ORDER BY id', $owner) as $row) {
			$ids[] = (int) $row->id;
		}
		return $ids;
	}


	public function findForDelivery(int $owner, int $id): ?WebPushSubscription
	{
		$row = $this->db->fetch('SELECT id, user_id, browser_key, subscription_key, nonce, ciphertext, key_version
			FROM web_push_subscriptions WHERE user_id = ? AND id = ?', $owner, $id);
		return $row === null ? null : WebPushSubscription::fromRow($row);
	}


	public function disconnect(int $owner, string $browserKey): void
	{
		$this->db->query('DELETE FROM web_push_subscriptions WHERE user_id = ? AND browser_key = ?', $owner, $browserKey);
	}


	public function removeInvalid(int $owner, int $id): void
	{
		$this->db->query('DELETE FROM web_push_subscriptions WHERE user_id = ? AND id = ?', $owner, $id);
	}
}
