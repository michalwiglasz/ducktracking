<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Email\Inbound\MailboxSettings;
use Nette\Database\Connection;

require dirname(__DIR__) . '/vendor/autoload.php';
if (!(require dirname(__DIR__) . '/config.local.php')['development']) {
	throw new RuntimeException('Vyžaduje vývojovou databázi.');
}
$db = Bootstrap::boot()->getByType(Connection::class);
$db->beginTransaction();
try {
	$profiles = [];
	foreach (['first', 'second'] as $name) {
		$db->query('INSERT INTO users ?', ['username' => bin2hex(random_bytes(12)), 'password_hash' => 'unused']);
		$profiles[$name] = ['owner' => (int) $db->getInsertId(), 'folders' => ['Parcels' => 'test@example.org']];
	}
	$settings = new MailboxSettings($db, $profiles);
	$a = $profiles['first']['owner'];
	$b = $profiles['second']['owner'];
	$key = array_key_first($settings->choices($a));
	$settings->enable($a, $key);
	$settings->enable($a, $key);
	$settings->enable($b, array_key_first($settings->choices($b)));
	try {
		$settings->enable($b, $key);
		throw new RuntimeException('Povolen cizí profil.');
	} catch (DomainException) {
	}
	$first = $settings->active($a);
	$second = $settings->active($b);
	if (count($first) !== 1 || count($second) !== 1 || $first[0]->id === $second[0]->id) {
		throw new RuntimeException('Nesprávné přiřazení schránek.');
	}
	$settings->disable($b, $first[0]->id);
	$settings->disable($b, $second[0]->id);
	if (count($settings->active($a)) !== 1 || $settings->active($b) !== []) {
		throw new RuntimeException('Nesprávné odebrání schránky.');
	}
	echo "OK: dva vlastníci, stejnojmenné složky, zákaz cizí konfigurace a odebrání.\n";
} finally {
	$db->rollBack();
}
