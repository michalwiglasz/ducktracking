<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class Martinus extends Carrier
{
	public function __construct()
	{
		parent::__construct('martinus', 'Martinus', ['www.martinus.cz'],
			'https://www.martinus.cz/my/orders/');
	}
}
