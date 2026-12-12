<?php
declare(strict_types=1);

use DuckTracking\Bootstrap;
use DuckTracking\Model\Email\EmailDecoder;
use DuckTracking\Model\Email\UrlCleaner;

require dirname(__DIR__) . '/vendor/autoload.php';
$container = Bootstrap::boot();
$message = $container->getByType(EmailDecoder::class)->decode(stream_get_contents(STDIN));
if (!$message) {
	fwrite(STDERR, "Neznámá šablona nebo nejednoznačná zásilka.\n");
	exit(1);
}
$message = $container->getByType(UrlCleaner::class)->cleanMessage($message);
printf("%s | %s | %s\n", $message->from, $message->subject, $message->sentAt?->format('Y-m-d H:i:s') ?? 'datum chybí');
printf("--- text ---\n");
printf("%s\n", $message->text);
printf("--- links ---\n");
foreach ($message->links as $url => $text) {
	printf("- %s:\n    %s\n", $text, $url);
}
