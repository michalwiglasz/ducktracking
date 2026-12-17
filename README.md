# DuckTracking

Soukromý přehled příchozích zásilek pro PHP 8.3+ a MariaDB 10.11. Zásilky lze zadávat ručně, importovat ze souboru EML nebo automaticky načítat z pošty přes IMAP. Volitelná kontrola webů dopravců doplňuje stav i bez dalšího e-mailu. Verze `v1.4.0` přidává Web Push oznámení o nových zásilkách a zásilkách k vyzvednutí.

## Zprovoznění

Potřebujete PHP s rozšířeními Calendar, cURL, DOM, mbstring, OpenSSL, PDO MySQL, Sodium a XMLWriter, databázi MariaDB a závislosti z Composeru. Pro příjem pošty musí webové PHP dosáhnout na IMAP server přes TLS na portu 993. Pro Web Push potřebuje OpenSSL s podporou P-256 a odchozí HTTPS. GMP nebo BCMath zrychlují výpočty Web Push. Docker má BCMath zapnutý.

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

Web i CLI čtou konfiguraci z `config-local.neon`. Pokud soubor chybí, hledají `config/local.neon`. Git oba soubory ignoruje. Zálohujte databázi a původní `secretKeyBase64`. Tímto klíčem aplikace chrání výdejní kódy, přihlašovací údaje ke schránkám IMAP i odběry Web Push.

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

| Stav databáze | Migrace na aktuální verzi |
| --- | --- |
| Prázdná databáze | 001–008 |
| Instalace podle tagu v1.0.0 | 002–008 |
| Instalace podle tagu v1.1.0 | 004–008 |
| Instalace podle tagu v1.2.0 | 006–008 |
| Instalace podle tagu v1.3.0 | 007–008 |
| Instalace podle tagů v1.4.0 až v1.5.2 | 008 |

Migrace `002_carrier_tracking.sql` zařadí i stávající otevřené zásilky PPL, Zásilkovny a Balíkovny s číslem a rozloží jejich první kontroly do čtyř hodin. Pokud v plánovači ještě používáte původní cestu `/cron/import`, nahraďte ji cestou `/cron/imap`.

Migrace `007_notifications.sql` přidává nastavení a frontu oznámení. Stávající zásilky a účty zachovává. Oznámení začnou vznikat pro nové události až po zapnutí na serveru a v nastavení uživatele.

Migrace `008_ignored_import_messages.sql` přidává výsledek **Nerelevantní zpráva**. Použije se pro potvrzené storno Alzy bez odpovídající objednávky v evidenci, a to i při opakovaném zpracování z ruční kontroly.

## Používání

1. V menu zvolte **Přidat zásilku** a vyberte dopravce, obchod nebo **Osobní odběr**. U dopravce zadejte číslo zásilky, u obchodu nebo osobního odběru číslo objednávky. Podle potřeby doplňte odesílatele, vlastní popisek, výdejní kód a odkaz na sledování. Kde to dopravce umožňuje, aplikace odkaz sestaví z reference. U vlastního odkazu použijte HTTPS a podporovanou doménu dopravce. **Osobní odběr** umožňuje vložit veřejný HTTPS odkaz libovolného obchodu. Nový ručně přidaný osobní odběr se hned zobrazí mezi zásilkami k vyzvednutí a při prázdném odesílateli použije hostitele z odkazu.
2. Přehled odděluje zásilky k vyzvednutí, ve zpracování, zmeškané, nedávno doručené a nedávno stornované. Doručené, stornované a zmeškané zásilky zůstávají v přehledu tři dny od doručení, storna nebo konce lhůty k vyzvednutí. Starší najdete v **Archivu zásilek**. Na mobilu se detail otevře klepnutím na kartu a přehled lze obnovit tahem dolů.
3. Detail ukazuje historii a podle dostupných údajů také místo výdeje, odhad doručení, časové okno nebo konec úložní doby. Z nabídky na kartě můžete zásilku upravit, otevřít sledování v nové kartě nebo potvrdit doručení. Potvrzení lze zrušit.
4. Výdejní kódy jsou ve výchozím stavu skryté. V přehledu je lze odkrýt hromadně nebo u jednotlivé zásilky. Kód aplikace načte po vyžádání. QR kód Zásilkovny obsahuje výdejní kód. U připravené objednávky Luxoru obsahuje číslo objednávky.

V **Nastavení → Sledování** najdete poslední pokus, příští plánovanou kontrolu a výsledek webového sledování. V nabídce **Akce** můžete u otevřené zásilky spustit kontrolu ihned nebo přejít na její detail či web dopravce.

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

