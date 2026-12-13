# Architektura DuckTracking

Malá serverově vykreslovaná aplikace pro PHP 8.3+, Nette Application, Forms, Security, Database a Latte. Composer závislosti lze sestavit lokálně a na hosting přenést i vendor. Document root ukazuje do www/. Konfigurace s klíči, logy a zapisovatelná složka temp patří mimo něj. Provoz vyžaduje PDO MariaDB, přístup z webového PHP ke schránce přes IMAP/TLS a URL cron hostingu.

## Uživatelský průchod

Uživatel může založit zásilku ručně s dopravcem, číslem, popiskem a odesílatelem. U vlastní dopravy Alzy stačí číslo objednávky. Stejnou evidenci plní import avíz. Přehled se načte z MariaDB a ukazuje poslední potvrzenou fázi, čas avíza, výdejnu, termín a masku platného výdejního PINu. Fáze i pravidla pro přeskočené či opakované kroky určuje [číselník stavů](stavy.md).

V přehledu přidat sloupec **Sledování**. Odkaz „Sledovat zásilku“ otevře detail u dopravce, u Alzy použít „Detail objednávky“. Pokud adresa chybí, zobrazit pomlčku. Adresu lze doplnit či opravit v ručním formuláři. Parser použije odkaz z pole pro sledování konkrétní zásilky. U každé šablony ověřit účel odkazu a přesnou cílovou doménu. Pro ruční zadání i import povolit pouze HTTPS na schváleném hostiteli dané služby, bez přihlašovacích údajů v URL. Platební, dispoziční a marketingové odkazy vynechat. Neznámé přesměrování automaticky nerozbalovat. Při shodě uložit adresu včetně potřebných parametrů, prázdným nebo starším avízem ji nepřepisovat. Odkaz otevírá prohlížeč vlastníka s referrerpolicy="no-referrer".

## Hranice komponent

Nette presentery obsluhují formuláře a přehled. Import načte MIME zprávu a vybere parser podle důvěryhodného původu a šablony. Parser vrátí reference, doménovou událost, čas a doložená volitelná pole. ShipmentService provede párování, použije pravidla přechodů a zapíše historii i souhrn. Repository omezuje čtení a zápis na vlastníka ze session nebo z konfigurace schránky.

### Implementovaná ruční evidence

Vstupní www/index.php spustí Nette Application. Bootstrap načítá konfiguraci hostingu a sestavuje služby podle config/services.neon. Web i nástroj pro vytvoření účtu používají stejný DI kontejner.

- Každý dopravce má vlastní DI službu v app/Model/Carrier. Registr je vybírá podle kódu a poskytuje nabídku formuláři. Stabilní hodnoty stavů i jejich české názvy definuje PHP enum ShipmentStatus.
- SignPresenter obsluhuje přihlášení a odhlášení přes Nette Security. Modelová služba UserService ověřuje heslo a limity pokusů.
- ShipmentPresenter obsluhuje Nette formulář a uživatelské akce. Identitu vlastníka předává ze session. Oba presentery mají vlastní Latte šablonu a společný layout.
- ShipmentService koordinuje transakci pro uložení a převzetí. ShipmentRepository čte a zapisuje zásilky přes Nette Database. Historii zajišťují ShipmentEventService a ShipmentEventRepository. PickupCredentialService spravuje šifrování a zpřístupnění výdejních kódů.

## Společný příjem automatických avíz

Vstupem pro IMAP, webhook a další zdroje je služba `ImportedMessageService::receive(IncomingEmail)`. Adaptér předá původní MIME zprávu, vlastníka určeného z konfigurace schránky či ověřeného směrování příjemce, stabilní název zdroje a identifikátor doručení. Pro IMAP musí identifikátor rozlišit schránku, složku, UIDVALIDITY a UID. Webhook musí při opakovaném předání dodat stejný identifikátor.

Adaptér vybere adresu pro kontrolu podle způsobu doručení. Při nejednoznačné adrese předá null. Povolené adresy spravuje přihlášený vlastník v **Nastavení → Příjem pošty** (`/settings/mail`). Prázdný seznam automatický příjem odmítá.

Služba zamkne řádek vlastníka. Opakování potvrzeného doručení vrací původní výsledek, včetně zamítnutí. Ruční kontrola schránky může znovu zpracovat výsledek `needs_review` ve stejné schránce. Starší zprávu vybere podle shody uloženého otisku s UID a aktuálním UIDVALIDITY. Pokus aktualizuje původní řádek historie a nesnižuje kurzor. Každé nové zpracování projde kontrolou adresy a velikosti a stejnou službou EmailImport jako ruční nahrání. Neznámá šablona nebo nejednoznačná zásilka dostane výsledek `needs_review`. Evidence výsledku, zásilka, historie i PIN sdílejí transakci. Technická chyba se propaguje volajícímu a umožní nový pokus. Adaptér může stejnou transakci rozšířit o vlastní kurzor. Ve společné evidenci se neukládá MIME ani heslo pro vyzvednutí.

