<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Mail;

use DateTimeZone;
use DomainException;
use DuckTracking\Model\Email\EmailParser;
use DuckTracking\Model\Email\Inbound\ImportedMessageService;
use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use DuckTracking\Model\Email\Inbound\MailboxService;
use DuckTracking\Model\Email\Inbound\AllowedForwarderService;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\Responses\TextResponse;
use Nette\Application\UI\Form;
use Nette\Utils\Paginator;

final class MailPresenter extends BasePresenter
{
	private ?int $editMailboxId = null;

	public function __construct(
		private AllowedForwarderService $forwarders,
		private MailboxService $mailboxes,
		private ImapImportRunner $runner,
		private ImportedMessageService $import,
		private EmailParser $emailParser,
		private bool $notificationsEnabled,
	) {}


	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect('Sign:default');
		}
	}


	protected function beforeRender(): void
	{
		parent::beforeRender();
		$this->template->currentSettingsTab = 'mail';
		$this->template->notificationsEnabled = $this->notificationsEnabled;
	}


	public function renderDefault(): void
	{
		$owner = (int) $this->getUser()->getId();
		$this->template->mailboxes = $this->mailboxes->forOwner($owner);
		$this->template->addresses = $this->forwarders->addresses($owner);
		$this->template->noticeSenders = $this->emailParser->supportedSenders();
	}


	public function actionContact(): void
	{
		$lines = ['BEGIN:VCARD', 'VERSION:3.0', 'N:DuckTracking – avíza;;;;', 'FN:DuckTracking – avíza'];
		foreach ($this->emailParser->supportedSenders() as $sender) {
			$lines[] = 'EMAIL;TYPE=INTERNET:' . $sender->address;
		}
		$lines[] = 'END:VCARD';

		$this->getHttpResponse()->setContentType('text/vcard', 'utf-8');
		$this->getHttpResponse()->setHeader('Content-Disposition', 'attachment; filename="ducktracking-aviza.vcf"');
		$this->sendResponse(new TextResponse(implode("\r\n", $lines) . "\r\n"));
	}


	public function renderHistory(int $page = 1): void
	{
		$owner = (int) $this->getUser()->getId();
		$pages = (new Paginator)->setItemsPerPage(25)->setItemCount($this->import->countMessages($owner))->setPage(max(1, $page));
		$labels = array_column($this->mailboxes->forOwner($owner), 'label', 'id');
		$groups = [];
		foreach ($this->import->getHistory($owner, $pages->getItemsPerPage(), $pages->getOffset()) as $message) {
			$key = $message->source . '/' . $message->mailboxId;
			if (!isset($groups[$key])) {
				$title = strtoupper($message->source);
				if ($message->mailboxId !== null) {
					$title .= ' · ' . ($labels[$message->mailboxId] ?? "Odebraná schránka #$message->mailboxId");
				} elseif ($message->source === 'imap') {
					$title .= ' · Neurčená schránka';
				}
				$groups[$key] = ['title' => $title, 'messages' => []];
			}
			$groups[$key]['messages'][] = $message;
		}
		$this->template->groups = $groups;
		$this->template->pages = $pages;
		$this->template->timezone = new DateTimeZone('Europe/Prague');
	}


	protected function createComponentForwarder(): Form
	{
		$form = $this->form();
		$form->addEmail('address', 'E-mailová adresa')->setRequired()->setMaxLength(254)->setHtmlAttribute('autocomplete', 'email');
		$this->addSubmitButton($form, 'Povolit adresu', 'plus-lg');
		$form->onSuccess[] = function (Form $form, \stdClass $values): void {
			try {
				$this->forwarders->add((int) $this->getUser()->getId(), $values->address);
			} catch (DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->redirect('default');
		};
		return $form;
	}


	protected function createComponentMailbox(): Form
	{
		$form = $this->form();
		$form->addEmail('username', 'E-mailová adresa')->setRequired()->setMaxLength(254);
		$form->addText('host', 'Server IMAP')->setDefaultValue('imap.seznam.cz')->setRequired()->setMaxLength(253);
		$password = $form->addPassword('password', 'Heslo pro IMAP')->setMaxLength(2048)->setHtmlAttribute('autocomplete', 'new-password');
		if ($this->editMailboxId === null) {
			$password->setRequired();
		} else {
			$password->setOption('description', 'Prázdné pole zachová heslo. Při změně serveru nebo adresy zadejte heslo znovu.');
		}
		$form->addText('folder', 'Složka')->setDefaultValue('INBOX')->setRequired();
		$this->addSubmitButton($form, 'Uložit schránku', 'envelope');
		$form->onSuccess[] = function (Form $form, \stdClass $values): void {
			$owner = (int) $this->getUser()->getId();
			try {
				if ($this->editMailboxId === null) {
					$this->mailboxes->save($owner, $values->host, $values->username, $values->password, $values->folder);
				} else {
					$this->mailboxes->edit($owner, $this->editMailboxId, $values->host, $values->username, $values->password, $values->folder);
					$this->flashMessage('Nastavení schránky bylo uloženo.');
				}
			} catch (DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->redirect('default');
		};
		return $form;
	}


	public function actionEditMailbox(int $id): void
	{
		try {
			$defaults = $this->mailboxes->getFormDefaults((int) $this->getUser()->getId(), $id);
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}
		$this->editMailboxId = $id;
		$this['mailbox']->setDefaults($defaults);
	}


	public function actionCheck(int $id): void
	{
		$this->requirePost();
		try {
			$count = $this->runner->checkMailbox((int) $this->getUser()->getId(), $id);
			$message = match ($count) {
				null => 'Právě probíhá jiná kontrola pošty. Zkuste to za chvíli.',
				0 => 'Ve schránce nejsou nové zprávy ani dostupná avíza k opakování.',
				default => "Počet zpracovaných zpráv: $count.",
			};
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		} catch (\RuntimeException) {
			$message = 'Kontrola schránky selhala. Zkuste to znovu nebo ověřte nastavení IMAP.';
		}
		$this->flashMessage($message);
		$this->redirect('default');
	}


	public function actionSetEnabled(int $id, bool $enabled): void
	{
		$this->requirePost();
		$this->mailboxes->setEnabled((int) $this->getUser()->getId(), $id, $enabled);
		$this->redirect('default');
	}


	public function actionDelete(int $id): void
	{
		$this->requirePost();
		$this->mailboxes->delete((int) $this->getUser()->getId(), $id);
		$this->redirect('default');
	}


	public function actionRemove(): void
	{
		$this->requirePost();
		$address = $this->getHttpRequest()->getPost('address');
		if (!is_string($address)) {
			$this->error('Chybí adresa.', 400);
		}
		$this->forwarders->remove((int) $this->getUser()->getId(), $address);
		$this->redirect('default');
	}
}
