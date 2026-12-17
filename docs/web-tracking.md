# Návrh aktualizace zásilek z webů dopravců

Cílem je doplnit k již evidované zásilce doložené doručení, místo nebo nový konec úložní doby. První verze zahrnuje PPL, Zásilkovnu a Balíkovnu. Vychází z [živých měření](tracking.md). Běží v samostatném HTTPS požadavku na PHP 8.3 a MariaDB 10.11. E-mailový import může běžet současně.

## Rozhraní a odpovědnosti

| Komponenta | Vstup → výstup | Odpovědnost |
| --- | --- | --- |
| TrackingFetcher | Identita zásilky a zbývající čas dávky → TrackingDocument | Sestaví požadavek na pevný zdroj svého dopravce. Vyřeší konfiguraci widgetu, HTTP a případnou návaznost požadavků. Dokument obsahuje tělo, formát a čas získání. Žije jen po dobu zpracování. |
| TrackingParser | TrackingDocument a očekávaná identita → TrackingObservation | Bez sítě a databáze ověří identitu, dekóduje události a doložené údaje. Rozliší shodu bez změny, neznámou šablonu a neznámou zásilku. O změně uloženého stavu rozhoduje až aplikační služba. |
| TrackingRegistry | Kód dopravce → dvojice fetcher a parser | Nette DI sestaví tři dvojice podle kódu. Chybějící nebo duplicitní dvojice pro zapnutého dopravce je chyba konfigurace. |
| TrackingRunner | Časový rozpočet → souhrn dávky | Vybere splatné položky přes službu, postupně stáhne a naparsuje odpovědi. Výsledek předá ke společnému zápisu. SQL patří do repositories. |

Rozhraní, registr a runner umístit do `app/Model/Tracking/`. Konkrétní fetchery a parsery umístit přímo do `app/Model/Carrier/` vedle e-mailových parserů. Pro PPL tak budou ve stejném adresáři `PplEmailParser`, `PplTrackingFetcher` a `PplTrackingParser`. Stejné pojmenování použít pro Zásilkovnu a Balíkovnu. Společný HTTP klient dostane v testech náhradu. Pro výběr dvojice stačí kód z existující entity Shipment. Odkaz uživatele na sledování nadále slouží k prokliku. Síťový požadavek sestavuje fetcher z ověřeného čísla a povoleného HTTPS cíle.

## Chování jednotlivých dvojic

| Dopravce | Fetcher | Parser a rozsah první verze |
| --- | --- | --- |
| PPL | Při prázdné cache GET veřejné konfigurace widgetu. Z ní přečte dvě hodnoty jako data, ověří HTTPS host a cestu API a pošle POST na TrackAndTrace s tělem `{}`, klíčem widgetu a ověřeným Content-Type. Teplá cache znamená jeden POST. | Ověřit přesnou shodu `shipmentId`. Zpracovat známé kódy v `events[]`, čas včetně offsetu a současný stav podle `lastEventCode`. `Delivered.Parcelshop` znamená uložení, přesné `Delivered` převzetí příjemcem. `accessPoint` může doplnit název a adresu. Odhad předávat jen při doložené viditelnosti a použitelné fázi. |
| Zásilkovna | Jeden GET veřejné trackingové stránky. | Z HTML vybrat `script#__NUXT_DATA__`, vyřešit odkazy v poli Nuxtu a najít údaje konkrétní zásilky. Ověřit číslo v identitě detailu po normalizaci dopravce. Ověřené stavy jsou 31 (na cestě), 2 (uloženo) a 3 (doručeno). Pro uloženou zásilku použít `storedUntil` jako místní kalendářní datum v Europe/Prague, v UI zobrazit do konce tohoto dne. `canProlong` vyjadřuje možnost prodloužení. |
| Balíkovna | Jeden ověřený GET na `https://www.balikovna.cz/o/cpb/package/{číslo}` s českým jazykem a požadavkem na JSON. | Vyžadovat platný JSON objekt, přesnou shodu `packageId`, `somethingWentWrong=false`, `isReturning=false`, `statusMessage="VYZVEDNUTÝ"` a událost `stateId="91"` kdekoli v `packageStates[]`. Poté nastavit `delivered`. Při samotném datu bez času ponechat čas události neurčený a zachovat čas pozorování odděleně. |