## Spouštění přes URL cron

IMAP import spouští HTTPS GET `/cron/imap?token=<cron_token>` z URL plánovače. Token a šifrovací klíč jsou v `config-local.neon` mimo veřejný adresář. Importér používá TLS na portu 993, schránku a složku z šifrovaného nastavení uživatele a seznam povolených odesílatelů. Zprávy čte po UID s `BODY.PEEK[]`, takže je nemaže ani nemění jejich příznaky. Dávka má nejvýše 20 zpráv.

1. Použít náhodný token s alespoň 32 bajty entropie. Jeho otisk ověřit v konstantním čase ještě před přístupem k poště. Konfiguraci uchovat mimo veřejný adresář. URL v plánovači chránit jako heslo, v aplikačních i hostingových access logách zajistit maskování dotazu a umožnit výměnu tokenu. Vrátit jen stručný výsledek s Cache-Control: no-store. Chybný token vrátí 403.
2. Získat pojmenovaný MariaDB zámek GET_LOCK s nulovým čekáním na stejném vyhrazeném spojení po celý běh. Při souběhu vrátit 204. Kladné `max_execution_time` určuje rozpočet od začátku požadavku se dvěma sekundami rezervy pro dokončení odpovědi. Při hodnotě `0` má import 18 sekund od svého spuštění. Další schránky a e-maily přestává otevírat dvě sekundy před koncem svého rozpočtu. Síťové čekání se omezuje i na úrovni jednotlivých operací IMAP. Zpracovat omezenou dávku zpráv, mezi schránkami střídat pořadí.
3. Číst zprávy postupně podle IMAP UID. Síťové čtení provést mimo transakci. V jedné transakci uložit výsledek zprávy, změny zásilky i posun kurzoru. Neznámou šablonu označit ke kontrole a pokračovat. Při přerušení naváže příští zavolání od poslední potvrzené zprávy. Změna UIDVALIDITY zahájí nový průchod složkou s deduplikací doménových událostí.
4. Uzavřít spojení a uvolnit zámek ve finally. Úspěšná dávka vrátí 200 i tehdy, když další zprávy zbývají. Dočasná nedostupnost schránky vrátí 503 a uloží čas a typ chyby. Další pokus zajistí pravidelné zavolání stejné URL. Čištění prošlých PINů provést v omezené dávce v témže běhu, při zobrazení vždy ověřit platnost.

## Přihlášení a nasazení

První účet může správce připravit lokálně a na hosting vložit pouze hotový hash. Použít Nette Security Passwords nebo password_hash(PASSWORD_DEFAULT), password_verify a přepočet při password_needs_rehash. Přihlašovací formulář vrací stejnou chybu pro chybné jméno i heslo. Omezit pokusy podle účtu a zdrojové adresy ve sdíleném úložišti s expirací. Při přihlášení obnovit ID session, cookies Secure, HttpOnly a SameSite=Lax, po odhlášení zneplatnit identitu. Změny z uživatelských formulářů pouze přes POST s kontrolou původu přes Nette HTTP `isFrom(FetchSite::SameOrigin)`. Nette vyhodnocuje hlavičku `Sec-Fetch-Site`; při její absenci používá vlastní cookie se SameSite=Strict. Produkční režim bez veřejného Tracy debuggeru.

## Výdejní kód

V detailu zásilky lze zadat nebo opravit PIN či slovní heslo. Stejná služba přijme kód z rozpoznaného pole avíza. Řetězec zachová počáteční nuly i velikost písmen. Chybějící hodnota ani starší avízo kód nepřepíšou. Při rozporu s ruční opravou vyžádat potvrzení vlastníka. Při zápisu se vedle šifrovaného PINu uloží maska z hvězdiček a původních mezer. Tato metadata prozrazují délku a rozmístění mezer. Přehled a detail čtou pouze masku. Tlačítko pro odkrytí odešle POST se stejnou kontrolou původu. Server znovu ověří vlastníka, stav zásilky a expiraci a vrátí rozšifrované hodnoty s hlavičkou `Cache-Control: no-store`. Při skrytí klient znovu zobrazí masku. Ruční potvrzení kód skryje a zrušení potvrzení umožní znovu zobrazit platný kód.

## Provoz pouze z e-mailů

Uživatel nastaví pravidlo pro kopírování avíz do vyhrazené složky nebo vlastní importní schránky. Krátký cron ji přečte přes IMAP s TLS. Před nasazením ověřit možnost připojení z hostingu a podporovanou autentizaci schránky.

