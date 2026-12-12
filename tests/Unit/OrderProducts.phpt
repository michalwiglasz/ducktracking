<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('Prázdný seznam', function (): void {
	$products = new DuckTracking\Model\Email\OrderProducts;
	Assert::null($products->label(), 'Prázdný seznam výrobků');
});

test('Shodné ceny a skloňování počtu', function (): void {
	$products = new DuckTracking\Model\Email\OrderProducts;
	$products->add('Police', '1 234,50');
	foreach (range(1, 21) as $others) {
		$products->add('Jiná police', '1234,50');
		$suffix = $others <= 4 ? 'další' : 'dalších';
		Assert::same("Police (+ $others $suffix)", $products->label(), 'Shodné ceny a skloňování počtu');
	}
});

test('Zkrácení názvu zachová počet výrobků', function (): void {
	$products = new DuckTracking\Model\Email\OrderProducts;
	$products->add(str_repeat('Č', 255), null);
	$products->add('Známá cena', '200');
	Assert::same(255, mb_strlen($products->label()));
	Assert::match('~ \(\+ 1 další\)$~', $products->label());
});
