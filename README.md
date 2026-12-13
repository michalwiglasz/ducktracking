# DuckTracking

Soukromý přehled příchozích zásilek pro PHP 8.3+ a MariaDB 10.11. Zásilky lze zadávat ručně, importovat ze souboru EML nebo automaticky načítat z pošty přes IMAP. Volitelná kontrola webů dopravců doplňuje stav i bez dalšího e-mailu.

## Zprovoznění

Potřebujete PHP s rozšířeními Calendar, cURL, DOM, mbstring, PDO MySQL, Sodium a XMLWriter, databázi MariaDB a závislosti z Composeru. Pro příjem pošty musí webové PHP umět odchozí spojení přes TLS na portu 993. Aplikace se připojuje přes OpenSSL a síťové streamy.

### Lokálně v Dockeru

Projekt připravíte těmito příkazy z jeho kořene.

```sh
composer install
cp config/local.example.neon config-local.neon
php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'
```

Výsledek posledního příkazu vložte do `secretKeyBase64` v `config-local.neon`. Ostatní parametry pro Docker převezměte z tohoto příkladu.

```neon
parameters:
	development: true
	dsn: 'mysql:host=db;dbname=ducktracking;charset=utf8mb4'
	dbUser: 'duck'
	dbPassword: 'local-development'
	secretKeyBase64: 'SEM_VLOŽTE_VYGENEROVANÝ_KLÍČ'
	imapCronToken: ''
	trackingCronToken: ''
```

```sh
docker compose up -d --build
```

