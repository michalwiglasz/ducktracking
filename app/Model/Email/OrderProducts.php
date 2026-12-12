<?php
declare(strict_types=1);

namespace DuckTracking\Model\Email;

final class OrderProducts
{
	// A Czech price without the currency, e.g. 1250 or 1 250,50.
	public const Price = '(?:\d{1,3}(?: \d{3})+|\d+)(?:[,.]\d{2})?';

	private int $count = 0;
	private string $first = '';
	private string $mostExpensive = '';
	private float $highestPrice = -1;
	private bool $allPriced = true;

	public function add(string $name, ?string $price, int $unitsInPrice = 1): void
	{
		$name = trim($name);
		if ($name === '') {
			return;
		}
		if ($this->count++ === 0) {
			$this->first = $name;
		}
		if ($price === null || $unitsInPrice < 1) {
			$this->allPriced = false;
			return;
		}
		$unitPrice = (float) str_replace([' ', ','], ['', '.'], $price) / $unitsInPrice;
		if ($unitPrice > $this->highestPrice) {
			$this->highestPrice = $unitPrice;
			$this->mostExpensive = $name;
		}
	}

	public function label(): ?string
	{
		if (!$this->count) {
			return null;
		}
		$others = $this->count - 1;
		$suffix = match (true) {
			$others === 0 => '',
			$others <= 4 => " (+ $others další)",
			default => " (+ $others dalších)",
		};
		$name = $this->allPriced ? $this->mostExpensive : $this->first;
		return mb_substr($name, 0, 255 - mb_strlen($suffix)) . $suffix;
	}
}
