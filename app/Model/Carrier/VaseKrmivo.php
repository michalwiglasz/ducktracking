<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

final class VaseKrmivo extends Carrier
{
	public const UsesOrderReference = true;

	public function __construct()
	{
		parent::__construct('vase-krmivo', 'Vaše-krmivo.cz', ['www.vase-krmivo.cz', 'vase-krmivo.cz']);
	}
}
