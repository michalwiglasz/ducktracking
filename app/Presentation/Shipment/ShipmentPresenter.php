<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Shipment;

use DomainException;
use DuckTracking\Model\Email\{EmailImport, ImportOutcome, NoticeIgnored};
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Notification\{NotificationDeliveryService, NotificationKind};
use DuckTracking\Model\Shipment\{PickupCredentialService, Shipment, ShipmentEventService, ShipmentRepository, ShipmentService, ShipmentStatus};
use DuckTracking\Presentation\Accessory\QrRenderer;
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;

final class ShipmentPresenter extends BasePresenter
{
	private ?int $editId = null;

	public function __construct(
		private CarrierRegistry $carriers,
		private ShipmentEventService $events,
		private ShipmentRepository $shipments,
		private ShipmentService $service,
		private PickupCredentialService $codes,
		private EmailImport $emailImport,
		private QrRenderer $qr,
		private NotificationDeliveryService $notifications,
	) {}

	protected function startup(): void
	{
		parent::startup();
		if (!$this->getUser()->isLoggedIn()) {
			$id = $this->getParameter('id');
			if ($this->getAction() === 'detail' && $this->getHttpRequest()->isMethod('GET')
				&& is_numeric($id) && (int) $id > 0) {
				$returnTo = $this->getSession('DuckTracking.ShipmentLoginReturn');
				$returnTo->set('shipmentId', (int) $id);
				$returnTo->setExpiration('+10 minutes', 'shipmentId');
			}
			$this->redirect('Sign:default');
		}
	}

	protected function beforeRender(): void
	{
		parent::beforeRender();

		$tz = new \DateTimeZone('Europe/Prague');
		$now = new \DateTimeImmutable('now', $tz);
		$today = $now->setTime(0, 0);
		$this->template->now = $now;
		$this->template->testNotificationKinds = $this->notifications->allowsTestDeliveries() ? NotificationKind::cases() : [];

		$this->template->addFilter('pragueDateTime', static fn(\DateTimeInterface $utc): string =>
			\DateTimeImmutable::createFromInterface($utc)->setTimezone($tz)->format('j. n. Y H:i'));
		$this->template->addFilter('pragueDate', static fn(\DateTimeInterface $utc): string =>
			\DateTimeImmutable::createFromInterface($utc)->setTimezone($tz)->format('j. n. Y'));
		$this->template->addFilter('pragueTime', static fn(\DateTimeInterface $utc): string =>
			\DateTimeImmutable::createFromInterface($utc)->setTimezone($tz)->format('H:i'));
		$this->template->addFilter('pragueDayUntil', static fn(\DateTimeInterface $utc): string =>
			['do pondělí', 'do úterý', 'do středy', 'do čtvrtka', 'do pátku', 'do soboty', 'do neděle'][
				(int) \DateTimeImmutable::createFromInterface($utc)->setTimezone($tz)->format('N') - 1
			]);
		$this->template->addFilter('pragueDaysRemaining', static fn(\DateTimeInterface $deadline): int =>
			(int) $today->diff(\DateTimeImmutable::createFromInterface($deadline)->setTimezone($tz)->setTime(0, 0))->format('%r%a'));
		$this->template->addFilter('pragueDaysRemainingString', static function(int|\DateTimeInterface $deadline) use ($today, $tz): string {
			$days = is_int($deadline)
				? $deadline
				: (int) $today->diff(\DateTimeImmutable::createFromInterface($deadline)->setTimezone($tz)->setTime(0, 0))->format('%r%a');
			if ($days < -2) {
				$days = abs($days);
				return "před $days dny";
			} elseif ($days === -2) {
				return 'předevčírem';
			} elseif ($days === -1) {
				return 'včera';
			} elseif ($days === 0) {
				return 'dnes';
			} elseif ($days === 1) {
				return 'zítra';
			} elseif ($days <= 4) {
				return "za $days dny";
			}
			return "za $days dní";
		});
	}

