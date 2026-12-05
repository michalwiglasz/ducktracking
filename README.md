# DuckTracking

Soukromá evidence zásilek pro PHP 8.3+ a MariaDB 10.11. První milník zahrnuje přihlášení, ruční založení a úpravu zásilek, sledovací odkaz, šifrovaný výdejní kód a potvrzení převzetí. [Plán implementace](docs/implementace.md) popisuje také připravovaný import pošty.

## Lokální spuštění

Nainstalujte závislosti příkazem `composer install`. Zkopírujte [config/local.example.neon](config/local.example.neon) do `config/local.neon` a vyplňte sekci `parameters`. Tento soubor používá web i CLI a Git ho ignoruje.

| Nastavení | Lokální Docker | Webhosting |
| --- | --- | --- |
| development | true | false |
| dsn | mysql:host=db;dbname=ducktracking;charset=utf8mb4 | DSN s hostitelem a názvem databáze od hostingu |
| db_user, db_password | duck, local-development | Přihlašovací údaje k MariaDB |
| key | Vlastní klíč | Vlastní klíč |

Hodnotu pro `key` jednorázově vytvořte příkazem `php -r 'echo base64_encode(random_bytes(32)), PHP_EOL;'`. Uložte ji do konfiguračního souboru a ponechte ji stabilní kvůli šifrovaným kódům.

Lokálně spusťte `docker compose up -d --build`. Na hostingu při nové instalaci importujte [počáteční schéma](migrations/001_initial.sql).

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

```sh
docker compose exec -T web php tests/manual.php
```

Integrační test vytvoří vlastní dočasné účty, používá skutečnou MariaDB a přihlašuje se přes HTTP. Na konci odstraní vytvořené účty a jejich zásilky. Skutečné e-maily patří do lokální ignorované složky email-examples.

## Diagnostika

Volba development zapíná lokální Tracy lištu. Produkční režim zapisuje do var/log mimo www. Cestu lze změnit položkou log_dir v config/local.neon. Adresář musí být zapisovatelný pro webové PHP.

## Ruční import avíza

Vedle tlačítka **Přidat zásilku** otevřete **Importovat email** a vyberte soubor `.eml` exportovaný z poštovního klienta. Přetažením jednoho souboru na přehled nebo stránku importu spustíte import ihned. Podporována jsou avíza PPL, DPD, GLS, Balíkovny, Zásilkovny a vlastní dopravy Alzy do 2 MB. Přeposlaná zpráva může obsahovat originál jako přílohu nebo v těle s oddělovačem, původním odesílatelem, datem a předmětem. U českého data bez časového pásma se používá čas v Praze. Import přiřadí zásilku podle čísla a dopravce k přihlášenému účtu a doplní její historii. Opakované nahrání stejného avíza nevytvoří další událost.

## Vyzkoušení e-mailového parseru

Obsah jedné .eml zprávy předejte příkazu na standardním vstupu. Výstup uvádí dopravce, druh události a stav. Osobní údaje ani výdejní kód se nevypisují.

```sh
docker compose exec -T web php bin/inspect-email.php < zprava.eml
docker compose exec -T web php tests/ppl-email.php
docker compose exec -T web php tests/carrier-email.php
```
