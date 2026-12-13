<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('Outlook Safe Links a marketingové parametry', function (): void {
	foreach (['http', 'https'] as $scheme) {
		$target = "$scheme://example.org/parcel?id=42";
		$wrapped = 'https://eur.safelinks.protection.outlook.com/?url=' . rawurlencode($target . '&utm_source=email');
		Assert::same($target, DuckTracking\Model\Email\UrlCleaner::cleanUrl($wrapped), "Rozbalení Outlook odkazu pro $scheme");
	}
});
