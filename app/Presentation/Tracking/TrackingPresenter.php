<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Tracking;

use DateTimeZone;
use DomainException;
use DuckTracking\Model\Tracking\{ShipmentTrackingCheckService, TrackingCheckOutcome, TrackingRunner};
use DuckTracking\Presentation\BasePresenter;
use Nette\Utils\Paginator;

final class TrackingPresenter extends BasePresenter
{
	public function __construct(
		private ShipmentTrackingCheckService $checks,
		private TrackingRunner $runner,
		private bool $notificationsEnabled,
	) {}


	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn()) {
			$this->redirect('Sign:default');
		}
	}


	public function renderDefault(int $page = 1): void
	{
		$owner = (int) $this->getUser()->getId();
		$pages = (new Paginator)->setItemsPerPage(25)->setItemCount($this->checks->countForOwner($owner))->setPage(max(1, $page));
		$this->template->pages = $pages;
		$this->template->checks = $this->checks->forOwner($owner, $pages->getItemsPerPage(), $pages->getOffset());
		$this->template->timezone = new DateTimeZone('Europe/Prague');
		$this->template->currentSettingsTab = 'tracking';
		$this->template->notificationsEnabled = $this->notificationsEnabled;
	}


	public function actionCheck(int $id, int $page = 1): void
	{
		$this->requirePost();
		try {
			$outcome = $this->runner->checkShipment((int) $this->getUser()->getId(), $id);
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}

		$message = match ($outcome) {
			TrackingCheckOutcome::Checked => 'Kontrola zásilky proběhla úspěšně.',
			TrackingCheckOutcome::Failed => 'Kontrola zásilky selhala. Výsledek najdete v přehledu sledování.',
			TrackingCheckOutcome::Skipped => 'Kontrola byla přeskočena, protože se mezitím změnila zásilka.',
			TrackingCheckOutcome::TimedOut => 'Na dokončení kontroly nezbyl čas. Zkuste to znovu.',
			TrackingCheckOutcome::Busy => 'Právě probíhá jiná kontrola zásilek. Zkuste to za chvíli.',
			TrackingCheckOutcome::CoolingDown => 'Dopravce dočasně omezuje kontroly. Zkuste to později.',
		};
		$this->flashMessage($message, $outcome === TrackingCheckOutcome::Checked ? 'success' : 'warning');
		$this->redirect('default', ['page' => max(1, $page)]);
	}
}