Compose při prvním spuštění s prázdným datovým svazkem načte všechny SQL soubory z [migrations](migrations). Pokud svazek už máte, použijte postup v části [Aktualizace](#aktualizace).

Vytvořte účet podle návodu níže a přihlaste se na [http://127.0.0.1:8083/](http://127.0.0.1:8083/). Z mobilu na stejné Wi-Fi otevřete `http://<IPv4 adresa počítače>:8083/`. Vývojový web je dostupný na všech IPv4 rozhraních počítače. Spouštějte ho v důvěryhodné síti.

### Na sdíleném hostingu

1. Připravte MariaDB a v prázdné databázi importujte soubory z [migrations](migrations) ve vzestupném pořadí od `001_initial.sql`, například přes phpMyAdmin.
2. Sestavte závislosti příkazem `composer install --no-dev --optimize-autoloader`. Pokud na hostingu nemáte Composer, spusťte jej lokálně a nahrajte aplikaci včetně adresáře `vendor/`. Použijte závislosti z `composer.lock`.
3. Nastavte veřejný kořen webu na `www/` a zapněte HTTPS. Na Apache je potřeba `mod_rewrite` a povolení pravidel z `www/.htaccess`, aby fungovaly například cesty `/settings/mail` a `/shipments/import`.
4. Vytvořte `config-local.neon` podle [vzoru](config/local.example.neon). Nastavte `development: false`, vyplňte DSN, databázového uživatele a heslo podle údajů hostingu a vygenerujte si `secretKeyBase64` stejným příkazem jako výše. Pro příjem EML nastavte limit PHP pro nahrávání alespoň na 2 MiB a limit velikosti POST o něco výš.
5. Ověřte, že PHP může zapisovat do pracovního adresáře a do `var/log`. Vlastní cesty lze nastavit v `config-local.neon` pomocí `tempDir` a `logDir`. Uložte je mimo veřejný adresář stejně jako aplikační kód a konfiguraci.
6. Vytvořte účet a podle potřeby nastavte [příjem pošty](#automatický-import-přes-imap) a [URL cron](#plánování-přes-url-cron).

Web i CLI čtou konfiguraci z `config-local.neon`. Git tento soubor ignoruje. Existující instalace mohou používat původní `config/local.neon`, dokud nevytvoříte nový soubor. Bezpečně zálohujte databázi i původní `secretKeyBase64`. Po výměně klíče aplikace nepřečte dříve uložené výdejní kódy a nastavení IMAP schránek.

### Vytvoření účtu

Skript přijímá uživatelské jméno jako argument a heslo o délce 12 až 72 bajtů ze standardního vstupu. Účet v Dockeru vytvoříte z kořene projektu těmito příkazy pro zsh.

```zsh
read -rs 'duck_password?Heslo nového uživatele: '
printf '%s' "$duck_password" | docker compose exec -T web php bin/create-user.php spravce
unset duck_password
```

Při spuštění přímo na hostingu nebo stroji s přístupem k databázi použijte místo příkazu s `docker compose exec` samotné `php bin/create-user.php spravce`. PHP CLI musí mít přístup ke stejné databázi a ke stejnému konfiguračnímu souboru jako web. Hostitel `db` z příkladu funguje uvnitř sítě Compose. Hláška **Nastavte 32bajtový klíč aplikace** znamená, že `secretKeyBase64` není platný Base64 zápis 32 bajtů.

### Aktualizace

Zálohujte databázi a konfiguraci, použijte dosud neprovedené migrace ve vzestupném pořadí a poté nasaďte kód a odpovídající závislosti. SQL soubory, které už v databázi proběhly, znovu nespouštějte. Platí to i pro existující databázový svazek Dockeru.

| Stav databáze | Migrace do aktuálního schématu |
| --- | --- |
| Prázdná databáze | 001–007 |
| Instalace podle tagu v1.0.0 | 002–007 |
| Instalace podle tagu v1.1.0 | 004–007 |
| Už provedená migrace 004 | 005–007 |
| Instalace podle tagu v1.2.0 | 006–007 |
| Instalace podle tagu 1.3.0 | 007 |

Migrace `002_carrier_tracking.sql` zařadí i stávající otevřené zásilky PPL, Zásilkovny a Balíkovny s číslem a rozloží jejich první kontroly do čtyř hodin. Pokud v plánovači ještě používáte původní cestu `/cron/import`, nahraďte ji cestou `/cron/imap`.

Migrace `007_notifications.sql` přidává nastavení a frontu oznámení. Stávající zásilky a účty zachovává. Oznámení začnou vznikat pro nové události až po zapnutí na serveru a v nastavení uživatele.

## Používání

1. V menu zvolte **Přidat zásilku** a vyberte dopravce, obchod nebo **Osobní odběr**. U dopravce zadejte číslo zásilky, u obchodu nebo osobního odběru číslo objednávky. Podle potřeby doplňte odesílatele, vlastní popisek, výdejní kód a odkaz na sledování. Kde to dopravce umožňuje, aplikace odkaz sestaví z reference.
2. Přehled odděluje zásilky k vyzvednutí, ve zpracování, zmeškané, nedávno doručené a nedávno stornované. Doručené, stornované a zmeškané zásilky zůstávají v přehledu tři dny od doručení, storna nebo konce lhůty k vyzvednutí. Starší najdete v **Archivu zásilek**. Na mobilu se detail otevře klepnutím na kartu a přehled lze obnovit tahem dolů.
3. Detail ukazuje historii a podle dostupných údajů také místo výdeje, odhad doručení, časové okno nebo konec úložní doby. Z nabídky na kartě můžete zásilku upravit, otevřít sledování v nové kartě nebo potvrdit doručení. Potvrzení lze zrušit.
4. Výdejní kódy jsou ve výchozím stavu skryté. V přehledu je lze odkrýt hromadně nebo u jednotlivé zásilky. Kód aplikace načte po vyžádání. QR kód Zásilkovny obsahuje výdejní kód. U připravené objednávky Luxoru obsahuje číslo objednávky.

### Ruční import e-mailu

V menu zvolte **Importovat email** a vyberte jeden soubor `.eml` do 2 MiB. Soubor můžete přetáhnout na formulář nebo přímo na přehled. Import po úspěchu ukáže, která zásilka vznikla nebo se aktualizovala. Opakované nahrání stejného avíza nevytváří další událost.

Použijte původní avízo nebo přeposlanou zprávu, ve které zůstalo původní avízo jako příloha EML nebo v těle s původními hlavičkami. Aplikace umí zpracovat i vnořené přeposlání. České časy bez uvedeného pásma vykládá v časovém pásmu Prahy.

### Podporovaná avíza

| Služba | Co lze importovat z e-mailu | Automatická kontrola webu |
| --- | --- | --- |
| PPL | Přeprava, rozvoz, neúspěšný pokus, výdej a připomínky | Ano |
| Zásilkovna | Převzetí, uložení a připomínky | Ano |
| Balíkovna | Převzetí, rozvoz, uložení a doručení | Ano |
| DPD | Přeprava, rozvoz a uložení | |
| GLS | Převzetí, uložení a doručení | |
| Alza | Vlastní dodání Alzy do AlzaBoxu a storno již evidované objednávky | |
| DATART | Osobní odběr na prodejně včetně RYCHLARTu | |
| IKEA | Osobní odběr v obchodě nebo vlastním výdejním místě IKEA | |
| Luxor | Osobní odběr na prodejně. Daňový doklad uzavírá již evidovanou objednávku. | |
| Penerini | Osobní odběr na prodejně v Brně | |
| Martinus, Vaše-krmivo.cz | Osobní odběr na prodejně | |

Zásilka externího dopravce uložená v AlzaBoxu se importuje z avíza daného dopravce. IKEA přeplánování bez čísla objednávky aplikace neumí přiřadit. Konkrétní podporované šablony popisuje [přehled avíz](docs/tracking.md).

Aktuální seznam původních adres dopravců a obchodů najdete v **Příjmu pošty → Podporovaní odesílatelé avíz**. Pro vytvoření poštovního pravidla použijte **Kopírovat adresy**, které připraví jednu adresu na řádek, nebo **Stáhnout vizitku**, která uloží jeden kontakt se všemi adresami do souboru VCF.

## Automatický import přes IMAP

Pro Seznam Email Profi si na své doméně založte samostatnou importní schránku, například `aviza@example.cz`. Vyhrazené schránce stačí složka `INBOX`. Pokud schránku používáte i k jiné poště, lze v nastavení DuckTrackingu zvolit vyhrazenou složku pro avíza. Každý účet v aplikaci si spravuje vlastní schránky a vlastní seznam povolených přeposílatelů.

### Přeposílání ve vaší poště

V hlavní schránce, kam dostáváte avíza, nastavte pravidlo, které je podle původního odesílatele přepošle do importní schránky. Adresy pro filtr vezměte ze seznamu **Podporovaní odesílatelé avíz**. Při prvním testu stačí přeposlat jedno podporované avízo ručně.

V **Nastavení → Příjem pošty** přidejte mezi povolené přeposílatele adresu své hlavní schránky, například `ja@example.cz`. Kterou adresu DuckTracking kontroluje, určuje vnější hlavička doručené zprávy.

| Vnější hlavičky přijatého e-mailu | Adresa, kterou má vlastník povolit |
| --- | --- |
| **Komu** obsahuje adresu připojené IMAP schránky, například při ručním přeposlání na `aviza@example.cz` | Jediná adresa v poli **Od**, v tomto případě `ja@example.cz`. |
| **Komu** stále obsahuje původní adresu, například při automatickém přeposlání s ponechaným příjemcem `ja@example.cz` | Jediná adresa v poli **Komu**, v tomto případě `ja@example.cz`. |

Pokud z hlaviček nelze vybrat jednu adresu, automatický import zprávu odmítne. Prázdný seznam nepovolí žádného přeposílatele. Původní adresu dopravce ověřuje až parser avíza.

### Připojení schránky a první kontrola

1. V **Nastavení → Příjem pošty** zvolte **Přidat schránku IMAP**. U Seznam Email Profi vyplňte celou adresu importní schránky, server `imap.seznam.cz`, heslo pro přístup poštovní aplikace a složku `INBOX`. Aplikace používá TLS na portu 993 a autentizaci IMAP `PLAIN` uvnitř TLS. Nastavení včetně hesla ukládá zašifrovaně.
2. Doručte do schránky zkušební avízo a u zapnuté schránky klikněte na **Zkontrolovat**. Při první kontrole začne aplikace u nejstarších zpráv ve zvolené složce. Jedna dávka zpracuje nejvýše 20 zpráv. Další kontrola naváže tam, kde předchozí skončila. IMAP import zprávy jen čte, příznak přečtení se nemění.
3. Otevřete **Historii příjmu**. Podle schránky uvidíte doručení, čas zpracování, předmět, vnější adresy Od a Komu a výsledek. Pokud se zpráva přiřadila k zásilce, je u ní odkaz na detail. Při hlášce **Přeposílatel není povolen** zkontrolujte hlavičky a seznam povolených adres, pak zkušební zprávu přepošlete znovu. **Zpráva vyžaduje ruční kontrolu** znamená, že import avízo nedokázal jednoznačně zpracovat. Ve schránce vyhledejte původní zprávu a zkuste ji nahrát jako EML nebo zadejte zásilku ručně.
4. Po ověření nastavte [URL cron](#plánování-přes-url-cron). **Vypnout příjem** schránku pozastaví a uchová pozici importu. **Zapnout příjem** ji obnoví. **Smazat** po potvrzení odstraní uložené připojení a pozici. Při změně hesla znovu uložte shodný server, adresu a složku, aby zůstala zachována pozice importu.

Při chybě připojení ověřte, že webové PHP na hostingu dosáhne na IMAP server přes TLS a že schránku lze otevřít se stejnými údaji. Pro Seznam je k dispozici [samostatný test IMAP](tools/imap-test.md).

## Plánování přes URL cron

Do `config-local.neon` nastavte samostatné tokeny `imapCronToken`, `trackingCronToken` a `notificationsCronToken` pro úlohy, které chcete zapnout. Pro každý token spusťte samostatně `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'`. Prázdný token příslušnou URL vypne. S tokeny zacházejte jako s hesly.

Ve webovém plánovači hostingu nastavte pro každou zapnutou úlohu vlastní HTTPS požadavek **GET**.

| Úloha | URL | Interval |
| --- | --- | --- |
| Příjem pošty z povolených IMAP schránek | `https://<vaše-doména>/cron/imap?token=<imapCronToken>` | Například každých 5–15 minut podle možností hostingu |
| Kontrola veřejného sledování PPL, Zásilkovny a Balíkovny | `https://<vaše-doména>/cron/tracking?token=<trackingCronToken>` | Každých 15 minut |
| Odeslání oznámení a opakování dočasných chyb | `https://<vaše-doména>/cron/notifications?token=<notificationsCronToken>` | Každých pět minut nezávisle na IMAP |

Stačí plánovač, který umí zavolat URL. Úspěšný běh vypíše souhrn, HTTP 204 znamená souběžný běh stejné úlohy a HTTP 503 chybu dávky. U IMAPu ověřte výsledek v **Příjmu pošty** a **Historii příjmu**. Webový tracking bere jen zásilky, u kterých je naplánovaná další kontrola. Při chybách opakuje pokus s odstupem. Web dopravce se může změnit, takže avíza a ruční potvrzení zůstávají důležitými zdroji stavu. PPL využívá konfiguraci veřejného widgetu a nevyžaduje vlastní API klíč.

## Oznámení na mobilu a desktopu

1. Proveďte migraci `007_notifications.sql` a nainstalujte závislosti z `composer.lock`. Webové PHP 8.3+ musí mít aktivní cURL, mbstring a OpenSSL s podporou P-256. Pro běžný provoz aplikaci zpřístupněte přes HTTPS.
2. V místním terminálu spusťte z kořene projektu `php -r 'require "vendor/autoload.php"; foreach (Minishlink\WebPush\VAPID::createVapidKeys() as $name => $key) { echo $name, " ", $key, PHP_EOL; }'`. Výstup s privátním klíčem uchovejte v soukromí. Klíče uložte do `webPushVapidPublicKey` a `webPushVapidPrivateKey` v `config-local.neon` mimo veřejný adresář a Git. Pár bezpečně zálohujte. Po jeho výměně může být potřeba obnovit odběry.
3. Nastavte `webPushVapidSubject` na kontaktní adresu ve tvaru `mailto:kontakt@vase-domena.cz` a doplňte vlastní `notificationsCronToken` podle předchozí kapitoly. Nastavte `notificationsEnabled: true` a nezávislý cron po pěti minutách. Před zapnutím v provozu ověřte, že z webového PHP lze navázat odchozí HTTPS spojení s push službami podporovaných prohlížečů.
4. V aplikaci otevřete **Nastavení → Oznámení**, vyberte **Nová zásilka** a/nebo **Zásilka je k vyzvednutí** a povolte oznámení v aktuálním prohlížeči. V témže formuláři zaškrtněte dopravce a obchody, od kterých chcete oznámení přijímat. Výběr platí pro oba typy a celý účet. Tato záložka je dostupná po zapnutí funkce na serveru. Adresu aplikace včetně podadresáře si DuckTracking odvodí při připojení zařízení. Na iPhonu nebo iPadu otevřete aplikaci z ikony přidané přes Safari na plochu. Na Androidu i desktopu stačí povolení v běžné kartě. Povolení zařízení a jeho odpojení se spravují samostatně.

Při lokálním vývoji s `development: true` funguje registrace i přes HTTP na `127.0.0.1`, `localhost` nebo `[::1]`, pokud prohlížeč pro tuto adresu nabízí Web Push. Z jiného zařízení v místní síti otevřete HTTPS adresu s certifikátem, kterému zařízení důvěřuje. Na iPhonu otevřete tuto HTTPS adresu v Safari a přidejte ji na plochu. U vlastní certifikační autority nainstalujte její kořenový certifikát a v iOS mu povolte plnou důvěru. [MDN – zabezpečený kontext](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts) · [Apple – důvěra certifikátu](https://support.apple.com/en-us/102390)

Tlačítko **Poslat zkušební oznámení na všechna zařízení** v nastavení provede okamžitý pokus na připojených zařízeních účtu. Funguje bez ohledu na volby typů a dopravců. Výsledek říká, kolik zpráv přijaly push služby. Zobrazení na zařízení ovlivňuje i systémové povolení oznámení.

Po dokončení importu z IMAP aplikace zkusí oznámení krátce odesílat. Zbytek fronty a oznámení z webového trackingu zpracuje samostatný cron. Při ověřování zkontrolujte souhrn cronu, systémové povolení a na iOS spuštění z plochy. Při hlášení chyby vynechte klíče, adresy odběrů a token cronu. Pro dočasné vypnutí použijte `notificationsEnabled: false`. [Podpora prohlížečů](docs/ios-notifikace.md)

## Diagnostika a vývoj

Chyba 500 ve vývojovém režimu zobrazí detail v Tracy. V produkci se zobrazí obecná chybová stránka a chyba se zapíše do `var/log` nebo do nastaveného `logDir`. Chyby 4xx obsluhuje chybová stránka Nette.

Parser lze vyzkoušet na jedné zprávě bez zápisu zásilky. Výchozí výstup uvádí dopravce, událost a stav. Volba `--details` může zobrazit osobní údaje. U výdejního kódu ukáže pouze to, zda byl načten.

```sh
docker compose exec -T web php bin/inspect-email.php --details < zprava.eml
```

Jednotkové testy vyžadují vývojové závislosti, tedy `composer install` bez `--no-dev`. Integrační a HTTP testy očekávají běžící vývojový Docker s aktuálním databázovým schématem.

```sh
composer test:unit
composer test
```

Soukromé originály avíz patří do lokální složky `email-examples/`, kterou Git ignoruje. Další podrobnosti najdete v [architektuře](docs/architektura.md), [datovém modelu](docs/databaze.md), [stavovém modelu](docs/stavy.md) a [návrhu webového trackingu](docs/web-tracking.md).