	public function renderDefault(): void
	{
		$this->template->hasCodes = false;
		$sections = ['K vyzvednutí' => [], 'Ve zpracování' => [], 'Zmeškané' => [], 'Nedávno doručené' => []];
		foreach ($this->shipments->overview((int) $this->getUser()->getId()) as $row) {
			$this->template->hasCodes = $this->template->hasCodes || $row->hasCode();
			$section = match ($row->status) {
				ShipmentStatus::ReadyForPickup => $row->hasMissedPickup($this->template->now) ? 'Zmeškané' : 'K vyzvednutí',
				ShipmentStatus::Delivered => 'Nedávno doručené',
				ShipmentStatus::Cancelled => 'Nedávno stornované',
				default => 'Ve zpracování',
			};
			$sections[$section][] = $row;
		}
		$this->template->sections = $sections;
	}

	public function actionImport(): void
	{
		$this->template->importError = null;
		if ($this->getHttpRequest()->isMethod('GET')) {
			return;
		}
		$this->requirePost();
		$file = $this->getHttpRequest()->getFile('email');
		try {
			if (!$file || !$file->isOk() || $file->getSize() > EmailImport::MAX_BYTES
				|| strtolower(pathinfo($file->getUntrustedName(), PATHINFO_EXTENSION)) !== 'eml') {
				throw new DomainException('Vyberte jeden soubor .eml o velikosti nejvýše 2 MB.');
			}
			$contents = $file->getContents();
			if ($contents === null || $contents === '') {
				throw new DomainException('Soubor je prázdný nebo jej nelze přečíst.');
			}
			$result = $this->emailImport->import((int) $this->getUser()->getId(), $contents);
		} catch (NoticeIgnored $e) {
			$this->flashMessage($e->getMessage(), 'info');
			$this->redirect('default');
		} catch (DomainException $e) {
			$this->template->importError = $e->getMessage();
			return;
		}
		$carrier = $this->carriers->get($result->carrier)->label;
		$shipment = $result->sender ? "$result->sender - $result->trackingNumber ($carrier)" : "$carrier $result->trackingNumber";
		$this->flashMessage(match ($result->outcome) {
			ImportOutcome::Created => "Zásilka $shipment byla přidána.",
			ImportOutcome::Updated => "Zásilka $shipment byla aktualizována.",
			ImportOutcome::AlreadyImported => "Toto avízo už je u zásilky $shipment uložené.",
		});
		if ($result->shipmentId) {
			$this->redirect('detail', $result->shipmentId);
		} else {
			$this->redirect('default');
		}
	}

	public function renderArchive(): void
	{
		$this->template->rows = $this->shipments->archive((int) $this->getUser()->getId());
	}

	public function renderDetail(int $id): void
	{
		$this->template->row = $this->owned($id);
		$this->template->history = $this->events->history((int) $this->getUser()->getId(), $id);
	}

	public function renderCode(int $id): void
	{
		$this->template->row = $this->owned($id);
	}

	public function actionCodes(?int $shipmentId = null): void
	{
		$this->requirePost();
		$owner = (int) $this->getUser()->getId();
		if ($shipmentId === null) {
			$this->sendJson((object) $this->codes->activeForOwner($owner));
		}
		try {
			$this->sendJson((object) [$shipmentId => $this->codes->reveal($owner, $shipmentId)]);
		} catch (DomainException) {
			$this->sendJson((object) []);
		}
	}

	public function actionPickupQr(int $id): void
	{
		$this->requirePost();
		$shipment = $this->owned($id);
		if (!$shipment->carrier->pickupQrCodeAvailable($shipment)) {
			$this->error('Výdejní QR kód není k dispozici.');
		}

		if ($shipment->carrier::PickupQrCodeNeedsPickupCode) {
			try {
				$code = $this->codes->reveal((int) $this->getUser()->getId(), $id);
			} catch (DomainException) {
				$this->error('Výdejní QR kód není k dispozici.');
			}
		} else {
			$code = null;
		}
		$contents = $shipment->carrier->pickupQrCodeContents($shipment, $code);
		if ($contents === null || $contents === '') {
			$this->error('Výdejní QR kód není k dispozici.');
		}

		$this->sendJson([
			'code' => $code ?? $contents,
			'image' => $this->qr->render($contents, $shipment->carrier::PickupQrCodeErrorCorrectionLevel),
		]);
	}

