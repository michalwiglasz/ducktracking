<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Shipment;

use DomainException;
use DuckTracking\Model\Carrier\CarrierRegistry;
use DuckTracking\Model\Shipment\{PickupCodes, ShipmentRepository, ShipmentService};
use DuckTracking\Presentation\BasePresenter;
use Nette\Application\UI\Form;

final class ShipmentPresenter extends BasePresenter
{
    private ?int $editId = null;
    private ?string $pin = null;

    public function __construct(
        private CarrierRegistry $carriers,
        private ShipmentRepository $shipments,
        private ShipmentService $service,
        private PickupCodes $codes,
    ) {}

    protected function startup(): void
    {
        parent::startup();
        if (!$this->getUser()->isLoggedIn()) {
            $this->redirect('Sign:default');
        }
    }

    public function actionDefault(?int $edit = null): void
    {
        $this->editId = $edit;
        if ($edit !== null) {
            try {
                $row = $this->shipments->owned((int) $this->getUser()->getId(), $edit);
            } catch (DomainException $e) {
                $this->error($e->getMessage(), 404);
            }
            $this['shipment']->setDefaults((array) $row);
        }
    }

    public function renderDefault(): void
    {
        $this->template->addFilter('pragueTime', static fn(\DateTimeInterface $utc): string =>
            \DateTimeImmutable::createFromInterface($utc)->setTimezone(new \DateTimeZone('Europe/Prague'))->format('j. n. Y H:i'));
        $this->template->rows = $this->shipments->all((int) $this->getUser()->getId());
        $this->template->edit = $this->editId;
        $this->template->pin = $this->pin;
        $this->template->carriers = $this->carriers->labels();
    }

    public function handleReceive(int $id): void
    {
        $this->requirePost();
        try {
            $this->service->receive((int) $this->getUser()->getId(), $id);
        } catch (DomainException $e) {
            $this->error($e->getMessage(), 404);
        }
        $this->redirect('default');
    }

    public function handleReveal(int $id): void
    {
        $this->requirePost();
        try {
            $this->pin = $this->codes->reveal((int) $this->getUser()->getId(), $id);
        } catch (DomainException $e) {
            $this->flashMessage($e->getMessage());
        }
    }

    protected function createComponentShipment(): Form
    {
        $form = $this->form();
        $form->addSelect('carrier', 'Dopravce', $this->carriers->labels())->setRequired();
        $form->addText('tracking_number', 'Číslo zásilky')->setMaxLength(100);
        $form->addText('order_reference', 'Číslo objednávky')->setMaxLength(100);
        $form->addText('label', 'Vlastní popisek')->setMaxLength(255);
        $form->addText('sender', 'Odesílatel')->setMaxLength(255);
        $form->addText('tracking_url', 'Odkaz na sledování')->setMaxLength(2048);
        $form->addPassword('pin', 'Výdejní kód')->setMaxLength(128);
        $form->addSubmit('submit', $this->editId ? 'Uložit změny' : 'Přidat zásilku');
        $form->onSuccess[] = function (Form $form, array $values): void {
            try {
                $this->service->save((int) $this->getUser()->getId(), $this->editId, $values);
            } catch (DomainException $e) {
                $form->addError($e->getMessage());
                return;
            }
            $this->redirect('default');
        };
        return $form;
    }
}