Každá schránka nebo importní složka má pevně určeného vlastníka. Parser čte textovou či HTML část MIME jako data, nestahuje obrázky ani odkazy. Před předáním parseru kontroluje import adresu proti seznamu vlastníka. Přiřazení vyžaduje shodu vlastníka a čísla zásilky, u Alzy také připadá v úvahu číslo objednávky. Pokud jedna objednávka obsahuje více dodávek, výzvu bez jednoznačné reference nabídnout k ručnímu přiřazení.

Zpracování zprávy a zápis změn uzavřít v jedné transakci. Čas posledního avíza ukázat u stavu. Samotné potvrzení nákupu u Alzy znamená „Připravuje se“, stav „K vyzvednutí“ vyžaduje výslovnou výzvu. Ticho ve schránce stav nemění. Když potvrzení vyzvednutí nepřijde, uživatel může balík označit jako vyzvednutý. Selhání připojení ke schránce zobrazit jako chybu importu.

### Pravidla odvozená ze vzorků

- Z 26 zpráv má 23 při přednostní volbě textové části tělo HTML a tři prostý text. Dekódovat MIME a znakovou sadu, u HTML zachovat pořadí popisku a hodnoty i přes sousední buňky. Ignorovat skryté náhledy, opakovaný překlad, patičku a otevírací dobu.
- V rozvozových avízech DPD („doručíme dnes mezi …“) a PPL („dnes vám budeme v čase … doručovat“) přečíst začátek i konec okna, včetně zápisu s mezerami kolem pomlčky. „Dnes“ vyhodnotit podle data původního avíza v Europe/Prague i při importu následující den. Číst jen z věty o doručení. Neúplný či nejednoznačný interval ponechat ke kontrole. V přehledu otevřené zásilky zobrazit například „Doručení dnes 13:47–14:47“, pro jiný den uvést datum. Po přechodu do výdejny či převzetí ponechat dřívější okno v historii.
- Rozpoznat dopravce a konkrétní šablonu, pak teprve číst pole. U všech dopravců z čísla zásilky odstranit bílé znaky a zachovat prefix i úvodní nuly. U kódu spojovat oddělené číslice jen v identifikovaném poli dané šablony.
- Stav a výdejní kód aktualizovat nezávisle. Předčasně dodaný PIN neznamená připravenost. Připomínka ponechá stav „K vyzvednutí“ a může upřesnit termín. Uložit čas z výslovného údaje pro vyzvednutí, v českých avízech se zohledněním Europe/Prague.
- U Alzy spárovat „Obj. č.“ i „objednávky č.“ z předmětu s číslem objednávky v těle. Vlastní dopravu potvrzuje položka „Doprava - AlzaBox“ nebo výslovná informace o uložení. Zmínku o vracení zboží v patičce ignorovat.
- „Už to chystáme“ zobrazit jako přípravu. Zpoždění evidovat jako událost s novým odhadem doručení. Teprve „Připraveno v AlzaBoxu“ potvrzuje možnost vyzvednutí. Z úvodního sdělení přečíst název a adresu boxu. Výdejní kód, částka a konec uložení mají sousední sloupce. Párovat hlavičky s hodnotami podle sloupce a mezery odstranit jen v poli kódu. Platební QR a variabilní symbol ignorovat.
- Termíny Alzy jsou ve vzorcích bez roku. Rok určit vůči datu zprávy v Europe/Prague včetně přechodu prosinec–leden, případně ověřit uvedený den v týdnu. Při nejasnosti termín ponechat prázdný. Syntetický test má přehrát všechna tři avíza jedné objednávky i opožděné doručení zprávy o zpoždění po výzvě.
- Ověřit anonymizované dvojice zpráv pro cestu do boxu a skutečné uložení, oba druhy PINu PPL a rozdílný význam převzetí u Balíkovny a Zásilkovny. Zahrnout také kód rozdělený mezerami, starší připomínku po doručení a opakovaný import stejné výzvy. Vzorky pro automatické testy vytvořit synteticky.

## Pořadí realizace

[Plán implementace](implementace.md) uvádí závislosti, použitelné milníky a ověření každé fáze.

## Rozhraní pro parsování e-mailů

Vstupem služby EmailParser je obsah jedné zprávy .eml. EmailDecoder převádí MIME, znakovou sadu a kódování hlaviček na EmailMessage s adresou From, předmětem, datem a textem. CarrierEmailParser přijímá EmailMessage a vrací ShipmentNotice nebo null pro cizí či nerozpoznanou šablonu. Další implementaci stačí zaregistrovat jako službu v services.neon. DI předá všechny parsery společnému vstupu.

