<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Shipment;

use DomainException;
use DuckTracking\Model\Email\{EmailImport, ImportOutcome};
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Shipment\{PickupCodes, ShipmentRepository, ShipmentService, ShipmentStatus};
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
        $this->template->addFilter('pragueTime', static fn(\DateTimeInterface $utc): string =>
            \DateTimeImmutable::createFromInterface($utc)->setTimezone(new \DateTimeZone('Europe/Prague'))->format('j. n. Y H:i'));
        $this->template->addFilter('pragueDayUntil', static fn(\DateTimeInterface $utc): string =>
            ['do pondělí', 'do úterý', 'do středy', 'do čtvrtka', 'do pátku', 'do soboty', 'do neděle'][
                (int) \DateTimeImmutable::createFromInterface($utc)->setTimezone(new \DateTimeZone('Europe/Prague'))->format('N') - 1
            ]);
        $this->template->addFilter('pragueDaysRemaining', static fn(\DateTimeInterface $utc): string =>
            (string) max(0, (int) \DateTimeImmutable::createFromInterface($utc)->setTimezone(new \DateTimeZone('Europe/Prague'))->diff(new \DateTimeImmutable('now', new \DateTimeZone('Europe/Prague')))->format('%a')));
        $this->template->addFunction('trackingUrl', fn(\Nette\Database\Row $row): ?string =>
            $this->carriers->get($row->carrier)->trackingUrl($row->tracking_url, $row->tracking_number, $row->order_reference));
        $this->template->carriers = $this->carriers->labels();
    }

    public function renderDefault(): void
    {
        $this->template->pins = $this->codes->activeForOwner((int) $this->getUser()->getId());
        $sections = ['K vyzvednutí' => [], 'Ve zpracování' => [], 'Nedávno doručené' => []];
        foreach ($this->shipments->overview((int) $this->getUser()->getId()) as $row) {
            $section = match (ShipmentStatus::from($row->status)) {
                ShipmentStatus::ReadyForPickup => 'K vyzvednutí',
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
        $request = $this->getHttpRequest();
        if (!$request->isMethod('POST')) {
            return;
        }
        $file = $request->getFile('email');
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
        $this->template->pin = null;
        try {
            $this->template->pin = $this->codes->reveal((int) $this->getUser()->getId(), $id);
        } catch (DomainException $e) {
            $this->flashMessage($e->getMessage());
        }
    }

    public function actionEdit(int $id): void
    {
        $this->editId = $id;
        $this['shipment']->setDefaults((array) $this->owned($id));
        $this->template->id = $id;
    }

    public function actionReceive(int $id): void
    {
        $this->requirePost();
        try {
            $shipment = $this->service->receive((int) $this->getUser()->getId(), $id);
            $this->flashMessage("Zásilka $shipment->sender - $shipment->tracking_number byla převzata.");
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
            $this->flashMessage("Zásilka $shipment->sender - $shipment->tracking_number byla vrácena do stavu před převzetím.");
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
            $this->flashMessage("Zásilka $shipment->sender - $shipment->tracking_number byla smazána.");
        } catch (DomainException $e) {
            $this->error($e->getMessage(), 404);
        }
        $this->redirect('default');
    }

    private function owned(int $id): \Nette\Database\Row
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
        $form->addSelect('carrier', 'Dopravce (povinné)', $this->carriers->labels())->setHtmlAttribute('class', 'form-select')->setRequired();
        $form->addText('tracking_number', 'Číslo zásilky (povinné mimo Alzu)')->setMaxLength(100);
        $form->addText('order_reference', 'Číslo objednávky (u Alzy může nahradit číslo zásilky)')->setMaxLength(100);
        $form->addText('label', 'Vlastní popisek')->setMaxLength(255);
        $form->addText('sender', 'Odesílatel')->setMaxLength(255);
        $form->addText('tracking_url', 'Odkaz na sledování')->setMaxLength(2048);
        $form->addText('pin', 'Výdejní kód')->setMaxLength(128);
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
