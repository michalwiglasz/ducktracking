<?php
declare(strict_types=1);

use DuckTracking\Model\Email\Inbound\AllowedForwarderService;
use DuckTracking\Model\Email\Inbound\ImportedMessageService;
use DuckTracking\Model\Email\Inbound\DeliveryOutcome;
use DuckTracking\Model\Email\Inbound\IncomingEmail;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

test('Adresy To a From při ručním i automatickém přeposlání', function (): void {
	$container = developmentContainer();
	$db = $container->getByType(Connection::class);
	$accounts = new TestAccounts($db);
	$firstOwner = $accounts->owner;
	$secondOwner = $accounts->other;
	$mailbox = 'test@example.org';
	$allowed = 'sender@example.org';
	$container->getByType(AllowedForwarderService::class)->add($firstOwner, $allowed);
	$import = $container->getByType(ImportedMessageService::class);
	foreach ([
		["To: Import <TEST@example.org>\r\nFrom: Sender <sender@example.org>", $allowed],
		["To: sender@example.org\r\nFrom: carrier@example.org", $allowed],
		["To: another@example.org,\r\n test@example.org\r\nFrom: sender@example.org", $allowed],
		["To: test@example.org\r\nFrom: stranger@example.org", 'stranger@example.org'],
		["To: another@example.org\r\nFrom: sender@example.org", 'another@example.org'],
		["To: a@example.org, sender@example.org", null],
		["To: test@example.org\r\nFrom: a@example.org, sender@example.org", null],
		["To: test@example.org\r\nTo: sender@example.org", null],
		["To: test@example.org", null],
		["From: sender@example.org", null],
	] as $index => [$headers, $expected]) {
		$eml = $headers . "\r\nSubject: Synthetic\r\n\r\nTo: sender@example.org";
		foreach ([$firstOwner, $secondOwner] as $owner) {
			$message = IncomingEmail::fromImap($owner, "sample/$index", $mailbox, $eml);
			$outcome = $owner === $firstOwner && $expected === $allowed ? DeliveryOutcome::NeedsReview : DeliveryOutcome::SenderDenied;
			Assert::same($expected, $message->forwarderAddress, "Vzorek $index");
			Assert::same($outcome, $import->receive($message));
			Assert::same($outcome, $import->receive($message), 'Opakované doručení');
		}
	}
	Assert::same(10, $import->countMessages($firstOwner));
	Assert::same(10, $import->countMessages($secondOwner));
	foreach ($import->getHistory($secondOwner, 25, 0) as $entry) {
		Assert::same(DeliveryOutcome::SenderDenied, $entry->outcome);
	}
});
