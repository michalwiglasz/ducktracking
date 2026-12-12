<?php
declare(strict_types=1);

use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use DuckTracking\Model\Email\Inbound\MailboxRepository;
use DuckTracking\Model\Email\Inbound\MailboxService;
use DuckTracking\Model\Email\Inbound\Mailbox;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

test('Vlastnictví schránek, změna hesla a obnova kurzoru po chybě', function (): void {
	$container = developmentContainer();
	$db = $container->getByType(Connection::class);
	$accounts = new TestAccounts($db);
	$firstOwner = $accounts->owner;
	$secondOwner = $accounts->other;
	$settings = $container->getByType(MailboxService::class);
	foreach ([$firstOwner, $secondOwner, $firstOwner] as $owner) {
		$settings->save($owner, '127.0.0.1', 'test@example.org', 'synthetic-password', 'INBOX');
	}
	$first = $settings->forOwner($firstOwner);
	$second = $settings->forOwner($secondOwner);
	Assert::count(1, $first);
	Assert::count(1, $second);
	Assert::notSame($first[0]->id, $second[0]->id);
	$db->query('UPDATE mailboxes SET last_uid=42 WHERE id=?', $first[0]->id);
	$settings->save($firstOwner, '127.0.0.1', 'test@example.org', 'changed-password', 'inbox');
	$row = $db->fetch('SELECT * FROM mailboxes WHERE id=?', $first[0]->id);
	Assert::same(42, $row->last_uid);
	Assert::notContains('changed-password', $row->ciphertext);
	Assert::same('changed-password', $settings->decrypt(Mailbox::fromRow($row))['password']);
	$repository = $container->getByType(MailboxRepository::class);
	$box = $repository->enabledMailbox($firstOwner, $first[0]->id);
	Assert::exception(
		fn() => $repository->processUid($box, 43, static fn() => throw new DomainException('synthetic_failure')),
		DomainException::class,
		'synthetic_failure',
	);
	Assert::same(42, $repository->enabledMailbox($firstOwner, $box->id)->lastUid);

	$runner = $container->getByType(ImapImportRunner::class);
	Assert::exception(fn() => $runner->checkMailbox($secondOwner, $box->id), DomainException::class);
	Assert::exception(fn() => $runner->checkMailbox($firstOwner, $box->id), RuntimeException::class, 'imap_import_failed');
	Assert::notNull($settings->forOwner($firstOwner)[0]->lastErrorCode);
	Assert::null($db->fetchField('SELECT last_attempt_at FROM mailboxes WHERE id=?', $second[0]->id));

	$settings->setEnabled($secondOwner, $first[0]->id, false);
	Assert::true($settings->forOwner($firstOwner)[0]->enabled);
	$settings->setEnabled($firstOwner, $first[0]->id, false);
	Assert::exception(fn() => $runner->checkMailbox($firstOwner, $box->id), DomainException::class);
	Assert::false($settings->forOwner($firstOwner)[0]->enabled);
	$settings->setEnabled($firstOwner, $first[0]->id, true);
	Assert::true($settings->forOwner($firstOwner)[0]->enabled);
	Assert::same(42, $db->fetchField('SELECT last_uid FROM mailboxes WHERE id=?', $box->id));
	$settings->delete($secondOwner, $first[0]->id);
	$settings->delete($secondOwner, $second[0]->id);
	Assert::count(1, $settings->forOwner($firstOwner));
	Assert::same([], $settings->forOwner($secondOwner));
});
