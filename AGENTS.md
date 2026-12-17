# DuckTracking

Soukromý český přehled příchozích zásilek. První produkční nasazení odpovídá tagu `v1.0.0`. Před změnou integrací projdi [přehled vzorových avíz](docs/tracking.md), před změnou úložiště [datový model](docs/databaze.md). [Architektura](docs/architektura.md) popisuje přihlášení, stavový model, a URL cron. Při implementaci postupuj podle [plánu fází a jejich návazností](docs/implementace.md).

- Cílit na PHP 8.3+, Nette a MariaDB na sdíleném hostingu. Použít stávající Git repozitář a remote. Změny schématu verzovat společně s kódem.
- Dokončené a ověřené změny průběžně commitovat, pokud vlastník neurčí jinak.
- Každou databázovou entitu reprezentovat vlastní typovanou třídou. Řádky Nette Database mapovat při načtení. Službám, presenterům a šablonám předávat entity nebo typované projekce.
- Pravidla šablon patří do parserů. Všechny změny fáze vyhodnocuje společný [číselník a pravidla přechodů](docs/stavy.md). Presenter čte uložený stav.
- Všechny uživatelské dotazy omezit vlastníkem. Přístupové klíče, hesla, skutečná čísla zásilek, PSČ příjemců a kopie e-mailů držet mimo Git a logy.
- Testy psát v Nette Testeru. Každé chování ověřit samostatným scénářem. Pro varianty vstupů používat `@dataProvider`, pro společnou přípravu `Tester\TestCase::setUp()`. Volit nejpřesnější dostupnou aserci. `Assert::true()` a `Assert::false()` ponechat pouze pro booleovské výsledky bez specifičtější aserce.
- Při změně parseru ověřit anonymizovaný vzorek úspěchu, výpadek a opakovanou událost. Při změně formuláře ověřit cizí účet a duplicitu. U výsledku uvést, co prošlo lokálně a co bylo vyzkoušeno živě.
- Podporovat PPL, Zásilkovnu, Balíkovnu, DPD, GLS a vlastní dopravu Alzy. Rozlišovat vlastní dopravu Alzy a zásilky ostatních dopravců uložené v AlzaBoxu. Ověřit rozdělenou objednávku, duplicitní avízo a ruční doplnění PINu s úvodní nulou.
- Výdejní heslo zpřístupnit jen vlastníkovi, ukládat šifrovaně a vyloučit z logů, historie a skutečných testovacích vzorků.
- Tato verze používá ruční evidenci a e-mailový import. Jediný plánovač hostingu zavolá HTTPS URL. Celá dávka včetně údržby musí doběhnout uvnitř časového limitu požadavku.
- Soukromé originály v email-examples/ používat pouze lokálně. Do repozitáře patří syntetické ukázky se smyšlenými identifikátory a kódy. Pokrytí konkrétních šablon evidovat v průzkumu trackingu.

Každá databázová entita má vlastní třídu, repository pro SQL a službu pro aplikační pravidla. Používat jednotné názvy Entity, EntityRepository a EntityService. Orchestrace importu a presentery volají model. Transakce musí zahrnout celou logickou operaci včetně kurzoru IMAP.

Produkční nasazení označuje vlastník Git tagem při kopírování aplikace na produkci. Migrace obsažené v produkčních tazích jsou neměnné. Po posledním tagu používat pro všechny změny schématu jeden nový číslovaný SQL soubor. Do vytvoření dalšího produkčního tagu lze tento soubor průběžně upravovat. U každé změny ovlivňující existující data se zeptat vlastníka, zda vyžaduje zpětnou kompatibilitu, cílenou opravu nebo nový import. Konfiguraci aplikace pro web i CLI číst ze souborů.
