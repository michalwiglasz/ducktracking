# Plán implementace první verze

První použitelný výsledek je ruční přehled zásilek po fázi 2. Druhým milníkem je automatické zpracování jedné objednávky od načtení e-mailu až po zobrazení výdejního kódu. Zbývající dopravci potom využijí stejný import a pravidla zápisu.

| Fáze | Závisí na | Výsledek a ověření |
| --- | --- | --- |
| 1. Hosting a základ aplikace | Stávající Git repozitář | Připravit Nette na PHP 8.3+, produkční konfiguraci mimo veřejný adresář a připojení k MariaDB. Z webového PHP ověřit IMAP přes TLS, libsodium a limity požadavku. Zjistit interval URL cronu a způsob skrytí tokenu v logu. Ověřit, že hosting otevře aplikaci s document root ve www/. Vývoj ruční evidence může pokračovat lokálně i během ověřování přístupu k poště. |
| 2. Přihlášení a ruční evidence | 1 – funkční aplikace a databáze | Přidat verzované migrace, účet s hashovaným heslem, omezení pokusů, formulář zásilky, detail a přehled. Zahrnout číslo zásilky či objednávky Alzy, popisek, odesílatele, odkaz na zdroj a šifrovaný PIN. Připravit společnou službu pro zápis událostí a stavů. Ověřit založení, úpravu, duplicitu, ruční převzetí, skrytí PINu a vrácení ručního potvrzení a oddělení dat dvou účtů včetně odkrytí kódu. |
| 3. Import jedné objednávky Alzy | 2 – služba pro zápis a přehled | Připravit dekódování MIME a HTML, výběr parseru, párování podle vlastníka a reference a zápis události v transakci. Začít třemi doloženými šablonami Alzy. Lokálním zpracováním syntetických zpráv projít přípravu, změnu odhadu a uložení do boxu. Ověřit jednu objednávku v přehledu, adresu, lhůtu, správný PIN a absenci duplicit po opakování. Pozdní zpoždění nesmí změnit již potvrzené uložení. |
| 4. IMAP a URL cron | 1 – ověřený hosting a pošta; 3 – funkční zpracování zprávy | Připojit vyhrazenou složku vlastníka a chráněnou HTTPS URL. Jedno volání zpracuje omezenou dávku i údržbu PINů. Společně uložit výsledek zprávy, změny zásilky a IMAP kurzor. Ověřit volání přímo plánovačem, souběh dvou požadavků, přerušení a navázání, výpadek pošty a změnu UIDVALIDITY. Po doručení testovací výzvy do schránky musí přehled ukázat objednávku bez ručního spuštění. |
| 5. Parsery pěti dopravců | 3 – rozhraní parseru a pravidla zápisu | Přidat PPL, DPD, Zásilkovnu, Balíkovnu a GLS podle níže uvedených scénářů. Tato fáze může běžet souběžně s fází 4. Ověřit známé šablony proti místním vzorkům a verzovat syntetické příklady. U neznámé šablony nebo nejednoznačného přiřazení musí mít vlastník možnost zprávu zkontrolovat. |
| 6. Ověření a nasazení | 4 a 5 | Na čisté databázi provést migrace a celý průchod pro šest služeb. Na hostingu nasadit ověřenou verzi, nastavit neveřejné klíče, schránku a jedinou plánovanou URL. Zkontrolovat úspěšný automatický běh, opakovaný import bez duplicit, čas poslední kontroly a čitelnost posledního stavu při chybě. |

Společná část fáze 4 je implementovaná a otestovaná se syntetickými doručeními. Zahrnuje kontrolu přeposílatele, správu adres vlastníkem, transakční evidenci výsledků a opakování. Připojení ke schránce Seznam Email Profi, ověření původu přeposlané zprávy v konkrétním transportu, kurzor a URL cron jsou další práce.

## Přijímací scénáře pro dopravce

| Služba | Co ověřit na přehledu |
| --- | --- |
| Alza | Tři avíza jedné objednávky aktualizují stejný řádek. Při více dodávkách se stejnou referencí si import vyžádá přiřazení. |
| PPL | Výdejní PIN může přijít před uložením. Dispoziční PIN se vynechá. Dnešní rozvoz zobrazí obě hranice doručovacího okna. |
| DPD | Rozvoz do AlzaBoxu zachová dopravce DPD. Teprve výzva s kódem nastaví připravenost. „Dnes“ u doručovacího okna se vyhodnotí k datu avíza i při pozdějším načtení. |
| Zásilkovna | Starší i novější šablona se spáruje podle čísla zásilky i s mezerami. Připomínka může být první načtenou zprávou. |
| Balíkovna | Převzetí dopravcem a převzetí příjemcem mají odlišný stav. Po potvrzení převzetí zmizí PIN. |
| GLS | Příslib budoucího PINu, skutečná výzva s PINem a potvrzení převzetí vedou ke třem odpovídajícím stavům. |

U všech služeb ověřit proklik pouze při doložené URL. Při uzavření zásilky zůstane historie a přestane se zobrazovat výdejní kód. Konkrétní pole, povolené přechody a pokrytí šablon popisují [datový model](databaze.md), [číselník stavů](stavy.md), [architektura](architektura.md) a [rozbor avíz](tracking.md).

## Další etapa po prvním nasazení

[Plán webového trackingu](web-tracking.md) popisuje samostatný URL cron, dvojice fetcher/parser pro PPL, Zásilkovnu a Balíkovnu, společný zápis s e-mailem a novou migraci po v1.0.0.
