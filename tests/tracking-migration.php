<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use Nette\Database\Connection;

require dirname(__DIR__) . '/vendor/autoload.php';
if (getenv('DUCK_LOCAL') !== '1') {
    throw new RuntimeException('Spouštějte pouze v lokálním Dockeru.');
}
$db = Bootstrap::boot()->getByType(Connection::class)->getPdo();
// A temporary table shadows shipments only for this test connection.
$db->exec('CREATE TEMPORARY TABLE shipments (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL,
    carrier VARCHAR(24) NOT NULL,
    tracking_number VARCHAR(100),
    tracking_key VARBINARY(400),
    UNIQUE(user_id, carrier, tracking_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$insert = $db->prepare('INSERT INTO shipments (user_id, carrier, tracking_number, tracking_key) VALUES (1, ?, ?, ?)');
$original = "0\u{00A0}A\t1";
$insert->execute(['dpd', $original, $original]);
$insert->execute(['dpd', '0A1', '0A1']);
$migration = file_get_contents(dirname(__DIR__) . '/migrations/002_normalize_tracking.sql');
try {
    $db->exec($migration);
    throw new RuntimeException('Migrace přehlédla kolizi.');
} catch (PDOException $e) {
    if (($e->errorInfo[1] ?? null) !== 1062) {
        throw $e;
    }
}
if ($db->query('SELECT tracking_number FROM shipments ORDER BY id LIMIT 1')->fetchColumn() !== $original) {
    throw new RuntimeException('Při kolizi zůstaly částečné změny.');
}
$db->exec("DELETE FROM shipments WHERE tracking_key='0A1'");
$db->exec($migration);
$db->exec($migration);
$row = $db->query('SELECT tracking_number, tracking_key FROM shipments')->fetch(PDO::FETCH_NUM);
if ($row !== ['0A1', '0A1']) {
    throw new RuntimeException('Migrace neodpovídá normalizaci v PHP.');
}
echo "OK: normalizace existujících dat, kolize a opakování migrace.\n";
