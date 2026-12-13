<?php
declare(strict_types=1);

use DuckTracking\Model\Carrier\{Ppl, PplEmailParser};
use DuckTracking\Model\Email\{EmailDecoder, EmailMessage, EmailParser};
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$decoder = new class implements EmailDecoder {
	public function decode(string $eml): ?EmailMessage
	{
		return new EmailMessage('support@ppl.cz', 'Převzali jsme vaši zásilku', null, $eml);
	}
};
$parser = new EmailParser($decoder, [new PplEmailParser(new Ppl)]);

Assert::null($parser->parse("Číslo zásilky: 0004567\xff"));
