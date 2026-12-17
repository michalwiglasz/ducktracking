# Návrh databáze

MariaDB s InnoDB, utf8mb4 a časy DATETIME v UTC. Cílová řada je 10.11, aktuálně na hostingu 10.11.18. Číselné primární a cizí klíče mají shodný typ BIGINT UNSIGNED. Jeden uživatel vlastní více zásilek, jedna zásilka může mít více událostí.

| Tabulka | Sloupce a význam | Omezení a indexy |
| --- | --- | --- |
| users | id, username VARCHAR(80), password_hash VARCHAR(255), created_at | PK id, UNIQUE username. Zvolit shodná pravidla velikosti písmen pro přihlášení i vytvoření účtu. |
| shipments | id, user_id, carrier VARCHAR(24), tracking_number VARCHAR(100) NULL, tracking_key VARCHAR(100) NULL, order_reference VARCHAR(100) NULL, tracking_url TEXT NULL, label a sender VARCHAR(255) NULL, destination_postcode VARCHAR(16) NULL, source VARCHAR(16) výchozí manual, created_at | PK id, FK user_id → users.id ON DELETE CASCADE, UNIQUE(user_id, carrier, tracking_key), INDEX(user_id, status, status_at, id), INDEX(user_id, carrier, order_reference). tracking_key porovnávat binárně. U všech dopravců odstranit bílé znaky z čísla i párovacího klíče, zachovat úvodní nuly, prefix a velikost písmen. |
| shipments – poslední stav ve stejném řádku | status VARCHAR(32), status_at DATETIME NOT NULL, pickup_name a pickup_address VARCHAR(255) NULL, last_notice_at DATETIME NULL | Stav z [číselníku](stavy.md), výchozí registered. |
| shipments – termíny | `estimated_delivery_at DATETIME NULL`, `pickup_until DATETIME NULL` | Samostatný odhad doručení a konec lhůty pro vyzvednutí. Oba údaje jsou volitelné. |
| shipments – doručovací okno | `delivery_window_start_at DATETIME NULL`, `delivery_window_end_at DATETIME NULL` | Obě hranice v UTC vyplnit společně. Konec musí být později než začátek. |
| shipment_pickup_credentials | shipment_id, ciphertext BLOB, display_mask VARCHAR(128), nonce BINARY(24), key_version, source (manual/email), effective_at DATETIME, updated_at, expires_at DATETIME NULL | PK a FK shipment_id → shipments.id ON DELETE CASCADE. Šifrovat pomocí libsodium XChaCha20-Poly1305 s novou náhodnou nonce při každém zápisu, ID zásilky jako přidružená data. Klíč mimo databázi, Git a veřejný adresář. INDEX(expires_at) pro dávkové mazání. |
| shipment_events | id, shipment_id, source (manual/email), event_kind, event_key BINARY(32), occurred_at NULL, received_at, status VARCHAR(32) NULL, estimated_delivery_at, delivery_window_start_at, delivery_window_end_at a pickup_until DATETIME NULL, location VARCHAR(255) NULL | PK id, FK shipment_id → shipments.id ON DELETE CASCADE, UNIQUE(shipment_id, source, event_key), INDEX(shipment_id, event_at, id). |
| mailboxes | id, user_id, mailbox_key, enabled, nonce, ciphertext, uidvalidity, last_uid, last_attempt_at, last_success_at, last_error_code | UNIQUE(user_id, mailbox_key), FK user_id → users.id ON DELETE CASCADE. Konfigurace včetně hesla je šifrovaná. HMAC umožňuje změnit heslo bez ztráty kurzoru. |
| allowed_forwarders | user_id, address VARBINARY(254) | PK (user_id, address), FK na users s ON DELETE CASCADE. Přesná adresa přeposílatele, doména malými písmeny. |
| import_messages | user_id, delivery_key BINARY(32), source VARCHAR(64), mailbox_id, shipment_id, outcome, received_at, processed_at, subject, from_addresses, to_addresses | PK (user_id, delivery_key), FK na users s ON DELETE CASCADE. Klíč je HMAC zdroje a jeho stabilního identifikátoru doručení. shipment_id odkazuje na zásilku vlastníka při přidání, aktualizaci i duplicitním avízu. Při smazání zásilky se vazba vynuluje a výsledek importu zůstává. mailbox_id rozlišuje importní schránky stejného vlastníka a zůstává u záznamu i po odebrání připojení. Adresu a složku pro nadpis historie načítá aplikace z nastavení schránky. received_at je čas přijetí ze serverového INTERNALDATE v UTC, processed_at je čas zpracování importem. U nových záznamů ukládá adresy vnějších hlaviček a zkrácený předmět s maskovanými identifikátory. Předměty zmiňující PIN, heslo či kód nahradí popisem. Historie příjmu řadí zprávy vlastníka od nejnovější podle indexu (user_id, processed_at, delivery_key). Výsledky jsou created, updated, duplicate, sender_denied, too_large, needs_review a ignored. |
| login_limits | scope VARCHAR(16), key_hash BINARY(32), attempts INT UNSIGNED, expires_at DATETIME | Složený PK (scope, key_hash), INDEX(expires_at). Pro limit podle účtu a adresy použít samostatné čítače s atomickým navýšením. Klíčem je HMAC normalizovaného jména nebo síťové adresy s neveřejným klíčem aplikace. |
| notification_preferences | user_id, new_shipment, ready_for_pickup, disabled_carriers JSON, updated_at | PK a FK na uživatele s ON DELETE CASCADE. Chybějící řádek znamená oba typy vypnuté. Prázdné pole výjimek povoluje všechny dopravce a obchody pro zapnuté typy. |
| web_push_subscriptions | id, user_id, browser_key, subscription_key, nonce, ciphertext, key_version, created_at, updated_at | PK id, FK na uživatele s ON DELETE CASCADE. Unikátní HMAC otisky prohlížeče a endpointu. Doručovací adresa, klíče a základ URL aplikace odvozený při registraci jsou v šifrovaném obsahu odběru. |
| notification_deliveries | id, user_id, shipment_id, subscription_id, kind, test_run_id, state, attempts, available_at, expires_at, lease_token, lease_until, finished_at, last_error_code, created_at | PK id, FK na uživatele, zásilku a odběr s ON DELETE CASCADE. Unikátní (user_id, shipment_id, kind, subscription_id, test_run_id). Prázdný `test_run_id` patří skutečné události. Každý ruční test ve vývojovém režimu má vlastní náhodný identifikátor. Indexy pro termín dalšího pokusu, expiraci a úklid dokončených položek. |