Aktuální seznam původních adres dopravců a obchodů najdete v **Nastavení → Příjem pošty**, v části **Podporovaní odesílatelé avíz**. Pro vytvoření poštovního pravidla použijte **Kopírovat adresy**, které připraví jednu adresu na řádek, nebo **Stáhnout vizitku**, která uloží jeden kontakt se všemi adresami do souboru VCF.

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
2. Doručte do schránky zkušební avízo a u zapnuté schránky klikněte na **Zkontrolovat**. Při první kontrole začne aplikace u nejstarších zpráv ve zvolené složce. Jedna dávka zpracuje nejvýše 20 zpráv a řídí se aktuálním limitem PHP `max_execution_time`. Při hodnotě `0` má import vlastní strop 18 sekund. Další kontrola naváže tam, kde předchozí skončila. IMAP import zprávy jen čte, příznak přečtení se nemění.
3. Otevřete **Historii příjmu**. Podle schránky uvidíte doručení, čas zpracování, předmět, vnější adresy Od a Komu a výsledek. Pokud se zpráva přiřadila k zásilce, je u ní odkaz na detail. Při hlášce **Přeposílatel není povolen** zkontrolujte hlavičky a seznam povolených adres, pak zkušební zprávu přepošlete znovu. **Zpráva vyžaduje ruční kontrolu** znamená, že import avízo nedokázal jednoznačně zpracovat. Ve schránce vyhledejte původní zprávu a zkuste ji nahrát jako EML nebo zadejte zásilku ručně.
4. Po ověření nastavte [URL cron](#plánování-přes-url-cron). V nabídce **Akce** u schránky najdete kontrolu, úpravu, vypnutí nebo zapnutí příjmu a smazání. Při změně hesla zvolte **Upravit** a zadejte nové heslo. Samotná změna hesla i vypnutí příjmu zachovají pozici importu. Změna serveru, e-mailové adresy nebo složky zahájí import nového připojení od začátku. **Smazat** po potvrzení odstraní uložené připojení a pozici.

Tlačítko **Zkontrolovat** zkusí zpracovat i dřívější zprávy s výsledkem **Zpráva vyžaduje ruční kontrolu**, pokud jsou stále ve stejné připojené složce. Pokusy o opakování se počítají do limitu dávky a výsledek se přepíše v původním řádku historie. Pravidelný cron pokračuje od uložené pozice.

Při chybě připojení ověřte, že webové PHP na hostingu dosáhne na IMAP server přes TLS a že schránku lze otevřít se stejnými údaji. Pro Seznam je k dispozici [samostatný test IMAP](tools/imap-test.md).

## Plánování přes URL cron

Z kořene projektu spusťte generátor tokenů.

```sh
php bin/generate-cron-tokens.php
```

Hodnoty pro používané úlohy vložte do `parameters` v `config-local.neon`. Prázdný `imapCronToken` nebo `trackingCronToken` příslušnou URL vypne. Pokud zapnete Web Push, `notificationsCronToken` je povinný a musí se od obou ostatních tokenů lišit. S tokeny zacházejte jako s hesly.

Ve webovém plánovači hostingu nastavte pro každou zapnutou úlohu vlastní HTTPS požadavek **GET**.

| Úloha | URL | Interval |
| --- | --- | --- |
| Příjem pošty z povolených IMAP schránek | `https://<vaše-doména>/cron/imap?token=<imapCronToken>` | Například každých 5–15 minut podle možností hostingu |
| Kontrola veřejného sledování PPL, Zásilkovny a Balíkovny | `https://<vaše-doména>/cron/tracking?token=<trackingCronToken>` | Každých 15 minut |
| Odeslání oznámení a opakování dočasných chyb | `https://<vaše-doména>/cron/notifications?token=<notificationsCronToken>` | Každých pět minut nezávisle na IMAP |

Úspěšný běh vypíše souhrn. U IMAPu a trackingu znamená HTTP 204 souběžný běh stejné úlohy. HTTP 503 znamená chybu dávky a HTTP 403 nesprávný nebo vypnutý token. U IMAPu ověřte výsledek v **Příjmu pošty** a **Historii příjmu**. Webový tracking bere zásilky s naplánovanou kontrolou a při chybách pokus opakuje s odstupem. PPL využívá konfiguraci veřejného widgetu a nevyžaduje vlastní API klíč.

## Oznámení na mobilu a desktopu

### Zapnutí na serveru

1. Připravte databázi podle postupu pro [aktualizaci](#aktualizace), nainstalujte závislosti z `composer.lock` a zpřístupněte aplikaci přes HTTPS. Webové PHP musí mít povolené odchozí HTTPS k push službám.
2. Spusťte `php bin/generate-vapid-key.php` a obě vypsané hodnoty vložte do `parameters` v `config-local.neon`. Klíče `webPushVapidPublicKey` a `webPushVapidPrivateKey` zálohujte společně. Po výměně páru může být potřeba znovu připojit zařízení.
3. Nastavte `webPushVapidSubject` na kontaktní adresu, například `mailto:kontakt@example.cz`, a vyplňte samostatný `notificationsCronToken`. Zapněte `notificationsEnabled: true` a přidejte `/cron/notifications` do plánovače. Doporučený interval je pět minut. Pro dočasné vypnutí použijte `notificationsEnabled: false`.

### Nastavení účtu a zařízení

1. V **Nastavení → Oznámení** vyberte **Nová zásilka**, **Zásilka je k vyzvednutí** nebo obě možnosti. Ve výchozím stavu jsou oba typy vypnuté. V seznamu **Přijímat oznámení od** zaškrtněte dopravce a obchody, od kterých chcete dostávat oznámení, a uložte nastavení. Na začátku jsou zaškrtnuté všechny položky. Tyto volby platí pro celý účet.
2. Na iPhonu nebo iPadu přidejte aplikaci ze Safari na plochu a otevřete ji z ikony. Na Androidu a desktopu můžete v podporovaném prohlížeči použít běžnou kartu. [Podpora prohlížečů](docs/ios-notifikace.md)
3. V každém prohlížeči nebo instalaci klikněte na **Povolit oznámení na tomto zařízení** a potvrďte systémovou výzvu. DuckTracking použije adresu, ze které zařízení připojujete, i v odkazech z oznámení. Zařízení lze odpojit v nastavení. Výslovné odhlášení odpojí odběr aktuálního prohlížeče.

Při lokálním vývoji s `development: true` můžete použít HTTP na `127.0.0.1`, `localhost` nebo `[::1]`, pokud tam prohlížeč podporuje Web Push. Z jiného zařízení v místní síti použijte HTTPS s důvěryhodným certifikátem. Pokud používáte vlastní certifikační autoritu, nainstalujte její kořenový certifikát na telefon a v iOS mu povolte plnou důvěru. [MDN – zabezpečený kontext](https://developer.mozilla.org/en-US/docs/Web/Security/Defenses/Secure_Contexts) · [Apple – důvěra certifikátu](https://support.apple.com/en-us/102390)

### Kdy aplikace posílá oznámení

- **Nová zásilka** vzniká při automatickém založení z avíza přes IMAP. Ručně přidané zásilky a ručně nahrané EML zobrazí výsledek přímo v aplikaci.
- **Zásilka je k vyzvednutí** vzniká při přechodu do tohoto stavu z IMAP nebo webového trackingu. Když první avízo založí zásilku rovnou připravenou k vyzvednutí a máte zapnuté oba typy, výzva k vyzvednutí má přednost. Zapnutí oznámení platí pro nové události.

Titulek obsahuje událost a popisek zásilky, například **K vyzvednutí: Ukázkový obchod · Kniha**. Text může být **PPL · Hlavní 1**, pokud má aplikace k dispozici výdejní místo. Klepnutím na oznámení otevřete detail zásilky. Po vypršení relace se na něj můžete vrátit po přihlášení.

Po dokončení importu z IMAP, i po ručním stisku **Zkontrolovat**, aplikace provede krátký pokus o odeslání. Zbytek fronty, opakované pokusy a oznámení z webového trackingu zpracuje `/cron/notifications`.

### Zkušební oznámení a diagnostika

- Tlačítko **Poslat zkušební oznámení na všechna zařízení** se pokusí odeslat zkušební oznámení na připojená zařízení účtu bez ohledu na výběr typů a dopravců. Klepnutí na zkušební oznámení otevře nastavení oznámení.
- Ve vývojovém režimu jsou v menu zásilky zkušební volby pro oba typy událostí. Používají stejný formát, frontu a odkaz na detail jako skutečná oznámení. Test lze zopakovat bez změny stavu či historie zásilky.

Výsledek zkoušky a souhrn cronu uvádějí počet zpráv přijatých push službou. Zobrazení závisí také na systémovém povolení a na iOS na spuštění z ikony na ploše. Odmítnuté požadavky najdete v logu Tracy podle HTTP stavu.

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
