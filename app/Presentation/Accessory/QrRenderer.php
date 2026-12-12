<?php
declare(strict_types=1);

namespace DuckTracking\Presentation\Accessory;

use BaconQrCode\Common\ErrorCorrectionLevel;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrRenderer
{
	private Writer $writer;
	private RendererStyle $style;
	private ErrorCorrectionLevel $errorCorrectionLevel;

	public function __construct(
		?RendererStyle $style = null,
		?ErrorCorrectionLevel $errorCorrectionLevel = null,
	) {
		$this->style = $style ?? new RendererStyle(size: 256, margin: 2);
		$this->errorCorrectionLevel = $errorCorrectionLevel ?? ErrorCorrectionLevel::L();
	}

	public function render(string $contents, ErrorCorrectionLevel|QrErrorCorrectionLevel|null $errorCorrectionLevel = null): string
	{
		if ($errorCorrectionLevel instanceof QrErrorCorrectionLevel) {
			$errorCorrectionLevel = ErrorCorrectionLevel::valueOf($errorCorrectionLevel->value);
		}
		return $this->getWriter()->writeString($contents, 'UTF-8', $errorCorrectionLevel ?? $this->errorCorrectionLevel);
	}

	private function getWriter(): Writer
	{
		if (!isset($this->writer)) {
			$this->writer = new Writer(new ImageRenderer($this->style, new SvgImageBackEnd));
		}
		return $this->writer;
	}
}
