<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Email\Inbound\AllowedForwarderService;
use DuckTracking\Model\Email\Inbound\ImportedMessageService;
use DuckTracking\Model\Email\Inbound\DeliveryOutcome;
use DuckTracking\Model\Email\Inbound\IncomingEmail;
use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use DuckTracking\Model\Email\Inbound\MailboxRepository;
use DuckTracking\Model\Email\Inbound\MailboxService;
use Nette\Database\Connection;

require dirname(__DIR__) . '/vendor/autoload.php';
$container = Bootstrap::boot();
if ($container->getParameter('debugMode') !== true) {
	throw new RuntimeException('Vyžaduje vývojovou databázi.');
}
$db = $container->getByType(Connection::class);
$owners = [];
try {
	foreach (['first', 'second'] as $name) {
		$db->query('INSERT INTO users ?', ['username' => bin2hex(random_bytes(12)), 'password_hash' => 'unused']);
		$owners[$name] = (int) $db->getInsertId();
	}
	$settings = $container->getByType(MailboxService::class);
	$a = $owners['first'];
	$b = $owners['second'];
	foreach ([$a, $b, $a] as $owner) {
		$settings->save($owner, '127.0.0.1', 'test@example.org', 'synthetic-password', 'INBOX');
	}
	$first = $settings->forOwner($a);
	$second = $settings->forOwner($b);
	if (count($first) !== 1 || count($second) !== 1 || $first[0]->id === $second[0]->id) {
		throw new RuntimeException('Nesprávné přiřazení schránek.');
	}
	$db->query('UPDATE mailboxes SET last_uid=42 WHERE id=?', $first[0]->id);
	$settings->save($a, '127.0.0.1', 'test@example.org', 'changed-password', 'inbox');
	$row = $db->fetch('SELECT * FROM mailboxes WHERE id=?', $first[0]->id);
	if ($row->last_uid !== 42 || str_contains($row->ciphertext, 'changed-password') || $settings->decrypt(DuckTracking\Model\Email\Inbound\Mailbox::fromRow($row))['password'] !== 'changed-password') {
		throw new RuntimeException('Změna šifrovaných údajů nebo zachování kurzoru selhalo.');
	}
	$repository = $container->getByType(MailboxRepository::class);
	$box = $repository->enabledMailbox($a, $first[0]->id);
	try {
		$repository->processUid($box, 43, static function () {
			throw new DomainException('synthetic_failure');
		});
		throw new LogicException('Chyba příjmu měla přerušit transakci.');
	} catch (DomainException) {
	}
	if ($repository->enabledMailbox($a, $box->id)->lastUid !== 42) {
		throw new RuntimeException('Po chybě musí být možné načíst zprávu znovu.');
	}
	$mailbox = 'test@example.org';
	$allowed = 'sender@example.org';
	$container->getByType(AllowedForwarderService::class)->add($a, $allowed);
	$import = $container->getByType(ImportedMessageService::class);
	foreach ([
		["To: Import <TEST@example.org>\r\nFrom: Sender <sender@example.org>", $allowed],
		["To: sender@example.org\r\nFrom: carrier@example.org", $allowed],
		["To: another@example.org,\r\n test@example.org\r\nFrom: sender@example.org", $allowed],
		["To: test@example.org\r\nFrom: stranger@example.org", 'stranger@example.org'],
		["To: another@example.org\r\nFrom: sender@example.org", 'another@example.org'],
		["To: a@example.org, sender@example.org", null],
		["To: test@example.org\r\nFrom: a@example.org, sender@example.org", null],
		["To: test@example.org\r\nTo: sender@example.org", null],
		["To: test@example.org", null],
		["From: sender@example.org", null],
	] as $index => [$headers, $expected]) {
		$eml = $headers . "\r\nSubject: Synthetic\r\n\r\nTo: sender@example.org";
		foreach ([$a, $b] as $owner) {
			$message = IncomingEmail::fromImap($owner, "sample/$index", $mailbox, $eml);
			$outcome = $owner === $a && $expected === $allowed ? DeliveryOutcome::NeedsReview : DeliveryOutcome::SenderDenied;
			if ($message->forwarderAddress !== $expected || $import->receive($message) !== $outcome || $import->receive($message) !== $outcome) {
				throw new RuntimeException("Nesprávné vyhodnocení hlaviček ve vzorku $index.");
			}
		}
	}
	if ($import->countMessages($a) !== 10 || $import->countMessages($b) !== 10) {
		throw new RuntimeException('Počet zpráv v historii musí odpovídat unikátním doručením vlastníka.');
	}
	foreach ($import->getHistory($b, 25, 0) as $entry) {
		if ($entry->outcome !== DeliveryOutcome::SenderDenied) {
			throw new RuntimeException('Cizí výsledek v historii příjmu.');
		}
	}
	$subject = 'Připraveno <Test> 12345';
	$eml = "From: Sender <sender@example.org>\r\nTo: one@example.org,\r\n two@example.org\r\nSubject: =?UTF-8?B?"
		. base64_encode($subject) . "?=\r\n\r\nSubject: private body";
	$message = IncomingEmail::fromImap($a, 'headers', $mailbox, $eml, new DateTimeImmutable('2026-10-25 02:15:00 +0200'), $first[0]->id);
	$import->receive($message);
	$matches = array_filter($import->getHistory($a, 25, 0), static fn($row) => $row->subject === 'Připraveno <Test> …');
	$entry = array_shift($matches);
	if ($entry?->mailboxId !== $first[0]->id || $entry->receivedAt?->format('Y-m-d H:i:s') !== '2026-10-25 00:15:00' || $entry->fromAddresses !== 'sender@example.org' || $entry->toAddresses !== 'one@example.org, two@example.org') {
		throw new RuntimeException('Historie musí obsahovat dekódované vnější hlavičky.');
	}
	$sensitive = IncomingEmail::fromImap($a, 'pin', $mailbox, "Subject: PIN: SECRET\r\n\r\n");
	if (str_contains($sensitive->getHistoryHeaders()['subject'], 'SECRET')) {
		throw new RuntimeException('Výdejní kód v předmětu historie.');
	}
	$notice = "From: support@ppl.cz\r\nTo: $allowed\r\nDate: Tue, 9 Jun 2026 10:00:00 +0000\r\n"
		. "Subject: Převzali jsme vaši zásilku\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nČíslo zásilky: 0004567";
	foreach ([DeliveryOutcome::Created, DeliveryOutcome::Updated, DeliveryOutcome::Duplicate] as $expected) {
		if ($expected === DeliveryOutcome::Updated) {
			$notice = str_replace('Převzali jsme vaši zásilku', 'Vaši zásilku budeme dnes doručovat', $notice);
		}
		if ($import->receive(IncomingEmail::fromImap($a, $expected->value, $mailbox, $notice)) !== $expected) {
			throw new RuntimeException('Nesprávný výsledek importu syntetické zásilky.');
		}
	}
	$id = $db->fetchField('SELECT id FROM shipments WHERE user_id=? AND tracking_key=?', $a, '0004567');
	$linked = array_filter($import->getHistory($a, 25, 0), static fn($entry) => $entry->shipmentId !== null);
	if (!$id || count($linked) !== 3 || array_unique(array_column($linked, 'shipmentId')) !== [$id]) {
		throw new RuntimeException('Historie musí odkazovat na tutéž zásilku při přidání, aktualizaci i duplicitě.');
	}
	$db->query('DELETE FROM shipments WHERE user_id=? AND id=?', $a, $id);
	if (count($import->getHistory($a, 25, 0)) !== 14 || array_filter(array_column($import->getHistory($a, 25, 0), 'shipmentId'))) {
		throw new RuntimeException('Historie musí po smazání zásilky zůstat bez odkazu.');
	}
	$runner = $container->getByType(ImapImportRunner::class);
	try {
		$runner->checkMailbox($b, $first[0]->id);
		throw new LogicException('Kontrola cizí schránky měla být odmítnuta.');
	} catch (DomainException) {
	}
	try {
		$runner->checkMailbox($a, $first[0]->id);
		throw new LogicException('Lokální adresa IMAP měla být odmítnuta.');
	} catch (RuntimeException $e) {
		if ($e->getMessage() !== 'imap_import_failed') {
			throw $e;
		}
	}
	if (!$settings->forOwner($a)[0]->lastErrorCode || $db->fetchField('SELECT last_attempt_at FROM mailboxes WHERE id=?', $second[0]->id) !== null) {
		throw new RuntimeException('Ruční kontrola musí zpracovat pouze vybranou schránku.');
	}
	$settings->setEnabled($b, $first[0]->id, false);
	$settings->setEnabled($a, $first[0]->id, false);
	try {
		$runner->checkMailbox($a, $first[0]->id);
		throw new LogicException('Kontrola vypnuté schránky měla být odmítnuta.');
	} catch (DomainException) {
	}
	if ($settings->forOwner($a)[0]->enabled) {
		throw new RuntimeException('Vypnutá schránka musí zůstat v přehledu.');
	}
	$settings->setEnabled($a, $first[0]->id, true);
	if (!$settings->forOwner($a)[0]->enabled || $db->fetchField('SELECT last_uid FROM mailboxes WHERE id=?', $first[0]->id) !== 42) {
		throw new RuntimeException('Obnovení musí zachovat kurzor.');
	}
	$settings->delete($b, $first[0]->id);
	$settings->delete($b, $second[0]->id);
	if (count($settings->forOwner($a)) !== 1 || $settings->forOwner($b) !== []) {
		throw new RuntimeException('Nesprávné odebrání schránky.');
	}
	echo "OK: dva vlastníci, stejnojmenné složky, šifrování, změna hesla a odebrání.\n";
} finally {
	foreach ($owners as $owner) {
		$db->query('DELETE FROM users WHERE id=?', $owner);
	}
}
