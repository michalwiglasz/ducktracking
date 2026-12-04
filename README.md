# DuckTracking

Soukromá evidence zásilek pro PHP 8.3+ a MariaDB 10.11. První milník zahrnuje přihlášení, ruční založení a úpravu zásilek, sledovací odkaz, šifrovaný výdejní kód a potvrzení převzetí. [Plán implementace](docs/implementace.md) popisuje také připravovaný import pošty.

## Lokální spuštění

Vyžaduje Docker Compose a Composer. Z kořene projektu nainstalujte knihovny a vytvořte lokální šifrovací klíč. Jednou použitý klíč uschovejte pro další spuštění.

```sh
composer install
php -r 'if (!file_exists(".env")) { umask(0077); file_put_contents(".env", "DUCK_KEY=".base64_encode(random_bytes(32)).PHP_EOL); }'
docker compose up -d --build
```

### Vytvoření účtu z terminálu

MariaDB při prvním spuštění prázdného datového svazku načte SQL z adresáře migrations. Následující příkazy zadejte **do svého běžného terminálu (zsh) v kořeni projektu**. Příkaz `docker compose exec -T web` spustí PHP uvnitř již běžící služby `web`, kde je dostupný klíč i databáze. Heslo o délce 12 až 72 bajtů se při psaní nezobrazí.

```zsh
read -rs 'duck_password?Heslo nového uživatele: '
printf '%s' "$duck_password" | docker compose exec -T web php bin/create-user.php spravce
unset duck_password
```

**Pokud jste spustili přímo `php bin/create-user.php` a vidíte „Nastavte 32bajtový klíč aplikace“,** běží skript v hostitelském PHP. Soubor `.env` zde načítá Docker Compose. Samotné PHP jej automaticky nenačte a databázové jméno `db` je dostupné uvnitř sítě Compose. Pro lokální instalaci použijte příkaz výše se stávajícím klíčem. Jeho výměna by znemožnila čtení dříve uložených výdejních kódů.

Pro samostatnou instalaci s přímým spuštěním PHP nastavte v `config.local.php` v kořeni projektu hodnoty `dsn`, `db_user` a `db_password` pro databázi dosažitelnou z daného terminálu a `key` se stejným klíčem jako ve webové aplikaci (32 bajtů zakódovaných v base64). Heslo uživatele předejte stejným postupem, pouze v příkazu s `printf` použijte za rourou `php bin/create-user.php spravce`.

Otevřete [lokální přehled](http://127.0.0.1:8083/). Produkční document root je adresář www. Pro čitelné adresy (například /zasilky/nova) na Apache povolte mod_rewrite a pravidla z www/.htaccess. Konfigurace config.local.php mimo něj může vrátit asociativní pole s klíči dsn, db_user, db_password a key (base64). Produkce používá HTTPS. Přepínač DUCK_LOCAL patří pouze do lokálního prostředí.

## Testy

```sh
docker compose exec -T web php tests/manual.php
docker compose exec -T web php tests/tracking-migration.php
```

Integrační test vytvoří vlastní dočasné účty, používá skutečnou MariaDB a přihlašuje se přes HTTP. Na konci odstraní vytvořené účty a jejich zásilky. Skutečné e-maily patří do lokální ignorované složky email-examples.

## Diagnostika a aktualizace databáze

Lokální Compose zapíná vývojový režim Tracy přes DUCK_LOCAL=1. Na hostingu tento přepínač vynechte. Produkční režim zapisuje do var/log mimo www. Adresář musí být zapisovatelný pro webové PHP. V config.local.php lze zadat vlastní absolutní cestu log_dir. Produkční výjimky zaznamenávají typ, soubor a řádek. SQL panel je vypnutý kvůli údajům zásilek.

Při aktualizaci existující databáze spusťte před obnovením zápisů [migraci 002](migrations/002_normalize_tracking.sql). Odstraní mezery i další bílé znaky z čísla a párovacího klíče všech dopravců. Při kolizi unikátního klíče MariaDB vrátí celý příkaz zpět. Dotčené zásilky zkontrolujte podle vlastníka, dopravce a čísla a poté migraci zopakujte.

Pro vratné ruční potvrzení doručení aplikujte také [migraci 003](migrations/003_delivery_undo.sql).
