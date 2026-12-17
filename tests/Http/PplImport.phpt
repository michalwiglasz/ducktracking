<?php
declare(strict_types=1);

/** @testCase */

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/HttpTestCase.php';
require __DIR__ . '/../Support/email.php';

final class PplImportTest extends HttpTestCase
{
	public function testRejectInvalidUpload(): void
	{
		$this->browser->login($this->accounts);
		$ready = pplEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
		Assert::same(403, $this->browser->upload($ready, site: 'cross-site')[0], 'Import ověřuje CSRF.');
		Assert::contains('nepodařilo rozpoznat', $this->browser->upload('Neznámá zpráva')[1], 'Odmítnutí neznámé šablony.');
		Assert::contains('Vyberte jeden soubor', $this->browser->upload($ready, 'soubor.txt')[1], 'Kontrola typu souboru.');
	}


	public function testImportAndDeduplicate(): void
	{
		$this->browser->login($this->accounts);
		$fields = shipmentFields();
		$ready = pplEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
		$other = $this->service->save($this->otherOwner, null, array_replace($fields, ['carrier' => 'ppl', 'tracking_number' => '0004567', 'tracking_url' => '']));
		[$status, $page] = $this->browser->upload($ready);
		Assert::same(303, $status);
		Assert::contains('Zásilka Test - 0004567 (PPL) byla přidána.', $page);
		$lookup = $this->db->prepare('SELECT id FROM shipments WHERE user_id = ? AND tracking_key = ?');
		$lookup->execute([$this->owner, '0004567']);
		$imported = (int) $lookup->fetchColumn();
		Assert::same('0042', $this->codes->reveal($this->owner, $imported));
		Assert::same('registered', $this->shipments->owned($this->otherOwner, $other)->status->value);
		Assert::contains('Toto avízo už je u zásilky Test - 0004567 (PPL) uložené.', $this->browser->upload("X-Export: 2\r\n" . $ready)[1]);
		Assert::count(1, $this->events->history($this->owner, $imported));
	}


	public function testOlderMessageAndReminders(): void
	{
		$this->browser->login($this->accounts);
		$ready = pplEmail('Vaše zásilka na vás čeká ve výdejním místě', '9');
		[$status, $page] = $this->browser->upload($ready);
		$lookup = $this->db->prepare('SELECT id FROM shipments WHERE user_id = ? AND tracking_key = ?');
		$lookup->execute([$this->owner, '0004567']);
		$imported = (int) $lookup->fetchColumn();
		[, $page] = $this->browser->upload(pplEmail('Převzali jsme vaši zásilku', '8'));
		Assert::contains('Zásilka Test - 0004567 (PPL) byla aktualizována.', $page, 'Hláška po aktualizaci historie.');
		Assert::same('ready_for_pickup', $this->shipments->owned($this->owner, $imported)->status->value);
		Assert::count(2, $this->events->history($this->owner, $imported));
		$this->codes->save($this->owner, $imported, '0001');
		$this->browser->upload(pplEmail('Vaše zásilka na vás stále čeká ve výdejním místě', '10'));
		Assert::count(3, $this->events->history($this->owner, $imported));
		Assert::same('0001', $this->codes->reveal($this->owner, $imported));
		$reminder = pplEmail('Úložní doba vaší zásilky zítra skončí', '11') . ' nejpozději však do 12.06.2026 15:00';
		$this->browser->upload($reminder);
		$expiry = $this->db->prepare('SELECT expires_at FROM shipment_pickup_credentials WHERE shipment_id = ?');
		$expiry->execute([$imported]);
		Assert::same('2026-06-12 13:00:00', $expiry->fetchColumn(), 'Připomínka upraví platnost uloženého PINu.');
	}


	/** @dataProvider failedAttemptSubjects */
	public function testFailedAttemptAndRetry(string $subject): void
	{
		$this->browser->login($this->accounts);
		$lookup = $this->db->prepare('SELECT id FROM shipments WHERE user_id = ? AND tracking_key = ?');
		$attemptNumber = '0005678';
		$delivery = str_replace('0004567', $attemptNumber, pplEmail('Vaši zásilku budeme dnes doručovat', '8'))
			. ' dnes vám budeme v čase 13:47 - 14:47 doručovat';
		$failure = str_replace(['0004567', '10:00:00'], [$attemptNumber, '10:00:38'], pplEmail($subject, '9'));
		$this->browser->upload($delivery);
		$lookup->execute([$this->owner, $attemptNumber]);
		$attemptId = (int) $lookup->fetchColumn();
		Assert::notNull($this->shipments->owned($this->owner, $attemptId)->deliveryWindowEnd, 'Původní okno rozvozu.');
		$this->browser->upload($failure);
		$attempt = $this->shipments->owned($this->owner, $attemptId);
		Assert::same('in_transit', $attempt->status->value);
		Assert::null($attempt->deliveryWindowEnd);
		Assert::contains('Neúspěšný pokus o doručení', $this->browser->request()[1]);
		$forward = "From: test@example.org\r\nSubject: Fwd: PPL\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n"
			. "----- Přeposlaná zpráva -----\nOd: support@ppl.cz\nDatum: út 9. 6. 2026 v 12:00\n"
			. "Předmět: $subject\n\n" . explode("\r\n\r\n", $failure, 2)[1];
		Assert::same(303, $this->browser->upload($forward)[0]);
		Assert::count(2, $this->events->history($this->owner, $attemptId));
		$this->browser->upload(str_replace('8 Jun', '10 Jun', $delivery));
		Assert::notNull($this->shipments->owned($this->owner, $attemptId)->deliveryWindowEnd);
		Assert::notContains('Neúspěšný pokus o doručení', $this->browser->request()[1]);
		Assert::contains('Neúspěšný pokus o doručení', $this->browser->request(null, '/shipments/' . $attemptId)[1]);
	}


	protected function failedAttemptSubjects(): array
	{
		return [
			'delivery failure' => ['Doručení Vaší zásilky se nezdařilo'],
			'pickup point failure' => ['PPL – Zásilku se nepodařilo doručit na výdejní místo'],
		];
	}
}

(new PplImportTest)->run();
