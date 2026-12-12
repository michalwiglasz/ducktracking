<?php
declare(strict_types=1);

use DuckTracking\Model\Shipment\PickupCredentialService;
use DuckTracking\Model\Shipment\ShipmentEventService;
use DuckTracking\Model\Shipment\ShipmentRepository;
use DuckTracking\Model\Shipment\ShipmentService;
use Nette\Database\Connection;
use Nette\DI\Container;
use Tester\TestCase;

require_once __DIR__ . '/database.php';

abstract class ShipmentTestCase extends TestCase
{
	protected Container $container;
	protected Connection $connection;
	protected PDO $db;
	protected TestAccounts $accounts;
	protected int $owner;
	protected int $otherOwner;
	protected ShipmentService $service;
	protected ShipmentRepository $shipments;
	protected ShipmentEventService $events;
	protected PickupCredentialService $codes;


	protected function setUp(): void
	{
		$this->container = developmentContainer();
		$this->connection = $this->container->getByType(Connection::class);
		$this->db = $this->connection->getPdo();
		$this->accounts = new TestAccounts($this->connection);
		$this->owner = $this->accounts->owner;
		$this->otherOwner = $this->accounts->other;
		$this->service = $this->container->getByType(ShipmentService::class);
		$this->shipments = $this->container->getByType(ShipmentRepository::class);
		$this->events = $this->container->getByType(ShipmentEventService::class);
		$this->codes = $this->container->getByType(PickupCredentialService::class);
	}
}
