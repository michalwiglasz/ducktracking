<?php
declare(strict_types=1);

$allowed = 'sender@example.org';

return [
	'manual' => ["To: Import <TEST@example.org>\r\nFrom: Sender <sender@example.org>", $allowed],
	'automatic' => ["To: sender@example.org\r\nFrom: carrier@example.org", $allowed],
	'folded' => ["To: another@example.org,\r\n test@example.org\r\nFrom: sender@example.org", $allowed],
	'stranger' => ["To: test@example.org\r\nFrom: stranger@example.org", 'stranger@example.org'],
	'different-recipient' => ["To: another@example.org\r\nFrom: sender@example.org", 'another@example.org'],
	'multiple-recipients' => ["To: a@example.org, sender@example.org", null],
	'multiple-senders' => ["To: test@example.org\r\nFrom: a@example.org, sender@example.org", null],
	'repeated-to' => ["To: test@example.org\r\nTo: sender@example.org", null],
	'missing-from' => ["To: test@example.org", null],
	'missing-to' => ["From: sender@example.org", null],
];
