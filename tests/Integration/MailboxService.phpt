<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use DuckTracking\Model\Email\Inbound\MailboxRepository;
use DuckTracking\Model\Email\Inbound\MailboxService;
use DuckTracking\Model\Email\Inbound\Mailbox;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

final class MailboxServiceTest extends Tester\TestCase
{
	private int $mailboxId;
	private Connection $db;
	private int $firstOwner;
	private int $secondOwner;
	private MailboxService $settings;
	private Nette\DI\Container $container;


	protected function setUp(): void
	{
		$this->container = developmentContainer();
		$this->db = $this->container->getByType(Connection::class);
		$accounts = new TestAccounts($this->db);
		$this->firstOwner = $accounts->owner;
		$this->secondOwner = $accounts->other;
		$this->settings = $this->container->getByType(MailboxService::class);
		foreach ([$this->firstOwner, $this->secondOwner, $this->firstOwner] as $owner) {
			$this->settings->save($owner, '127.0.0.1', 'test@example.org', 'synthetic-password', 'INBOX');
		}
		$this->mailboxId = $this->settings->forOwner($this->firstOwner)[0]->id;
	}


	public function testUniquePerOwner(): void
	{
		$second = $this->settings->forOwner($this->secondOwner);
		Assert::count(1, $this->settings->forOwner($this->firstOwner));
		Assert::count(1, $second);
		Assert::notSame($this->mailboxId, $second[0]->id);
	}


	public function testPasswordChangeKeepsCursor(): void
	{
		$this->db->query('UPDATE mailboxes SET last_uid=42 WHERE id=?', $this->mailboxId);
		$this->settings->save($this->firstOwner, '127.0.0.1', 'test@example.org', 'changed-password', 'inbox');
		$row = $this->db->fetch('SELECT * FROM mailboxes WHERE id=?', $this->mailboxId);
		Assert::same(42, $row->last_uid);
		Assert::notContains('changed-password', $row->ciphertext);
		Assert::same('changed-password', $this->settings->decrypt(Mailbox::fromRow($row))['password']);
	}


	public function testEditingFolderCreatesNewCursorAndKeepsPreviousHistory(): void
	{
		$this->settings->setEnabled($this->firstOwner, $this->mailboxId, false);
		$this->db->query('UPDATE mailboxes SET last_uid=42, uidvalidity=7 WHERE id=?', $this->mailboxId);
		$this->db->query('INSERT INTO import_messages ?', [
			'user_id' => $this->firstOwner, 'delivery_key' => random_bytes(32), 'mailbox_id' => $this->mailboxId,
			'source' => 'imap', 'outcome' => 'needs_review',
		]);
		$this->settings->edit($this->firstOwner, $this->mailboxId, '127.0.0.1', 'test@example.org', '', 'Other');

		$repository = $this->container->getByType(MailboxRepository::class);
		Assert::null($repository->owned($this->firstOwner, $this->mailboxId));
		[$new] = $repository->forOwner($this->firstOwner);
		Assert::same(0, $new->lastUid);
		Assert::null($new->uidValidity);
		Assert::false($new->enabled);
		Assert::same('synthetic-password', $this->settings->decrypt($new)['password']);
		Assert::same($this->mailboxId, $this->db->fetchField('SELECT mailbox_id FROM import_messages WHERE user_id=?', $this->firstOwner));
	}


	public function testEditingToAnExistingMailboxDoesNotReplaceEitherConnection(): void
	{
		$this->settings->save($this->firstOwner, '127.0.0.1', 'test@example.org', 'other-password', 'Archive');
		Assert::exception(fn() => $this->settings->edit($this->firstOwner, $this->mailboxId,
			'127.0.0.1', 'test@example.org', 'changed-password', 'Archive'), DomainException::class, 'Tuto schránku a složku už máte připojenou.');

		$repository = $this->container->getByType(MailboxRepository::class);
		[$first, $other] = $repository->forOwner($this->firstOwner);
		Assert::same($this->mailboxId, $first->id);
		Assert::same('synthetic-password', $this->settings->decrypt($first)['password']);
		Assert::same('other-password', $this->settings->decrypt($other)['password']);
	}


	public function testDifferentServerRequiresPassword(): void
	{
		Assert::exception(fn() => $this->settings->edit($this->firstOwner, $this->mailboxId,
			'imap.example.org', 'test@example.org', '', 'INBOX'), DomainException::class, 'Při změně serveru nebo e-mailové adresy zadejte heslo.');
		Assert::same('127.0.0.1', $this->settings->getFormDefaults($this->firstOwner, $this->mailboxId)['host']);
	}


