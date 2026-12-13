<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use Nette\Database\Connection;
use Nette\DI\Container;
use Tester\Environment;

function developmentContainer(): Container
{
	$container = Bootstrap::boot();
	Environment::setupErrors();
	if (!$container->getParameter('debugMode')) {
		throw new RuntimeException('Databázové testy vyžadují vývojový režim.');
	}
	return $container;
}

function temporaryDatabase(Container $container, string ...$additionalTables): Connection
{
	$db = $container->getByType(Connection::class);
	$tables = ['users', 'shipments', 'shipment_events', 'shipment_tracking_checks', 'shipment_pickup_credentials', ...$additionalTables];
	foreach ($tables as $table) {
		$template = "template_$table";
		$db->query('CREATE TEMPORARY TABLE ?name LIKE ?name', $template, $table);
		$db->query('CREATE TEMPORARY TABLE ?name LIKE ?name', $table, $template);
	}
	foreach ([1, 2] as $owner) {
		$db->query('INSERT INTO users ?', ['id' => $owner, 'username' => "test$owner", 'password_hash' => 'unused']);
	}
	return $db;
}

final class TestAccounts
{
	public readonly int $owner;
	public readonly int $other;
	public readonly string $username;
	public readonly string $password;
	private array $ids = [];

	public function __construct(private Connection $db)
	{
		// HTTP požadavky i test zapisují přes různá spojení do společných tabulek.
		Environment::lock('ducktracking-shared-database', sys_get_temp_dir());
		$this->username = 'test-' . bin2hex(random_bytes(10));
		$this->password = bin2hex(random_bytes(16));
		register_shutdown_function($this->remove(...));
		$this->owner = $this->create($this->username, password_hash($this->password, PASSWORD_DEFAULT));
		$this->other = $this->create($this->username . '-other', 'unused');
	}

	private function create(string $username, string $hash): int
	{
		$this->db->query('INSERT INTO users ?', ['username' => $username, 'password_hash' => $hash]);
		return $this->ids[] = (int) $this->db->getInsertId();
	}

	public function cleanUpLoginLimitsOnShutdown(string $address, string $key): void
	{
		$db = $this->db;
		foreach (['account' => $this->username, 'address' => $address] as $scope => $value) {
			$digest = hash_hmac('sha256', $value, $key, true);
			register_shutdown_function(static function () use ($db, $scope, $digest): void {
				$db->query('DELETE FROM login_limits WHERE scope = ? AND key_hash = ?', $scope, $digest);
			});
		}
	}

	public function remove(): void
	{
		foreach ($this->ids as $id) {
			$this->db->query('DELETE FROM users WHERE id=?', $id);
		}
	}
}

function shipmentFields(): array
{
	return [
		'carrier' => 'alza',
		'tracking_number' => '',
		'order_reference' => 'TEST-01',
		'sender' => 'Alza',
		'label' => 'První objednávka',
		'tracking_url' => 'https://www.alza.cz/',
		'pin' => '001234',
	];
}

function pplShipmentFields(): array
{
	return array_replace(shipmentFields(), [
		'carrier' => 'ppl',
		'tracking_number' => '001122',
		'order_reference' => '',
		'tracking_url' => '',
	]);
}