Migrace `004_ikea.sql` rozšiřuje výčet `shipments.carrier` o `ikea`. Osobní odběry IKEA se párují podle vlastníka a čísla objednávky. Rezervovaný termín odběru používá stávající dvojici sloupců pro časové okno.

Migrace `006_store_pickups.sql` přidává do stejného výčtu `luxor`, `penerini` a `datart` a rozšiřuje `shipments.status` o `cancelled`. Osobní odběry se párují podle vlastníka, obchodu a čísla objednávky.

Migrace `007_notifications.sql` přidává tři tabulky oznámení. Záznam doručení vzniká ve stejné transakci jako přijatá změna zásilky a u IMAP i posun kurzoru. Práci rezervuje podmíněný zápis s náhodným tokenem a expirací. Výsledek smí zapsat držitel aktuální rezervace. Síťový přenos probíhá mimo databázovou transakci.

## Indexy používané aplikací

Archiv používá rovnost vlastníka a stavu a rozsah nad časem změny stavu. Přehled vybere otevřené stavy a poslední tři dny doručených ze stejného složeného indexu. Výsledky několika stavů následně seřadí podle času a ID. Čas změny je vyplněný od založení zásilky. Původní index vlastníka a času založení neodpovídal filtru ani řazení.

Historie používá vypočtený sloupec `event_at = COALESCE(occurred_at, received_at)`. Index zásilky, času události a ID slouží k řazení historie i vyhledání posledního avíza. Unikátní klíč události chrání opakované importy. Samostatný neunikátní index objednávky umožňuje najít všechny části objednávky vlastníka. Unikátní index čísla zásilky je nadále nutný pro párování podle dopravce.

