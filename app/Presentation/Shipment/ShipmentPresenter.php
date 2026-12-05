<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Shipment;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use DomainException;
use DuckTracking\Model\Email\{EmailImport, ImportOutcome};
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Shipment\{PickupCodes, Shipment, ShipmentRepository, ShipmentService, ShipmentStatus};
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;

final class ShipmentPresenter extends BasePresenter
{
    private ?int $editId = null;

    public function __construct(
        private CarrierRegistry $carriers,
        private ShipmentRepository $shipments,
        private ShipmentService $service,
        private PickupCodes $codes,
        private EmailImport $emailImport,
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

        $tz = new \DateTimeZone('Europe/Prague');
        $now = new \DateTimeImmutable('now', $tz);
        $today = $now->setTime(0, 0);
        $this->template->now = $now;

        $this->template->addFilter('pragueTime', static fn(\DateTimeInterface $utc): string =>
            \DateTimeImmutable::createFromInterface($utc)->setTimezone($tz)->format('j. n. Y H:i'));
        $this->template->addFilter('pragueDayUntil', static fn(\DateTimeInterface $utc): string =>
            ['do pondělí', 'do úterý', 'do středy', 'do čtvrtka', 'do pátku', 'do soboty', 'do neděle'][
                (int) \DateTimeImmutable::createFromInterface($utc)->setTimezone($tz)->format('N') - 1
            ]);
        $this->template->addFilter('pragueDaysRemaining', static fn(\DateTimeInterface $deadline): int =>
            (int) $today->diff(\DateTimeImmutable::createFromInterface($deadline)->setTimezone($tz)->setTime(0, 0))->format('%r%a'));
    }

    public function renderDefault(): void
    {
        $this->template->hasCodes = false;
        $sections = ['K vyzvednutí' => [], 'Ve zpracování' => [], 'Zmeškané' => [], 'Nedávno doručené' => []];
        foreach ($this->shipments->overview((int) $this->getUser()->getId()) as $row) {
            $this->template->hasCodes = $this->template->hasCodes || $row->codeMask !== null;
            $section = match ($row->status) {
                ShipmentStatus::ReadyForPickup => $row->hasMissedPickup($this->template->now) ? 'Zmeškané' : 'K vyzvednutí',
                ShipmentStatus::Delivered => 'Nedávno doručené',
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
        $this->redirect('default');
    }

    public function renderArchive(): void
    {
        $this->template->rows = $this->shipments->archive((int) $this->getUser()->getId());
    }

    public function renderDetail(int $id): void
    {
        $this->template->row = $this->owned($id);
        $this->template->history = $this->shipments->history((int) $this->getUser()->getId(), $id);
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
		if (!$shipment->carrier::SupportsPickupQrCode || $shipment->codeMask === null) {
			$this->error();
		}

		try {
			$code = $this->codes->reveal((int) $this->getUser()->getId(), $id);
		} catch (DomainException) {
			$this->error();
		}
		$contents = $shipment->carrier->pickupQrCodeContents($code);
		if ($contents === null || $contents === '') {
			$this->error();
		}

		$writer = new Writer(new ImageRenderer(new RendererStyle(256), new SvgImageBackEnd));
		$this->sendJson([
			'code' => $code,
			'image' => 'data:image/svg+xml;base64,' . base64_encode($writer->writeString($contents, 'UTF-8', ErrorCorrectionLevel::M())),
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
        $form->addText('tracking_number', 'Číslo zásilky')->setMaxLength(100)->setOption('description', 'Povinné všude kromě Alzy');
        $form->addText('order_reference', 'Číslo objednávky')->setMaxLength(100)->setOption('description', 'U Alzy lze zadat místo čísla zásilky');
        $form->addText('sender', 'Odesílatel')->setMaxLength(255);
        $form->addText('label', 'Vlastní popisek')->setMaxLength(255);
        $form->addText('pin', 'Výdejní kód')->setMaxLength(128);
        $form->addText('tracking_url', 'Odkaz na sledování')->setMaxLength(2048);
        $this->addSubmitButton($form, $this->editId ? 'Uložit změny' : 'Přidat zásilku', $this->editId ? 'floppy' : 'plus-lg');
        $form->onSuccess[] = function (Form $form, array $values): void {
            try {
                $id = $this->service->save((int) $this->getUser()->getId(), $this->editId, $values);
            } catch (DomainException $e) {
                $form->addError($e->getMessage());
                return;
            }
            $this->redirect('detail', $id);
        };
        return $form;
    }
}
