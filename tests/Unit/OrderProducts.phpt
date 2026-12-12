<?php
declare(strict_types=1);

use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

test('Počet dalších položek, shodné ceny a délka popisku', function (): void {
	$products = new DuckTracking\Model\Email\OrderProducts;
	Assert::null($products->label(), 'Prázdný seznam výrobků');
	$products->add('Police', '1 234,50');
	foreach (range(1, 21) as $others) {
		$products->add('Jiná police', '1234,50');
		$suffix = $others <= 4 ? 'další' : 'dalších';
		Assert::true($products->label() === "Police (+ $others $suffix)", 'Shodné ceny a skloňování počtu');
	}
	$products = new DuckTracking\Model\Email\OrderProducts;
	$products->add(str_repeat('Č', 255), null);
	$products->add('Známá cena', '200');
	Assert::true(mb_strlen($products->label()) === 255 && str_ends_with($products->label(), ' (+ 1 další)'), 'Délka popisku a chybějící cena');
});
