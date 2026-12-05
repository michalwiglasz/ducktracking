<?php
declare(strict_types=1);

use DuckTracking\Model\Email\Forward\EmailForwardParser;

require dirname(__DIR__) . '/vendor/autoload.php';

$parser = new EmailForwardParser;
$forward = "Poznámka\n\nAnfang der weitergeleiteten Nachricht:\n"
	. "Von: Paket <parcel@example.org>\nBetreff: Versand\nDatum: 12. April 2026\n"
	. "An: Kunde <owner@example.org>\nKopie: Archiv <archive@example.org>\n\nInhalt";
$result = $parser->read($forward, 'WG: Versand');
$email = $result['email'];
if (!$result['forwarded'] || $result['message'] !== 'Poznámka' || $email['subject'] !== 'Versand'
	|| $email['from']['address'] !== 'parcel@example.org' || $email['to'][0]['address'] !== 'owner@example.org'
	|| $email['cc'][0]['address'] !== 'archive@example.org' || $email['date'] !== '12. April 2026' || $email['body'] !== 'Inhalt') {
	throw new RuntimeException('Rozpoznání lokalizovaných hlaviček přeposlané zprávy selhalo.');
}
if ($parser->read($forward, 'Versand')['forwarded']) {
	throw new RuntimeException('Běžný předmět nemá vyvolat rozbalení.');
}
echo "OK: lokalizované přeposlání, odesílatel, příjemci, předmět, datum a tělo.\n";