Zásilkovna poskytuje údaj „Způsob doručení“ v `branchAddress` a plnou adresu výdejního místa v `branchAddressFull`. Při doručení domů může poskytnout jen označení služby. Import v takovém případě zobrazí „Doručení na adresu“ a ponechá dosud uloženou adresu.

## Hlavičky, cache a cookies

Použít profil odpovídající typu požadavku. Pro HTML poslat `Accept: text/html,application/xhtml+xml`, pro datové odpovědi `Accept: application/json`, přidat `Accept-Language: cs-CZ,cs;q=0.9` a zapnout dekompresi podporovanou cURL. Společný HTTP klient posílá u všech požadavků plný User-Agent běžného desktopového prohlížeče (Chrome), včetně načtení konfigurace PPL. Řetězec se nastaví na jednom místě a v průběhu dávky zůstává stejný. PPL POST navíc vyžaduje `dhl-api-key` a `Content-Type: application/json-patch+json`. Hlavičky prohlížeče jako Sec-Fetch, Origin a Referer synteticky nedoplňovat. Živý serverový test PPL získal data i bez nich.

Výchozí režim je bez cookies. Oba kroky PPL spojuje hodnota klíče a základní URL z konfigurace. Pokud některý dopravce prokazatelně vyžádá cookie mezi kroky, fetcher může dostat dočasný cURL cookie jar pouze v paměti pro jedinou operaci jednoho vlastníka. Doménová pravidla spravuje cURL. Cookie pro ppl.cz se nekopíruje na api.dhl.com. Konfiguraci widgetu lze samostatně sdílet v neveřejné cache s navrženou životností šest hodin. Po 401/403 u PPL ji obnovit nejvýše jednou za dávku a opakovat požadavek jen při změně konfigurace. Přesměrování s klíčem na jiný host odmítnout.

## Zápis a souběh s e-mailem

Z EmailImport vyčlenit společnou službu pro aplikaci doložené změny zásilky. E-mail si ponechá rozpoznání avíza, párování, vytvoření nové zásilky a zpracování PINu. Web aktualizuje jen známou zásilku. Oba zdroje používají [stejné stavové přechody](stavy.md).

- Síť proběhne před transakcí. Při zápisu načíst zásilku podle vlastníka a ID pod zámkem, znovu ověřit dopravce, číslo a stav. Změnu identity během stahování řešit zahozením výsledku. Ruční převzetí během stahování zůstane platné.
- Rozlišovat čas události, čas stažení a čas poslední změny fáze. Novější zpráva stejné fáze může prodloužit nebo zkrátit lhůtu. Chybějící pole existující hodnotu zachová. U časově neurčeného snímku dovolit pouze doložený posun vpřed nebo změnu lhůty v aktuálně potvrzené fázi uložení. Pokud mezitím přišlo nové avízo, snímek zahodit a naplánovat čerstvou kontrolu.
- Pro události s časem vytvořit stabilní klíč ze zdroje, kódu a času události či ID události dopravce. U snímku bez času porovnat normalizovaný stav a lhůtu s posledním snímkem. Změnu v historii identifikovat i pořadím revize, aby se dřívější datum mohlo po skutečném prodloužení znovu vrátit. Opakované stažení stejného snímku aktualizuje pouze čas kontroly.
- Rozšířit dnešní porovnávání `last_notice_at` tak, aby i pozdě došlý e-mail respektoval poslední doloženou změnu z webu. Zachovat stávající identitu e-mailových událostí. Při změně lhůty synchronizovat expiraci existujícího PINu v téže transakci. Již odstraněný PIN lze znovu získat z avíza nebo od vlastníka.
- V detailu zásilky zobrazit zdroj „Web dopravce“. Současná šablona označuje každý jiný než ruční zdroj jako „E-mail“. Chyba sítě nebo parseru se eviduje u kontroly, do historie zásilky patří doložená změna.

## Uložení a nezávislý cron

