<?php
declare(strict_types=1);

require_once __DIR__ . '/ShipmentTestCase.php';
require_once __DIR__ . '/Browser.php';

abstract class HttpTestCase extends ShipmentTestCase
{
	protected Browser $browser;


	protected function setUp(): void
	{
		parent::setUp();
		$this->browser = new Browser($this->container);
	}
}
