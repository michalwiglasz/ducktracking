<?php
declare(strict_types=1);

return [
	'mezera' => ['Kód pro vyzvednutí: 001 234 K vyzvednutí do: Sobota 2. 1. 20:00', '001234'],
	'opakování' => ['Kód pro vyzvednutí 001234 Kód pro vyzvednutí: 001 234', '001234'],
	'rozpor' => ['Kód pro vyzvednutí 001234 Kód pro vyzvednutí 987654', null],
	'cena' => ['Částka k úhradě 123456 Kč', null],
	'chybějící kód' => ['Kód pro vyzvednutí Částka k úhradě K vyzvednutí do 123456 Kč', null],
];