	public function actionEdit(int $id): void
	{
		$this->editId = $id;
		$this['shipment']->setDefaults($this->owned($id)->getFormDefaults());
		$this->template->id = $id;
	}

	public function actionReceive(int $id): void
	{
		$this->requirePost();
		try {
			$shipment = $this->service->receive((int) $this->getUser()->getId(), $id);
			$this->flashMessage("Zásilka {$shipment->getDescription()} byla převzata.");
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}
		$this->redirect('default');
	}

	public function actionUndo(int $id): void
	{
		$this->requirePost();
		try {
			$shipment = $this->service->undoReceipt((int) $this->getUser()->getId(), $id);
			$this->flashMessage("Zásilka {$shipment->getDescription()} byla vrácena do stavu před převzetím.");
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}
		$this->redirect('default');
	}

	public function actionTestNotification(int $id): void
	{
		if (!$this->notifications->allowsTestDeliveries()) {
			$this->error();
		}
		$this->requirePost();
		$value = $this->getHttpRequest()->getPost('kind');
		$kind = is_string($value) ? NotificationKind::tryFrom($value) : null;
		if ($kind === null) {
			$this->error('Neznámý typ oznámení.', 400);
		}
		try {
			$ids = $this->notifications->enqueueTest((int) $this->getUser()->getId(), $id, $kind);
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}
		if ($ids === []) {
			$this->flashMessage('K účtu zatím není připojené žádné zařízení.');
		} else {
			$report = $this->notifications->dispatch($ids);
			$this->flashMessage(sprintf('Zkušební oznámení „%s“ bylo zařazeno pro %d zařízení. Push služba nyní přijala %d, trvale selhalo %d.',
				$kind->label(), count($ids), $report->sent, $report->failed));
		}
		$this->redirect('detail', $id);
	}

	public function actionDelete(int $id): void
	{
		$this->requirePost();
		try {
			$shipment = $this->service->delete((int) $this->getUser()->getId(), $id);
			$this->flashMessage("Zásilka {$shipment->getDescription()} byla smazána.");
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}
		$this->redirect('default');
	}

	private function owned(int $id): Shipment
	{
		try {
			return $this->shipments->owned((int) $this->getUser()->getId(), $id);
		} catch (DomainException $e) {
			$this->error($e->getMessage(), 404);
		}
	}

	protected function createComponentShipment(): Form
	{
		if (!in_array($this->getAction(), ['add', 'edit'], true)) {
			$this->error();
		}
		$form = $this->form();
		$form->addSelect('carrier', 'Dopravce', $this->carriers->labels())->setRequired()->setOption('description', 'Povinné');
		$form->addText('reference', 'Číslo zásilky nebo objednávky')->setMaxLength(100)->setRequired()->setOption('description', 'Povinné');
		$form->addText('sender', 'Odesílatel')->setMaxLength(255);
		$form->addText('label', 'Vlastní popisek')->setMaxLength(255);
		$form->addText('pin', 'Výdejní kód')->setMaxLength(128);
		$form->addText('tracking_url', 'Odkaz na sledování')->setMaxLength(2048);
		$this->addSubmitButton($form, $this->editId ? 'Uložit změny' : 'Přidat zásilku', $this->editId ? 'floppy' : 'plus-lg');
		$form->onSuccess[] = function (Form $form, array $values): void {
			try {
				$id = $this->service->saveWithReference((int) $this->getUser()->getId(), $this->editId, $values);
			} catch (DomainException $e) {
				$form->addError($e->getMessage());
				return;
			}
			$this->redirect('detail', $id);
		};
		return $form;
	}
}