ShipmentNotice obsahuje kód dopravce, číslo zásilky, ShipmentStatus, druh události a volitelné údaje pro přehled. Časy jsou v UTC. U PPL se připomínka liší od první výzvy druhem události, obě potvrzují možnost vyzvednutí. From a předmět slouží k rozpoznání šablony. Před automatickým zápisem musí import nezávisle vyhodnotit důvěryhodnost zprávy a vlastníka schránky. Parser provádí pouze lokální čtení.


## Model zásilky a dopravce

Repozitář převádí řádky MariaDB na typované objekty `Shipment` a `ShipmentEvent`. Zásilka obsahuje `ShipmentStatus` a konkrétní objekt `Carrier` z registru dopravců. Životní cyklus, formulář i historie jsou společné všem zásilkám. Rozdíly při ověření reference, sestavení odkazu a vytvoření obsahu QR kódu patří dopravci. Například `Alza` umí sledovat objednávku podle její reference. Toto složení funguje i při změně dopravce v ruční editaci.

### Nastavení IMAP pro vlastníka

Na stránce **Příjem pošty** vlastník zadá veřejný server IMAP s IPv4, e-mailovou adresu schránky jako přihlašovací jméno, heslo a složku. Připojení používá TLS na portu 993. Pro samostatnou importní adresu stačí INBOX. Pro změnu hesla uloží stejné přihlašovací jméno, server a složku s novým heslem. Databázový kurzor zůstane zachován. Vypnutím příjmu se pozastaví ruční i plánovaný import. Zapnutí naváže od uloženého kurzoru. Samostatná akce po potvrzení smaže připojení včetně přihlašovacích údajů a kurzoru. V tabulce mailboxes je konfigurace šifrována pomocí XChaCha20-Poly1305 s náhodnou nonce a s vazbou na vlastníka a identitu schránky.

IMAP používá vnější hlavičky zprávy. Pokud To obsahuje adresu importní schránky, kontroluje jediné From. Jinak kontroluje jedinou adresu v To. Při chybějící nebo nejednoznačné rozhodující adrese import zprávu odmítne. Toto pravidlo filtruje podle deklarovaných adres. Autenticitu odesílatele samo neprokazuje.

## Web Push

`EmailImport` a `ShipmentTrackingCheckService` předávají modelu oznámení přijatou změnu zásilky. `NotificationDeliveryService` vybere typ podle stavu a nastavení vlastníka a uloží položky pro jeho aktivní odběry. V IMAP se ID nových položek vracejí z transakce, která zároveň posunula kurzor schránky. Po uvolnění zámku IMAP proběhne v témže požadavku omezený pokus o odeslání.

Uživatel může pro oba typy automatických oznámení vypnout vybrané dopravce nebo obchody. Ukládají se jen výjimky, takže výchozí nastavení pokrývá i nové dopravce. Před zařazením i před odesláním model použije uloženého dopravce zásilky. Změna nastavení sama nevytváří položky ve frontě.

`/cron/notifications` používá vlastní token a obsluhuje zbývající frontu, tracking i opakované pokusy. Bezpečné převzetí práce a zápis výsledku zajišťuje rezervace v databázi. Před každým odesláním model ověří oprávnění vlastníka a odběr. U skutečných událostí ověří také preferenci a příslušný stav zásilky. Transport posílá pouze přes HTTPS na schválené push endpointy a odmítá přesměrování. Titulek oznámení uvádí událost a popisek zásilky. Text obsahuje dopravce a adresu výdejního místa. Pokud je známý jen název výdejního místa, zobrazí se název. Kliknutí vede na interní detail. Základ včetně podadresáře aplikace se při registraci odvodí z Nette HTTP požadavku stejného původu a uloží do šifrovaného odběru. HTTPS je povinné s výjimkou HTTP na místní loopback adrese ve vývojovém režimu. Při odesílání se použije základ z tohoto odběru bez ohledu na adresu, na které se spustil cron nebo import.

Ve vývojovém režimu se zapnutými oznámeními může vlastník z nabídky zásilky vyvolat kterýkoli typ oznámení. Test používá stejnou frontu, rychlý pokus, obsah a odkaz jako skutečná událost. Každý test má vlastní klíč a vyprší po deseti minutách. Výslovný test lze odeslat bez ohledu na stav zásilky a předvolby typu a dopravce. Po vypnutí vývojového režimu se čekající testy neodesílají.

Moderní Safari může oznámení zobrazit deklarativně. Prohlížeče se standardním Web Push používají [service worker](../www/push-worker.js), který otevře detail i ze zavřené karty. Nette presenter spravuje přihlášení zařízení a volby uživatele. Registrace používá POST ze stejného původu a server vazbu zařízení ověřuje i při odpojení nebo odhlášení. [Plán oznámení](ios-notifikace.md)
