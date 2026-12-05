<?php
declare(strict_types=1);

namespace DuckTracking\Database;

use Nette\Database\Connection;
use Nette\Database\Drivers\MySqlDriver;

final class MariaDbDriver extends MySqlDriver
{
	public function initialize(Connection $connection, array $options): void
	{
		parent::initialize($connection, $options);
		$connection->query("SET SESSION time_zone = '+00:00'");
	}
}
