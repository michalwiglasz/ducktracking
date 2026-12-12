<?php
declare(strict_types=1);

/** @dataProvider data/forwarders.php */

use DuckTracking\Model\Email\Inbound\AllowedForwarderService;
use DuckTracking\Model\Email\Inbound\ImportedMessageService;
use DuckTracking\Model\Email\Inbound\DeliveryOutcome;
use DuckTracking\Model\Email\Inbound\IncomingEmail;
use Nette\Database\Connection;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../Support/database.php';

[$headers, $expected] = Tester\Environment::loadData();
$eml = $headers . "\r\nSubject: Synthetic\r\n\r\nTo: sender@example.org";

test('Identita přeposílatele podle To a From', function () use ($eml, $expected): void {
	$mailbox = 'test@example.org';
	$message = IncomingEmail::fromImap(1, 'sample', $mailbox, $eml);
	Assert::same($expected, $message->forwarderAddress);
});

test('Opakovaný import respektuje oprávnění každého vlastníka', function () use ($eml, $expected): void {
	$container = developmentContainer();
	$db = $container->getByType(Connection::class);
	$accounts = new TestAccounts($db);
	$firstOwner = $accounts->owner;
	$secondOwner = $accounts->other;
	$mailbox = 'test@example.org';
	$allowed = 'sender@example.org';
	$container->getByType(AllowedForwarderService::class)->add($firstOwner, $allowed);
	$import = $container->getByType(ImportedMessageService::class);
	foreach ([$firstOwner, $secondOwner] as $owner) {
		$message = IncomingEmail::fromImap($owner, 'sample', $mailbox, $eml);
		$outcome = $owner === $firstOwner && $expected === $allowed ? DeliveryOutcome::NeedsReview : DeliveryOutcome::SenderDenied;
		Assert::same($outcome, $import->receive($message)->outcome);
		Assert::same($outcome, $import->receive($message)->outcome, 'Opakované doručení');
	}
	Assert::same(1, $import->countMessages($firstOwner));
	Assert::same(1, $import->countMessages($secondOwner));
	$history = $import->getHistory($secondOwner, 25, 0);
	Assert::count(1, $history);
	Assert::same(DeliveryOutcome::SenderDenied, $history[0]->outcome);
});