	public function testRollbackCursor(): void
	{
		$this->db->query('UPDATE mailboxes SET last_uid=42 WHERE id=?', $this->mailboxId);
		$repository = $this->container->getByType(MailboxRepository::class);
		$box = $repository->enabledMailbox($this->firstOwner, $this->mailboxId);
		Assert::exception(
			fn() => $repository->processUid($box, 43, static fn() => throw new DomainException('synthetic_failure')),
			DomainException::class,
			'synthetic_failure',
		);
		Assert::same(42, $repository->enabledMailbox($this->firstOwner, $box->id)->lastUid);
	}


	public function testFailureIsScopedToMailbox(): void
	{
		$second = $this->settings->forOwner($this->secondOwner);
		$repository = $this->container->getByType(MailboxRepository::class);
		$box = $repository->enabledMailbox($this->firstOwner, $this->mailboxId);
		$runner = $this->container->getByType(ImapImportRunner::class);
		Assert::exception(fn() => $runner->checkMailbox($this->secondOwner, $box->id), DomainException::class);
		Assert::exception(fn() => $runner->checkMailbox($this->firstOwner, $box->id), RuntimeException::class, 'imap_import_failed');
		Assert::notNull($this->settings->forOwner($this->firstOwner)[0]->lastErrorCode);
		Assert::null($this->db->fetchField('SELECT last_attempt_at FROM mailboxes WHERE id=?', $second[0]->id));
	}


	/** @dataProvider executionLimits */
	public function testImportUsesTheCurrentExecutionLimit(int $limit, float $elapsed, bool $attempted): void
	{
		$runner = $this->container->getByType(ImapImportRunner::class);
		$originalLimit = (string) ini_get('max_execution_time');
		$originalStart = $_SERVER['REQUEST_TIME_FLOAT'] ?? null;
		try {
			ini_set('max_execution_time', (string) $limit);
			$_SERVER['REQUEST_TIME_FLOAT'] = microtime(true) - $elapsed;
			if ($attempted) {
				Assert::exception(fn() => $runner->checkMailbox($this->firstOwner, $this->mailboxId), RuntimeException::class, 'imap_import_failed');
				Assert::notNull($this->db->fetchField('SELECT last_attempt_at FROM mailboxes WHERE id=?', $this->mailboxId));
			} else {
				Assert::same(0, $runner->checkMailbox($this->firstOwner, $this->mailboxId));
				Assert::null($this->db->fetchField('SELECT last_attempt_at FROM mailboxes WHERE id=?', $this->mailboxId));
			}
		} finally {
			ini_set('max_execution_time', $originalLimit);
			if ($originalStart === null) {
				unset($_SERVER['REQUEST_TIME_FLOAT']);
			} else {
				$_SERVER['REQUEST_TIME_FLOAT'] = $originalStart;
			}
		}
	}


	protected function executionLimits(): array
	{
		return [
			'short and partly spent' => [5, 3.0, false],
			'higher with time remaining' => [40, 22.0, true],
			'unlimited PHP' => [0, 100.0, true],
		];
	}


	public function testDisableAndRestore(): void
	{
		$this->db->query('UPDATE mailboxes SET last_uid=42 WHERE id=?', $this->mailboxId);
		$repository = $this->container->getByType(MailboxRepository::class);
		$box = $repository->enabledMailbox($this->firstOwner, $this->mailboxId);
		$runner = $this->container->getByType(ImapImportRunner::class);
		$this->settings->setEnabled($this->secondOwner, $this->mailboxId, false);
		Assert::true($this->settings->forOwner($this->firstOwner)[0]->enabled);
		$this->settings->setEnabled($this->firstOwner, $this->mailboxId, false);
		Assert::exception(fn() => $runner->checkMailbox($this->firstOwner, $box->id), DomainException::class);
		Assert::false($this->settings->forOwner($this->firstOwner)[0]->enabled);
		$this->settings->setEnabled($this->firstOwner, $this->mailboxId, true);
		Assert::true($this->settings->forOwner($this->firstOwner)[0]->enabled);
		Assert::same(42, $this->db->fetchField('SELECT last_uid FROM mailboxes WHERE id=?', $box->id));
	}


	public function testDeleteOnlyOwned(): void
	{
		$second = $this->settings->forOwner($this->secondOwner);
		$this->settings->delete($this->secondOwner, $this->mailboxId);
		$this->settings->delete($this->secondOwner, $second[0]->id);
		Assert::count(1, $this->settings->forOwner($this->firstOwner));
		Assert::same([], $this->settings->forOwner($this->secondOwner));
	}
}

(new MailboxServiceTest)->run();
