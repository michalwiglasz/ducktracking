# DuckTracking

Soukromá evidence zásilek pro PHP 8.3+ a MariaDB 10.11. Zásilky lze přidat ručně, nahráním EML nebo importem z IMAP. Samostatný cron aktualizuje stav z webů podporovaných dopravců.

## Lokální spuštění

Nainstalujte závislosti příkazem `composer install`. Zkopírujte [config/local.example.neon](config/local.example.neon) do `config/local.neon` a vyplňte sekci `parameters`. Tento soubor používá web i CLI a Git ho ignoruje.

| Nastavení | Lokální Docker | Webhosting |
| --- | --- | --- |
| development | true | false |
| dsn | mysql:host=db;dbname=ducktracking;charset=utf8mb4 | DSN s hostitelem a názvem databáze od hostingu |
| dbUser, dbPassword | duck, local-development | Přihlašovací údaje k MariaDB |
| secretKeyBase64 | Vlastní klíč | Vlastní klíč |

Hodnotu pro `secretKeyBase64` jednorázově vytvořte příkazem `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`. Uložte ji do konfiguračního souboru a ponechte ji stabilní kvůli šifrovaným kódům.

Lokálně spusťte `docker compose up -d --build`. Na hostingu při nové instalaci importujte soubory z [migrations](migrations) ve vzestupném číselném pořadí.

### Vytvoření účtu z terminálu

MariaDB při prvním spuštění prázdného datového svazku načte SQL z adresáře migrations. Následující příkazy zadejte **do svého běžného terminálu (zsh) v kořeni projektu**. Příkaz `docker compose exec -T web` spustí PHP uvnitř již běžící služby `web`, kde je dostupný klíč i databáze. Heslo o délce 12 až 72 bajtů se při psaní nezobrazí.

```zsh
read -rs 'duck_password?Heslo nového uživatele: '
printf '%s' "$duck_password" | docker compose exec -T web php bin/create-user.php spravce
unset duck_password
```

Přímé spuštění hostitelským PHP vyžaduje databázi dostupnou z daného terminálu. Název služby db funguje uvnitř sítě Compose.

Na počítači otevřete [lokální přehled](http://127.0.0.1:8083/). Z mobilu na stejné Wi-Fi otevřete `http://<IPv4 adresa počítače>:8083/`. Docker publikuje web na všech IPv4 rozhraních počítače, proto toto vývojové nastavení používejte v důvěryhodné síti.

Na hostingu nastavte document root na www, HTTPS a podporu mod_rewrite pro www/.htaccess.

## Testy

Nette Tester se nainstaluje přes `composer install` s vývojovými závislostmi.
Testy v `tests/Unit` lze spustit přímo na PHP 8.3+ bez databáze a bez lokální konfigurace.

```sh
composer test:unit
vendor/bin/tester -C tests/Unit/IkeaEmailParser.phpt
```

Celou sadu spusťte po inicializaci vývojové databáze v běžícím Dockeru.

```sh
composer test
```

`tests/Integration` ověřují služby nad MariaDB, `tests/Http` volají aplikaci přes HTTP uvnitř kontejneru. Testy vyžadují vývojový režim. Používají dočasné tabulky nebo vlastní účty, které po skončení odstraní. Pomocné funkce a testovací data jsou v `tests/Support`. Skutečné e-maily patří do lokální ignorované složky `email-examples`.

## Diagnostika

Při `development: true` zobrazí Tracy u chyby 500 detail výjimky. V produkci uživatel uvidí obecnou chybovou stránku a aplikace zapíše chybu do `var/log` mimo `www`. Cestu lze změnit položkou `logDir` v `config/local.neon`. Adresář musí být zapisovatelný pro webové PHP. Chyby 4xx v obou režimech zobrazuje error presenter Nette.

## Ruční import avíza

Vedle tlačítka **Přidat zásilku** otevřete **Importovat email** a vyberte soubor `.eml` exportovaný z poštovního klienta. Přetažením jednoho souboru na přehled nebo stránku importu spustíte import ihned. Podporována jsou avíza PPL, DPD, GLS, Balíkovny, Zásilkovny, vlastní dopravy Alzy a osobního odběru IKEA, Martinusu a Vaše-krmivo.cz do 2 MB. Přeposlaná zpráva může obsahovat originál jako přílohu nebo v těle s oddělovačem, původním odesílatelem, datem a předmětem. U českého data bez časového pásma se používá čas v Praze. Import přiřadí zásilku podle čísla a dopravce k přihlášenému účtu a doplní její historii. Opakované nahrání stejného avíza nevytvoří další událost.

## Vyzkoušení e-mailového parseru

Obsah jedné .eml zprávy předejte příkazu na standardním vstupu. Výchozí výstup uvádí dopravce, druh události a stav. Pro lokální kontrolu dalších polí lze přidat `--details`. Podrobný výstup může obsahovat osobní údaje, u výdejního kódu uvádí pouze to, zda jej parser načetl.

```sh
docker compose exec -T web php bin/inspect-email.php < zprava.eml
```

## Automatické kontroly dopravců

Na hostingu zapněte PHP cURL a v neveřejném `config/local.neon` nastavte samostatné náhodné hodnoty `imapCronToken` a `trackingCronToken`. V plánovači jsou dva nezávislé HTTPS požadavky. Pro IMAP použijte `/cron/imap?token=…`. Pro PPL, Zásilkovnu a Balíkovnu volejte `/cron/tracking?token=…` každých 15 minut. Prázdný token příslušný vstup vypne. Úspěšný běh vrátí souhrn, souběžné volání stejného cronu HTTP 204.

Při aktualizaci z v1.0.0 aplikujte před výměnou kódu migrace 002 až 005. Migrace 002 rozloží kontroly již evidovaných otevřených zásilek s číslem do prvních čtyř hodin. Na instalaci s migracemi 001 až 004 stačí pro Vaše-krmivo.cz aplikovat `005_vase_krmivo.sql`. Na instalaci s již aplikovanými migracemi je znovu nespouštějte.
