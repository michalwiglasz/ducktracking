# Oznámení DuckTrackingu přes Web Push

Oznámení se zapínají v **Nastavení → Oznámení**. Záložka se zobrazí po zapnutí funkce na serveru. Účet má dvě volby, obě výchozím stavem vypnuté. Systémové povolení se uděluje zvlášť v každém prohlížeči nebo instalaci. Uživatel může aktuální zařízení také odpojit.

- **Nová zásilka** vzniká při automatickém založení zásilky z IMAP. Ruční evidence a nahrání EML zobrazují výsledek přímo v aplikaci.
- **Zásilka je k vyzvednutí** vzniká při přijetí změny aktuálního stavu do `ready_for_pickup` z IMAP nebo webového trackingu a při automatickém založení rovnou v tomto stavu. Pokud platí oba typy a uživatel je má zapnuté, přijde jen výzva k vyzvednutí. Při zapnutém jediném typu přijde ten, pokud je stále relevantní.
- Opakované avízo, stejný stav, prodloužení lhůty, změna zapsaná pouze do historie ani zrušení ručního potvrzení převzetí push nevyvolá. Zapnutí oznámení nemá zpětný účinek. Oznámení uvádí událost a popisek zásilky v titulku, dopravce a známou výdejní adresu v textu.
- Kliknutí otevře detail zásilky. Po vypršení relace přihlášení vrátí uživatele na tento detail, pokud k němu má přístup.

## Podpora prohlížečů

| Kde | Jak oznámení zapnout a kdy chodí |
| --- | --- |
| iPhone a iPad | Přidat DuckTracking ze Safari na plochu, otevřít ho z ikony a povolit oznámení tlačítkem v nastavení. Na podporovaném moderním iOS a iPadOS použít deklarativní Web Push. V běžné kartě iOS je dostupná aplikace a návod k instalaci. |
| Chrome na Androidu | Povolit oznámení v běžné kartě. Standardní Web Push funguje i po zavření karty a na pozadí. Po vynuceném zastavení prohlížeče v systému je potřeba jej znovu otevřít. |
| Safari na macOS | Povolit oznámení v běžné kartě. Safari doručuje i po ukončení. Deklarativní variantu podporuje od Safari 18.5 na macOS. |
| Chrome, Edge a Firefox na desktopu | Povolit oznámení v běžné kartě. Standardní Web Push používá service worker. Se zavřenou kartou funguje i na pozadí. Po úplném ukončení prohlížeče se chování liší podle prohlížeče a systému. |

[WebKit – iOS a iPadOS](https://webkit.org/blog/16535/) · [WebKit – Safari 18.5 na macOS](https://webkit.org/blog/16923/webkit-features-in-safari-18-5/) · [Apple – oznámení Safari na Macu](https://support.apple.com/guide/safari/sfri40734/mac) · [Web Push FAQ](https://web.dev/articles/push-notifications-faq) · [Mozilla – oznámení při ukončeném Firefoxu](https://support.mozilla.org/en-US/kb/push-notifications-firefox)

## Odesílání a návaznosti

Záznam ve frontě vzniká ve stejné databázové transakci jako přijatá změna zásilky. Po dokončení dávky IMAP a uvolnění jejího zámku proběhne první krátký pokus o odeslání. Platí pro `/cron/imap` i tlačítko **Zkontrolovat**. Samostatný `/cron/notifications` na VEDOS CRON+ každých pět minut odesílá zbývající položky, naplánované opakované pokusy a oznámení z trackingu. Oba běhy používají společné doručování a časově omezenou rezervaci položek. [VEDOS – CRON+](https://vedos.cz/webhosting/cron/)

Pozdější sdílení využije stejnou infrastrukturu Web Push. Vlastní události sdílení, příjemce a jejich oprávnění řeší plán na větvi `codex/shipment-sharing`. Návaznost na aktuální kód a povinné ověření jsou v [implementačním plánu](implementace-notifikaci.md).
