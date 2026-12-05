<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Mail;

use DateTimeZone;
use DomainException;
use DuckTracking\Model\Email\Inbound\AutomaticEmailImport;
use DuckTracking\Model\Email\Inbound\ImapImportRunner;
use DuckTracking\Model\Email\Inbound\MailboxSettings;
use DuckTracking\Model\Email\Inbound\AllowedForwarders;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;
use Nette\Utils\Paginator;

final class MailPresenter extends BasePresenter
{
	public function __construct(private AllowedForwarders $forwarders, private MailboxSettings $mailboxes, private ImapImportRunner $runner, private AutomaticEmailImport $import)
	{
	}


	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect('Sign:default');
		}
	}


	public function renderDefault(): void
	{
		$owner = (int) $this->getUser()->getId();
		$this->template->mailboxes = $this->mailboxes->forOwner($owner);
		$this->template->addresses = $this->forwarders->addresses((int) $this->getUser()->getId());
	}


	public function renderHistory(int $page = 1): void
	{
		$owner = (int) $this->getUser()->getId();
		$pages = (new Paginator)->setItemsPerPage(25)->setItemCount($this->import->countMessages($owner))->setPage(max(1, $page));
		$this->template->messages = $this->import->getHistory($owner, $pages->getItemsPerPage(), $pages->getOffset());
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
		$form->addText('host', 'Server IMAP')->setDefaultValue('imap.seznam.cz')->setRequired();
		$form->addEmail('username', 'E-mailová adresa IMAP schránky')->setRequired();
		$form->addPassword('password', 'Heslo pro poštovní aplikaci')->setRequired();
		$form->addText('folder', 'Složka')->setDefaultValue('INBOX')->setRequired();
		$this->addSubmitButton($form, 'Uložit schránku', 'envelope');
		$form->onSuccess[] = function (Form $form, \stdClass $values): void {
			try {
				$this->mailboxes->save((int) $this->getUser()->getId(), $values->host, $values->username, $values->password, $values->folder);
			} catch (DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->redirect('default');
		};
		return $form;
	}


	public function actionCheck(int $id): void
	{
		$this->requirePost();
		try {
			$count = $this->runner->checkMailbox((int) $this->getUser()->getId(), $id);
			$message = match ($count) {
				null => 'Právě probíhá jiná kontrola pošty. Zkuste to za chvíli.',
				0 => 'Ve schránce nejsou nové zprávy.',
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