Navržená migrace `002_carrier_tracking.sql` rozšíří `shipment_events.source` o `tracking`. Původ zásilky v `shipments.source` dál popisuje, jak zásilka vznikla. Přidat tabulku `shipment_tracking_checks` s PK/FK `shipment_id` a kaskádovým smazáním, časy příští kontroly, posledního pokusu a úspěchu, počtem následných chyb, posledním kódem chyby, otiskem snímku a jeho revizí. Index `(next_check_at, shipment_id)` slouží pro výběr dávky. K tabulce patří ShipmentTrackingCheck, ShipmentTrackingCheckRepository a ShipmentTrackingCheckService. Plánování i zápis spojit s vytvořením, změnou identity, doručením nebo zrušením ručního převzetí zásilky. Při změně identity resetovat snímek i chyby.

Samostatná plánovaná URL `GET /cron/tracking?token=…` dostane vlastní token z lokálního NEON, vlastní zámek MariaDB a samostatný interval v administraci hostingu. IMAP používá `GET /cron/imap?token=…` a vlastní plán. Oba běhy smějí pracovat současně. Druhé souběžné volání stejného trackingového cronu skončí HTTP 204. Úspěšný běh vrátí počty, systémové selhání HTTP 503. Logy a odpověď vynechají čísla zásilek, URL s číslem, klíče i surová těla.

Navržený start je jeden běh za 15 minut, nejvýše pět splatných zásilek a 18 sekund na dávku. Každý HTTP krok dostane timeout podle zbývajícího času s rezervou na zápis. Běžnou zásilku zkontrolovat jednou za čtyři hodiny, uloženou jednou za dvě hodiny. Po doručení ukončit kontroly, po zrušeném ručním potvrzení obnovit. U prošlé lhůty pokračovat řidčeji po omezenou dobu (návrh sedm dní), aby se zachytilo pozdní potvrzení či prodloužení. Náraz po migraci rozložit v čase.

HTTP 429 má odložit všechny požadavky k danému dopravci do Retry-After (bez hlavičky použít rostoucí odklad). Přes běhy uchovat tento čas v neveřejné cache. Timeout a 5xx odloží další pokus s rostoucí prodlevou, neznámé schéma nebo identita zablokují zápis pozorování. Jedna chyba ponechá prostor dalším dopravcům. Limit stažených bajtů platí i po dekompresi.

## Pořadí implementace a přijetí

1. **Vzorky a kontrakty.** Připravit syntetické HTML/JSON a záznam očekávaných metod, hlaviček a počtů požadavků. U Balíkovny převést [ověřené živé a syntetické scénáře](tracking.md#balíkovna--přímá-datová-odpověď) do regresních testů. Živý případ HTTP 200 s nulovým stavem a jedinou událostí `-3` vyhodnotit jako „nenalezeno“. HTTP 200 s HTML nebo neplatným JSON označit za chybu odpovědi. Cizí číslo, neznámý stav a rozpor stavu s historií nesmějí změnit zásilku ani přidat událost převzetí.
2. **Společný zápis a migrace.** Nad kopií databáze ve verzi v1.0.0 ověřit migraci a existující testy e-mailu. Otestovat souběh dvou zdrojů, pozdní událost, opakovaný import, dva vlastníky se stejným číslem a ruční potvrzení během požadavku.
3. **Tři dvojice.** Mohou vznikat souběžně po kroku 1. PPL musí odlišit doručení do výdejny a příjemci a zvládnout studenou i teplou cache. Zásilkovna musí zpracovat změnu lhůty včetně dne přechodu na letní čas. Balíkovna smí zapsat doručení až po ověření dat konkrétního balíku.
4. **Runner a cron.** Spojit kroky 2 a 3. Ověřit dva paralelní crony, vypršení rozpočtu mezi kroky PPL, omezení 429 i další běh po přerušeném zápisu. První ověření na Wedosu provést pro jednu povolenou zásilku každého dopravce. Porovnat údaje s veřejným detailem, potom zapnout dávky.
5. **Zařazení existujících zásilek.** Schválený rozsah zahrnuje nové i již evidované otevřené zásilky těchto tří dopravců s číslem. Migrace 002 zachová historii a rozloží první kontroly. Postup konfigurace je v [README](../README.md).
