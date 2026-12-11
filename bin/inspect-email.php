<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Email\EmailParser;

require dirname(__DIR__) . '/vendor/autoload.php';
$notice = Bootstrap::boot()->getByType(EmailParser::class)->parse(stream_get_contents(STDIN));
if (!$notice) {
	fwrite(STDERR, "Neznámá šablona nebo nejednoznačná zásilka.\n");
	exit(1);
}
printf("%s | %s | %s\n", $notice->carrier, $notice->eventKind, $notice->status?->label() ?? 'Beze změny fáze');
if (in_array('--details', $argv, true)) {
	$fields = get_object_vars($notice);
	$fields['pickupCode'] = $notice->pickupCode !== null && $notice->pickupCode !== '' ? 'načten' : 'nenačten';
	print_r($fields);
}
