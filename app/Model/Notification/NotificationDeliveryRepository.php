<?php
declare(strict_types=1);

namespace DuckTracking\Model\Notification;

use DateTimeImmutable;
use Nette\Database\Connection;
use Nette\Database\DriverException;

final class NotificationDeliveryRepository
{
	public function __construct(private Connection $db) {}


	/**
	 * @param list<int> $subscriptionIds
	 * @return list<int>
	 */
	public function enqueue(int $owner, int $shipmentId, array $subscriptionIds, NotificationKind $kind, DateTimeImmutable $expiresAt, string $testRunId = ''): array
	{
		if ($subscriptionIds === []) {
			return [];
		}
		return $this->db->transaction(function () use ($owner, $shipmentId, $subscriptionIds, $kind, $expiresAt, $testRunId): array {
			$created = [];
			foreach ($subscriptionIds as $subscriptionId) {
				$id = $this->insert($owner, $shipmentId, $subscriptionId, $kind, $expiresAt, $testRunId);
				if ($id !== null) {
					$created[] = $id;
				}
			}
			return $created;
		});
	}


	private function insert(int $owner, int $shipmentId, int $subscriptionId, NotificationKind $kind, DateTimeImmutable $expiresAt, string $testRunId): ?int
	{
		try {
			$result = $this->db->query('INSERT INTO notification_deliveries
				(user_id, shipment_id, subscription_id, kind, test_run_id, state, attempts, available_at, expires_at)
				SELECT ?, s.id, w.id, ?, ?, ?, 0, UTC_TIMESTAMP(), ?
				FROM shipments s JOIN web_push_subscriptions w ON w.user_id=s.user_id
				WHERE s.user_id=? AND s.id=? AND w.user_id=? AND w.id=?',
				$owner, $kind->value, $testRunId, NotificationDeliveryState::Pending->value, $expiresAt,
				$owner, $shipmentId, $owner, $subscriptionId);
			if (!$result->getRowCount()) {
				return null;
			}
			return (int) $this->db->getInsertId();
		} catch (DriverException $e) {
			if ($e->getDriverCode() === 1062) {
				return null;
			}
			throw $e;
		}
	}


	public function claimNext(string $leaseToken, int $leaseSeconds, ?array $deliveryIds = null): ?NotificationDelivery
	{
		if ($deliveryIds === []) {
			return null;
		}

		$filter = $deliveryIds === null ? '' : ' AND id IN (?)';
		$params = [NotificationDeliveryState::Pending->value];
		if ($deliveryIds !== null) {
			$params[] = $deliveryIds;
		}

		return $this->db->transaction(function () use ($leaseToken, $leaseSeconds, $filter, $params): ?NotificationDelivery {
			$row = $this->db->fetch('SELECT id FROM notification_deliveries WHERE state=? AND available_at<=UTC_TIMESTAMP()
				AND expires_at>UTC_TIMESTAMP() AND (lease_until IS NULL OR lease_until<=UTC_TIMESTAMP())' . $filter . '
				ORDER BY available_at,id LIMIT 1 FOR UPDATE SKIP LOCKED', ...$params);
			if ($row === null) {
				return null;
			}

			$this->db->query('UPDATE notification_deliveries SET lease_token=?, lease_until=TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP()) WHERE id=?',
				$leaseToken, $leaseSeconds, $row->id);
			$claimed = $this->db->fetch('SELECT id,user_id,shipment_id,subscription_id,kind,attempts,expires_at,lease_token,test_run_id
				FROM notification_deliveries WHERE id=? AND lease_token=? AND state=?',
				$row->id, $leaseToken, NotificationDeliveryState::Pending->value);
			return $claimed === null ? null : NotificationDelivery::fromRow($claimed);
		});
	}


	public function finish(NotificationDelivery $delivery, NotificationDeliveryState $state, ?string $errorCode = null, bool $attempted = false): bool
	{
		if (!$state->isTerminal()) {
			throw new \InvalidArgumentException('A completed notification delivery must use a terminal state.');
		}
		return (bool) $this->db->query('UPDATE notification_deliveries SET state=?, finished_at=UTC_TIMESTAMP(), last_error_code=?, attempts=attempts+?, lease_token=NULL, lease_until=NULL
			WHERE id=? AND user_id=? AND state=? AND lease_token=? AND lease_until>UTC_TIMESTAMP()',
			$state->value, $errorCode, (int) $attempted, $delivery->id, $delivery->owner, NotificationDeliveryState::Pending->value, $delivery->leaseToken)->getRowCount();
	}


	public function retry(NotificationDelivery $delivery, int $delay, string $errorCode): bool
	{
		return (bool) $this->db->query('UPDATE notification_deliveries SET available_at=TIMESTAMPADD(SECOND, ?, UTC_TIMESTAMP()), last_error_code=?, attempts=attempts+1, lease_token=NULL, lease_until=NULL
			WHERE id=? AND user_id=? AND state=? AND lease_token=? AND lease_until>UTC_TIMESTAMP()',
			$delay, $errorCode, $delivery->id, $delivery->owner, NotificationDeliveryState::Pending->value, $delivery->leaseToken)->getRowCount();
	}


	public function release(NotificationDelivery $delivery): bool
	{
		return (bool) $this->db->query('UPDATE notification_deliveries SET lease_token=NULL, lease_until=NULL
			WHERE id=? AND user_id=? AND state=? AND lease_token=? AND lease_until>UTC_TIMESTAMP()',
			$delivery->id, $delivery->owner, NotificationDeliveryState::Pending->value, $delivery->leaseToken)->getRowCount();
	}


	public function expire(int $limit): int
	{
		return $this->db->query('UPDATE notification_deliveries SET state=?, finished_at=UTC_TIMESTAMP(), last_error_code=?, lease_token=NULL, lease_until=NULL
			WHERE state=? AND expires_at<=UTC_TIMESTAMP() LIMIT ' . max(1, $limit),
			NotificationDeliveryState::Expired->value, 'expired', NotificationDeliveryState::Pending->value)->getRowCount();
	}


	public function deleteOldFinished(int $days, int $limit): int
	{
		return $this->db->query('DELETE FROM notification_deliveries WHERE finished_at IS NOT NULL AND finished_at<=TIMESTAMPADD(DAY, -?, UTC_TIMESTAMP()) LIMIT ' . max(1, $limit),
			$days)->getRowCount();
	}
}
