# Stavy zásilek a přechody

Stav popisuje poslední doloženou fázi jedné zásilky. Výchozí mapování vychází z [28 vzorových zpráv](tracking.md). Stabilní klíče použít v PHP enumu i ve sloupci shipments.status.

| Klíč | V přehledu | Doklad pro nastavení |
| --- | --- | --- |
| registered | Evidováno | Ruční založení nebo rozpoznaná objednávka s dosud neurčenou fází. |
| preparing | Připravuje se | Alza potvrzuje nákup nebo zpracování objednávky. |
| shipped | Odesláno | PPL, GLS, Balíkovna či Zásilkovna potvrzují fyzické převzetí od odesílatele. |
| in_transit | Na cestě | DPD oznamuje přepravu nebo cestu do boxu. Sem patří i avízo o dnešním rozvozu od PPL či Balíkovny. |
| ready_for_pickup | K vyzvednutí | Výslovná výzva nebo připomínka dosud uložené zásilky od kterékoli ze šesti služeb. Zobrazit známé místo a lhůtu. |
| delivered | Doručeno / vyzvednuto | Potvrzení převzetí příjemcem od GLS nebo Balíkovny, případně ruční potvrzení vlastníka. Konečný stav. |
| cancelled | Stornováno | Potvrzení o stornu již evidované objednávky Alzy nebo DATARTu. Konečný stav. |

## Přechody

| Výchozí stav | Povolené další stavy |
| --- | --- |
| Dosud bez záznamu | Libovolný přímo doložený stav. První zpráva může být až potvrzení o doručení. |
| registered | preparing, shipped, in_transit, ready_for_pickup, delivered, cancelled |
| preparing | shipped, in_transit, ready_for_pickup, delivered, cancelled |
| shipped | in_transit, ready_for_pickup, delivered, cancelled |
| in_transit | ready_for_pickup, delivered, cancelled |
| ready_for_pickup | delivered, cancelled |
| delivered | Uzavřeno. Vlastník může zrušit své ruční potvrzení a vrátit zásilku do její předchozí fáze. Další avízo může doplnit historii. |
| cancelled | Uzavřeno. Další avízo může doplnit historii. Výdejní kód se po stornu nezobrazuje. |

Přeskok nevytváří domnělé mezikroky. Alza může přejít z přípravy přímo do boxu a zásilka doručovaná na adresu z přepravy přímo do doručení. Ruční „Označit jako převzaté“ vede ze všech otevřených stavů do delivered a zapíše zdroj manual.

- **Neúspěšný pokus o doručení** (delivery_attempt_failed) potvrzuje fázi in_transit. Pokus zůstává v historii. Aktuální avízo zruší předchozí doručovací okno a odhad. Další avízo může oznámit nový rozvoz nebo uložení.
- **Přesměrování zásilky** (delivery_redirected) potvrzuje fázi in_transit. Aktuální avízo nahradí místo doručení a zruší předchozí doručovací okno a odhad.
- **Zpoždění** je událost delay_notice. U otevřené objednávky před uložením může aktualizovat odhad doručení. Pokud je prvním avízem, založit zásilku jako registered.
- **Připomínka uložení** potvrzuje ready_for_pickup. Novější avízo může doplnit termín a výdejní místo. Samotné uplynutí lhůty zobrazit jako „Lhůta uplynula“ u posledního potvrzeného stavu. Vrácení ani vyzvednutí z něj nelze odvodit.
- **PIN** se může objevit již ve stavu shipped. Připravenost určuje obsah výzvy.
- **Opakování a pořadí** posuzovat podle času události, případně původního avíza. Stejná událost se stejným klíčem nemění historii ani souhrn. Starší zprávu uložit do historie bez přepsání novější fáze, údajů či ručního uzavření. Konfliktní nebo nejasné avízo nabídnout ke kontrole.
- **Chyba importu** patří ke schránce nebo zprávě. V přehledu ukázat čas poslední úspěšné kontroly schránky vedle upozornění na chybu. Stav jednotlivých zásilek zůstává čitelný.
