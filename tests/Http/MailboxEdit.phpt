<?php
declare(strict_types=1);

/** @testCase */

use DuckTracking\Model\Email\Inbound\{MailboxRepository, MailboxService};
use Tester\Assert;
use Tester\DomQuery;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';

final class MailboxEditTest extends HttpTestCase
{
	private const Password = 'synthetic-mailbox-password';
	private MailboxService $settings;
	private int $mailboxId;


	protected function setUp(): void
	{
		parent::setUp();
		$this->settings = $this->container->getByType(MailboxService::class);
		$this->mailboxId = $this->createMailbox($this->owner);
		$this->browser->login($this->accounts);
	}

	public function testMailboxActionsAreInsideTheDropdown(): void
	{
		[$status, $html] = $this->browser->request(null, '/settings/mail');
		Assert::same(200, $status);
		[$menu] = DomQuery::fromHtml($html)->find('.dropdown-menu');
		[$check] = $menu->find('form button');
		Assert::contains('Zkontrolovat', (string) $check);
		Assert::contains($this->editUrl($this->mailboxId), (string) $menu->a['href']);
		Assert::count(2, $menu->find('form[method="post"]'));
		Assert::count(1, $menu->find('button[data-bs-target="#delete-mailbox"]'));
	}

	public function testEditFormShowsConnectionDetailsAndNeverPrefillsPassword(): void
	{
		[$status, $html] = $this->browser->request(null, $this->editUrl($this->mailboxId));
		Assert::same(200, $status);
		Assert::contains('<title>Upravit schránku IMAP · DuckTracking</title>', $html);
		$page = DomQuery::fromHtml($html);
		Assert::same('imap.example.org', (string) $page->find('input[name="host"]')[0]['value']);
		Assert::same('inbox@example.org', (string) $page->find('input[name="username"]')[0]['value']);
		Assert::same('INBOX', (string) $page->find('input[name="folder"]')[0]['value']);
		Assert::same('', (string) $page->find('input[name="password"]')[0]['value']);
		Assert::notContains(self::Password, $html);
	}

	public function testPasswordCanChangeWithoutLosingCursor(): void
	{
		$this->connection->query('UPDATE mailboxes SET last_uid=42, uidvalidity=7 WHERE id=?', $this->mailboxId);
		Assert::same(303, $this->browser->request($this->form('new-synthetic-password'), $this->editUrl($this->mailboxId))[0]);
		$repository = $this->container->getByType(MailboxRepository::class);
		$box = $repository->owned($this->owner, $this->mailboxId);
		Assert::same(42, $box->lastUid);
		Assert::same(7, $box->uidValidity);
		Assert::same('new-synthetic-password', $this->settings->decrypt($box)['password']);
	}

	public function testForeignMailboxAndCrossSiteSubmissionAreRejected(): void
	{
		$url = $this->editUrl($this->createMailbox($this->otherOwner));
		Assert::same(404, $this->browser->request(null, $url)[0]);
		Assert::same(404, $this->browser->request($this->form('new-synthetic-password'), $url)[0]);
		Assert::same(403, $this->browser->request($this->form('new-synthetic-password'), $this->editUrl($this->mailboxId), 'cross-site')[0]);
	}

	private function createMailbox(int $owner): int
	{
		$this->settings->save($owner, 'imap.example.org', 'inbox@example.org', self::Password, 'INBOX');
		return $this->settings->forOwner($owner)[0]->id;
	}

	private function editUrl(int $id): string
	{
		return "/settings/mail/mailboxes/$id/edit";
	}

	private function form(string $password): array
	{
		return ['_do' => 'mailbox-submit', 'submit' => 'Uložit schránku', 'username' => 'inbox@example.org',
			'host' => 'imap.example.org', 'folder' => 'INBOX', 'password' => $password];
	}
}

(new MailboxEditTest)->run();
