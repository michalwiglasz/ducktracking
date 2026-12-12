<?php
declare(strict_types=1);

namespace DuckTracking\Model\Carrier;

use DuckTracking\Presentation\Accessory\QrErrorCorrectionLevel;

final class Zasilkovna extends Carrier
{
	public const SupportsPickupQrCode = true;
	public const PickupQrCodeErrorCorrectionLevel = QrErrorCorrectionLevel::M;

	public function __construct()
	{
		parent::__construct('zasilkovna', 'Zásilkovna', ['tracking.packeta.com', 'tracking.zasilkovna.cz'],
			'https://tracking.packeta.com/');
	}
}