Vyhledání přihlašovacího jména používá unikátní index a omezení pokusů složený primární klíč. Přístup ke kódu podle zásilky používá primární klíč. Indexy expirace slouží průběžnému úklidu kódů a záznamů pokusů.

## Zápis a párování


event_key je SHA-256 stabilního externího ID nebo kanonické kombinace kódu, původního času a místa. Záložní otisk musí rozlišit také typ avíza a doloženou změnu termínu. Čas zpracování do otisku nevstupuje. Při úspěšném čtení vložit nové události a aktualizovat souhrn v jedné transakci. Opožděná událost doplní historii, souhrn vychází z posledního potvrzeného stavu. Adresu udržovat jen pro příslušné výdejní místo. Surové zprávy se běžně neukládají.

U vlastní dopravy Alzy přijmout číslo objednávky i před přidělením čísla zásilky. Vyžadovat alespoň jednu referenci. Index (user_id, carrier, order_reference) je neunikátní kvůli rozděleným objednávkám. Zpráva o zpoždění může aktualizovat odhad a vytvořit událost při zachování poslední potvrzené fáze přepravy. Do historie událostí, chyb a logů ukládat pouze pole bez výdejního kódu.

Číselník zahrnuje PPL, Zásilkovnu, Balíkovnu, GLS, DPD a vlastní dopravu Alzy. Název sítě boxů patří do výdejního místa. Výdejní PIN lze uložit i během přepravy. PIN pro změnu dispozic se neukládá. Vlastníka importované zprávy určuje vazba na mailboxes.user_id. Duplicitně doručená avíza s novým UID zachytí deduplikace událostí u zásilky. Těla zpráv po zpracování neukládat.

tracking_url uchovává volitelný přímý odkaz na detail zásilky u dopravce nebo detail objednávky u Alzy. Odkaz může obsahovat neveřejný identifikátor. Číst jej pouze v kontextu vlastníka a vynechat z logů.

Popisek vyplňuje vlastník a import jej zachová. Popisek i odesílatel mohou při prvním importu chybět. Pokud je zadáno číslo zásilky, ve stejném zápisu vyplnit tracking_key. Při párování jen podle objednávky uzamknout řádek vlastníka a zopakovat vyhledání před založením zásilky. Toto pravidlo používá ruční formulář i import. Více odpovídajících dodávek vyžaduje ruční volbu vlastníka.

## Import, pořadí avíz a soukromí

- Každá zpráva se zpracuje v jedné transakci zahrnující import_messages, případné změny zásilky, událost, PIN a posun last_uid. Při výpadku IMAP uložit chybu ke schránce. Po změně UIDVALIDITY začít s novým kurzorem. Pro budoucí dohledání originálu podle UID musí adaptér evidovat vazbu na schránku. Společná evidence uchovává pouze otisk identity doručení.
- status_at označuje čas poslední změny fáze, last_notice_at nejnovější původní avízo. Událost o zpoždění může mít status NULL a vlastní estimated_delivery_at. Připomínka může mít vlastní pickup_until. Tyto hodnoty v historii zachovají původní i revidovaný termín. U starší zprávy se stav ani novější údaje nevracejí zpět. Přechody kontrolovat při zápisu nad uzamčeným řádkem zásilky podle [číselníku](stavy.md).
- U PINu effective_at zachycuje čas zdrojového avíza nebo ruční opravy, updated_at čas zápisu. Ověřit vlastníka před čtením i změnou. Při ručním potvrzení uložit předchozí fázi do status_before_delivery a kód skrýt. Zrušení potvrzení obnoví předchozí stav a zpřístupní dosud platný PIN. Expirovaný kód přestat zobrazovat ihned a fyzicky odstranit při nejbližším URL cronu. Pozdě došlé avízo jej u uzavřené zásilky znovu nezaloží.

Při změně odhadu uložit k události přesně oznámenou podobu termínu. Nové okno v souhrnu nahradí předchozí odhad a vyprázdní estimated_delivery_at. Nový samostatný odhad naopak vyprázdní obě hranice okna. Avízo bez aktualizace termínu souhrn zachová. Při deduplikaci podle obsahu zahrnout obě hranice do otisku události.
