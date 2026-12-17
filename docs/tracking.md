# Tracking pro příjemce zásilek

Stav průzkumu k 4. 12. 2026. Aplikace sleduje nákupy u různých obchodů. Přístup do zákaznického účtu jednoho odesílatele proto sám o sobě nestačí.

## Podklady pro e-mailový import

V lokální sadě je 28 zpráv od pěti dopravců a Alzy. U všech šesti služeb je doložena výzva k vyzvednutí s kódem. Tato verze získává automatické aktualizace výhradně z avíz. Sada obsahuje různé zásilky a šablony. Počty vyjadřují zprávy, nikoli kompletní přepravy.

| Dopravce | Zprávy | Co dokládají vzorky a jak je zpracovat |
| --- | ---: | --- |
| Balíkovna | 4 | Převzetí dopravcem, rozvoz, uložení s kódem i převzetí příjemcem. Číslo balíku v předmětu lze porovnat s tělem. Rozhoduje, kdo balík převzal. |
| DPD | 4 | Na cestě, rozvoz na adresu, cesta do boxu a připravenost v boxu. Poslední šablona označuje údaj „Kód pro otevření schránky“. Cílem může být AlzaBox, dopravcem zůstává DPD. |
| GLS | 3 | Převzetí dopravcem, připravenost s PINem a potvrzení převzetí příjemcem. První zpráva budoucí zaslání PINu pouze slibuje. |
| PPL | 7 | Převzetí včetně přeposlané kopie, dnešní rozvoz, neúspěšný pokus, připravenost a dvě připomínky. Výdejní PIN může přijít už při převzetí dopravcem. Šablona může zároveň uvádět zvláštní PIN pro změnu dispozic. Uložit jen hodnotu výslovně označenou pro převzetí zásilky. |
| Zásilkovna | 7 | Starší i novější podoba avíz, připravenost a připomínky. „Zásilka byla převzata“ a „Vaše zásilka byla přijata k přepravě“ znamenají převzetí od odesílatele. Avízo o přijetí k přepravě může obsahovat i doručovací adresu. Výdejní údaj může být označen jako heslo nebo zobrazen po jednotlivých číslicích. Novější výzva obsahuje i termín vyzvednutí. |
| Alza | 3 | Jedna objednávka, tři HTML avíza se stejnou referencí v předmětu. Příprava uvádí odhad doručení, zpoždění jej mění a výzva k vyzvednutí obsahuje konkrétní box, adresu, šestimístný kód zapsaný ve dvou skupinách a konec uložení. |

U Alzy je v místním HTML vzorku PIN pod společným záhlavím tabulky. Syntetické testy navíc pokrývají PIN přímo za popiskem „Kód pro vyzvednutí“, pevnou mezeru mezi trojicemi číslic a odmítnutí rozporných kódů. Po uplynutí lhůty se importovaný PIN přestane zobrazovat.

Avízo PPL „Zásilku se nepodařilo doručit na výdejní místo“ dokládá neúspěšný pokus o doručení. Zásilka je na cestě. HTML avízo ověřené přes IMAP obsahuje také název a adresu plánovaného náhradního výdejního místa a PIN pro převzetí.

Potvrzení Zásilkovny „Zásilku jste si úspěšně přesměrovali“ ověřené přes IMAP uvádí číslo bez předpony `Z` a odděluje původní místo od nového. Import doplní předponu pro párování, aktualizuje cíl a zapíše přesměrování.

Samostatné parsery pokrývají všech 28 vzorků. U Alzy, IKEA, Luxoru, Martinusu, Penerini a Vaše-krmivo.cz tvoří výchozí popisek název nejdražšího výrobku podle ceny za kus. Pokud ceny nelze porovnat nebo se o nejvyšší cenu dělí více výrobků, rozhoduje pořadí v avízu. Počet dalších položek počítá řádky výrobků, bez dopravy a slev (např. „Police (+ 2 další)“ nebo „Kniha (+ 5 dalších)“). Název lze ručně upravit. Termíny uvedené jen datem platí do konce místního dne.

Pro Alzu, PPL, DPD a Zásilkovnu zde chybí doložené finální avízo o převzetí příjemcem. Přehled proto potřebuje ruční uzavření zásilky. Dostupnost údajů se může mezi šablonami lišit.

Ve vzorcích byly podle textu HTML odkazu rozpoznány kandidátní cíle pro Balíkovnu (www.balikovna.cz), GLS (gls-group.eu), Zásilkovnu (tracking.packeta.com) a detail objednávky Alzy (www.alza.cz). Jde o kontrolu obsahu zpráv bez otevírání soukromých adres. U PPL a DPD zůstává způsob výběru přímé URL k ověření na úrovni konkrétní šablony.

## Archiv původního průzkumu

Následující srovnání zachycuje dříve zvažovaná napojení mimo rozsah této verze.

## Výběr poskytovatele

Zvažovanou možností byl **Ship24 Tracking API and Webhook, tarif Free účtovaný za zásilku**. Zahrnuje 10 kreditů měsíčně, základní automatické aktualizace a čtení výsledků přes API. Opakované čtení existujícího trackeru nespotřebuje další kredit za zásilku. Někteří dopravci spotřebují při založení více kreditů. Free nemá placené překročení limitu ani garantovanou SLA. Samostatný tarif za volání nabízí 100 dotazů měsíčně a hodí se spíše na jednotlivé kontroly. [Ceník a pravidla kvót](https://help.ship24.com/en/article/ship24-pricing-and-plans-explained-425d9d/) · [Dokumentace kvót](https://docs.ship24.com/quotas)

**17TRACK** od 7. ledna 2026 ukončil měsíční příděl 100 čísel. Nový účet získává jednorázově 200 čísel. Hodí se na srovnávací pilot. Dlouhodobý provoz z tohoto kreditu nelze rozpočtovat. [Dokumentace API, Quick Guide](https://api.17track.net/en/doc)

## Přímé napojení a české doručení

| Dopravce | Dostupná cesta | Co ověřit v pilotu |
| --- | --- | --- |
| PPL | PPL vydává klíč k CPL smluvním zákazníkům. Veřejný přístup příjemce přes CPL není doložen. [PPL pro firmy](https://www.ppl.cz/en/business) · [CPL](https://www.ppl.cz/en/for-developers) | Ship24 na tuzemském čísle PPL, včetně doručení do Parcelboxu. |
| Zásilkovna | Packeta dokumentuje klientskou metodu packetTracking a stabilní statusCode. Přístup k zásilkám cizích obchodů z osobního účtu není doložen. [Packeta](https://developers.packeta.com/tracking-your-packet-via-api-now-multi-language/) | Číslo se Z na začátku, doručení na pobočku nebo do Z-BOXu, odlišit cestu na pobočku od možnosti vyzvednutí. |
| Balíkovna | Česká pošta nabízí statusInfo přes nAPI s klíčem z B2B profilu. Balíkovna zveřejňuje integrační podklady. [nAPI](https://www.ceskaposta.cz/documents/d/guest/napi-nejcastejsi_dotazy_a_vyskytujici_se_chyby-pdf-2?download=true) · [Balíkovna](https://www.balikovna.cz/cs/ke-stazeni) | Prověřit kód dopravce v katalogu Ship24 a výsledek proti oficiálnímu sledování konkrétní Balíkovny. Samotná položka Česká pošta nedokládá pokrytí všech produktů. |
| DPD | E-mailová avíza v pilotní sadě pokrývají rozvoz i uložení do boxu. | Ověřit parser pro cestu do boxu a následnou výzvu s kódem. |
| GLS | MyGLS míří na odesílatele. Český tracking příjemce vyžaduje číslo a původní doručovací PSČ, u přímého doručení na výdejnu její PSČ. Ship24 uvádí kód gls-cz. [MyGLS](https://gls-group.com/CZ/cs/odesilatele/klientska-zona/) · [GLS tracking](https://gls-group.com/CZ/cs/sledovani-zasilek/) · [Kód v katalogu Ship24](https://help.ship24.com/en/article/which-couriers-support-proof-of-delivery-pod-co4cxy/) | Umožnit doplnění PSČ. Ověřit, zda Free vrátí stav i místo pro český ParcelShop. |
| Alza – vlastní rozvoz do AlzaBoxu | Pro osobní evidenci využít číslo objednávky a zákaznická avíza. Alza uvádí termín uložení v SMS, e-mailu nebo Moje Alza. [AlzaBox](https://www.alza.cz/alzabox) · [Číslo objednávky](https://m.alza.cz/muj-ucet/objednavky.htm?default=true) | Místo, termín a výdejní kód potvrzuje lokální vzorek. Zbývá ověřit rozdělenou objednávku. Pokud balík veze například GLS do AlzaBoxu, dopravcem zůstává GLS. |

## Vnější hlavičky při přeposílání přes IMAP

Při lokálním ověření 31 zpráv měl každý vzorek jedinou adresu v To a From. U 15 zpráv s přesměrováním zůstal v To původní příjemce a Resent-To obsahovalo hlavní schránku. Jen tři z těchto zpráv obsahovaly i Resent-From. Jeden vzorek prošel dalším přesměrováním a X-Forwarded-To označovalo mezikrok. U dalších 16 zpráv bylo To přímo hlavní schránkou. Pro výběr adresy proto stačí vnější To a podle něj případně From. Samotné To hlavní schránky může označovat také přímé doručení.


## Ruční přeposlání avíz

Dekódování textu používá PHP port [email-forward-parser 1.8.5](https://github.com/crisp-oss/email-forward-parser/tree/v1.8.5) pod licencí MIT. Rozpoznává přeposílací předměty, lokalizované oddělovače, původní hlavičky, citace a adresy. Pro zásilky má přednost předmět z vložených hlaviček. Aplikace postupně rozbalí až osm vnořených textových přeposlání. Testy pokrývají také česká slovní data SEČ/SELČ a samostatná přiložená avíza MIME. Při čtení čtyř povolených zpráv ze schránky byly ověřeny Alza, DPD, Zásilkovna a dvakrát přeposlané PPL. Kontrola povoleného přeposílatele používá původní vnější hlavičky před rozbalením.

## Živá kontrola veřejného HTML 5. 12. 2026

Kontrola zahrnula odkazy 19 místních zásilek, bez přihlášení, bez JavaScriptu a bez volání datových API. Výsledek platí pro první HTML odpověď na těchto odkazech.

| Dopravce | Vzorek | Výsledek |
| --- | ---: | --- |
| Zásilkovna | 4 | Stránka obsahuje aktuální stav v textu a serializovaná data v `script#__NUXT_DATA__`. Po dereferencování indexů do pole odpovídalo `packetStatusId` 2 jedné uložené zásilce a 3 třem doručeným. `storedUntil` obsahovalo kalendářní datum. U uložené zásilky bylo `canProlong` jiné, pozdější datum, u doručených bylo null. |
| Balíkovna | 4 | HTTP 200, atribut `data-package-id` s číslem a `data-localization` se slovníkem textů včetně doručení a vrácení. Stav přiřazený konkrétnímu balíku se z těchto prvků potvrdit nepodařilo. |
| PPL | 3 | HTTP 200, stránka portálu. V první odpovědi chybělo číslo zásilky i ověřitelný stav konkrétního balíku. |
| GLS | 2 | HTTP 200, sledovací formulář. Obě odpovědi měly shodnou délku a chybělo v nich číslo zásilky. U obou zásilek chybělo v místní evidenci PSČ. |
| DPD | 3 | Dvě spojení skončila resetem, třetí odpověď byla přesměrovací HTML stránka s číslem zásilky. Doručení nešlo potvrdit. |
| Alza | 3 | HTTP 403 při anonymním požadavku. Údaje vlastní dopravy z těchto odpovědí získat nešly. |

Pro první implementaci připadá v úvahu Zásilkovna. Ověřit shodu zásilky a aktuálního stavu, datum uložení převést na konec místního dne podle pravidel aplikace. Hodnota `canProlong` sama nedokládá provedené prodloužení. Při neznámé struktuře, stavu nebo nedostupnosti zachovat uložené údaje. Vzorek dokládá dvě konkrétní hodnoty stavu, další vyžadují samostatné ověření.

### Kontrola po spuštění JavaScriptu v prohlížeči

Při druhém měření Chrome anonymně otevřel odkazy z evidence. Umožněné byly požadavky na domény příslušného dopravce. Automatické sledování na hostingu zůstává předmětem návrhu.

- **Balíkovna (4/4):** JavaScript po načtení HTML požádal o `/o/cpb/package/{číslo}`. U všech čtyř zásilek prohlížeč zobrazil odpovídající číslo, stavový nadpis „DORUČENÝ“ a historii. Pro automatické potvrzení lze použít detail konkrétní zásilky. Případná přímá integrace musí ověřit strukturu datové odpovědi a chování při neznámém čísle.
- **PPL (3/3):** Evidované odkazy otevřely obecný portál. Ve vykresleném textu žádné z čísel nebylo a pozorované požadavky načítaly obsah portálu. U jednoho čísla jsme vyzkoušeli i formulář s parametry `form=track-and-trace&shipmentId=…`, se stejným výsledkem. Příčinu se nepodařilo určit.
- **DPD (3/3):** V prohlížeči spojení u všech tří evidovaných odkazů skončilo chybou `ERR_CONNECTION_RESET`. Dostupnost samotných záznamů v myDPD zůstává neověřená.

### Přímý GET z PHP na odkazy PPL a myDPD

Živý test z místního PHP/cURL bez cookies, přihlášení a JavaScriptu. Na produkčním hostingu se tento test neprováděl.

- **PPL:** `GET https://api.dhl.com/ecs/ppl/webapi/TrackAndTrace/{číslo}` vrátil HTTP 404, typ `application/problem+json`, titul `UndefinedResource` a detail `UndefinedResource at API end`. Tvar s koncovou čárkou vrátil totožnou chybu. Odpověď neobsahovala sledovací události. Z ní nelze určit, zda PPL danou zásilku eviduje.
- **DPD:** `GET https://www.dpdgroup.com/cz/mydpd/my-parcels/incoming?parcelNumber={číslo}` vrátil HTTP 403 s hlavičkou `cf-mitigated: challenge` a HTML výzvy Cloudflare. Číslo zásilky bylo i v této odpovědi. Pro vyhodnocení doručení je proto nutný skutečný detail zásilky. Výzva znamená nedostupný zdroj a dosavadní stav má zůstat zachovaný.

### PPL – ověřený POST sledovacího widgetu

Přímý serverový test ze dne 5. 12. 2026 získal pro jednu vlastní zásilku HTTP 200, shodné `shipmentId`, aktuální fázi a sedm událostí. Požadavek běžel bez prohlížeče a cookies. Dřívější 404 se týkala metody GET.

1. Z [konfigurace widgetu PPL](https://www.ppl.cz/shipmenttrackingwidget/configuration.js) přečíst `WIDGET_API_URL` a `APIGEE_WIDGET_KEY` jako data. Při testu byl cílem HTTPS host `api.dhl.com`.
2. Poslat `POST {WIDGET_API_URL}/TrackAndTrace/{číslo}`, tělo `{}`, hlavičku `Content-Type: application/json-patch+json` a hodnotu klíče v hlavičce `dhl-api-key`.
3. Ověřit shodu `shipmentId`. V pozorované historii znamenalo `Delivered.Parcelshop` doručení na výdejní místo. Teprve samostatná pozdější událost `Delivered` potvrdila předání příjemci. Přesná shoda kódu je důležitá. Čas poslední události udává `lastEventDate` s posunem vůči UTC. Vzorek obsahoval také výdejní místo a jeho adresu v `accessPoint`.

Pro navrhovaný URL cron ukládat konfiguraci widgetu do krátkodobé neveřejné cache, dotazovat pouze aktivní zásilky v omezených dávkách a po převzetí přestat. Při HTTP 429 respektovat `Retry-After`, při chybě nebo neznámé události zachovat poslední známý stav. Jeden úspěšný dotaz ověřuje technickou použitelnost. Kvóta, podmínky používání klíče mimo widget a dostupnost z produkčního hostingu zůstávají neověřené.

### Balíkovna – přímá datová odpověď

Přímý GET na `https://www.balikovna.cz/o/cpb/package/{číslo}` ze dne 5. 12. 2026 proběhl z místního prostředí bez JavaScriptu a cookies, s hlavičkami Accept pro JSON a Accept-Language pro češtinu. Kontrola zahrnovala čtyři různá čísla vlastních zásilek a jedno syntetické číslo.

| Vstup | Pozorovaná odpověď | Rozhodnutí pro první verzi |
| --- | --- | --- |
| Čtyři vlastní zásilky | Ve všech případech HTTP 200, `application/json`, odpovídající `packageId`, `somethingWentWrong=false`, `isReturning=false`, `statusMessage="VYZVEDNUTÝ"` a v `packageStates[]` událost s řetězcovým `stateId="91"`. U dvou zásilek za ní následovala ještě událost `BG1`. | Přesná shoda těchto znaků potvrzuje stav `delivered`. Událost hledat v celé historii. Její `date` obsahovalo kalendářní datum, samostatné pole `time` bylo prázdné. Přesná hodina převzetí je neznámá. |
| Číslo mimo evidenci | Také HTTP 200, JSON, shodné `packageId`, `somethingWentWrong=false` a `processingStatus=0`, stejně jako u skutečných balíků. Tentokrát `statusMessage=null` a jediná událost měla `stateId="-3"` s vysvětlením, že číslo není v evidenci. | Výsledek „nenalezeno“. Ponechat fázi zásilky a při další plánované kontrole umožnit nový pokus. |

Nápis „DORUČENÝ“ z dřívější kontroly vykreslené stránky se liší od hodnoty „VYZVEDNUTÝ“ v přímo načteném JSON. Samotné vrácení dotazovaného čísla potvrzuje pouze shodu identifikátoru.

V lokální kontrolní sondě jsme v kopii úspěšné odpovědi nahradili stav neznámou hodnotou, ponechali v historii událost 91 a ověřili výsledek „nezmapovaný stav“. Samostatně prošly případy cizího čísla, příznaku chyby a chybějící události 91. Syntetické HTML při HTTP 200 bylo odmítnuto i s nesprávně deklarovaným typem JSON. Živý chybový vzorek měl podobu JSON. Sonda ověřuje rozhodovací pravidla návrhu, implementovaný aplikační parser bude mít vlastní regresní testy.

### Martinus – osobní odběr

Lokálně ověřeny čtyři soukromé vzory: dvě potvrzení objednávky s osobním odběrem, jedna výzva na prodejnu a jedna faktura. Potvrzení doplní název zboží, prodejnu a odhad, výzva nastaví připravenost a doloženou lhůtu v místním čase. Faktura uzavírá již evidovanou objednávku Martinusu podle dosavadního pravidla této integrace. Samotná faktura nedokládá zvolený způsob dopravy. Číslo v předmětu musí souhlasit s tělem zprávy, pokud je v předmětu uvedeno. Syntetické případy jsou v `tests/Unit/MartinusEmailParser.phpt`. Opakovaný import a přiřazení faktury k objednávce ověřuje `tests/Integration/EmailImport.Martinus.phpt`.

### IKEA – osobní odběr

V 17 lokálních EML jsou čtyři osobní odběry v obchodním domě nebo ve výdejním skladu IKEA. Pro každý jsou doloženy tři události:

- **Potvrzení objednávky** založí objednávku ve stavu „Připravuje se“. Z pole adresy výdejního místa musí být zřejmé, že jde o IKEA. Zpráva může doplnit popisek podle výrobků a rezervované okno odběru.
- **Výzva k vyzvednutí** nastaví „K vyzvednutí“. Parser porovná číslo v předmětu s čísly v těle, načte místo a zvolený čas. Výslovnou lhůtu „do dvou dnů“ počítá do konce druhého následujícího kalendářního dne v Praze. U kiosku slouží k identifikaci číslo objednávky.
- **Užíváte si své pohodlí?** potvrzuje převzetí jen s údajem „Výdejní místo - obchodní dům“ a stavem „Vyzvednuto Zákazníkem“. Čas převzetí pochází z těla zprávy.

Čtyři vzory pro externí odběr (včetně přeposlaného potvrzení) a jedno přeplánování bez čitelného čísla objednávky se nepřiřadí. Stejné pravidlo platí pro nejednoznačnou nebo rozdělenou objednávku bez identity jednotlivých částí. Import EML i IMAP používá stejný parser.

### Vaše-krmivo.cz – osobní odběr

Šest místních vzorků pokrývá dvě objednávky s odběrem na prodejně. Parser ověřuje adresu `info@vase-krmivo.cz` a shodu čísla objednávky v předmětu a těle. Číslo zůstává řetězcem včetně úvodních nul.

| Avízo | Stav | Údaje z e-mailu |
| --- | --- | --- |
| Potvrzení objednávky | Evidováno | Zvolená prodejna, odesílatel Vaše-krmivo.cz a popisek podle přehledu výrobků. |
| Přijetí platby a předání ke kompletaci | Připravuje se | Aktualizuje pouze existující objednávku daného vlastníka. Způsob dopravy v této zprávě chybí. |
| Připraveno k osobnímu odběru | K vyzvednutí | Adresa prodejny a lhůta podle výzvy. U formulace „během 7 dní“ počítáme do konce sedmého následujícího dne v Praze. |

Výzva může založit objednávku i samostatně. Ve vzorcích není potvrzení fyzického převzetí, výdejní PIN ani veřejný tracking. Převzetí lze potvrdit v aplikaci ručně.

### Luxor a Penerini – osobní odběr

| Obchod | Odesílatel | Pokrytí vzorů |
| --- | --- | --- |
| Luxor | `info@luxor.cz` | Dvě potvrzení a dvě výzvy se skutečně zvoleným vyzvednutím v knihkupectví. Dva daňové doklady uzavírají pouze již evidovanou objednávku. Potvrzení s PPL a dva e-maily k digitálnímu nákupu se odmítají. |
| Penerini | `eshop@penerini.cz` | Dvě potvrzení a dvě výzvy s osobním odběrem na prodejně v Brně. Potvrzení s výdejním místem Zásilkovny se odmítá. |

Obě integrace ověřují číslo objednávky proti tělu zprávy a hledají potvrzení zvoleného osobního odběru v rekapitulaci objednávky. Luxor doplní pobočku, případný datumový odhad a odkaz na detail objednávky z avíza. Penerini ve výzvě doplní adresu prodejny. Číslo objednávky zůstává referencí pro vyzvednutí.

Úložní doba v pracovních dnech se počítá od následujícího dne po přijetí avíza v časovém pásmu Prahy. Vynechává víkendy i české svátky. Lhůta končí poslední započtený den ve 23:59:59 místního času. IMAP předává datum přijetí ze schránky. U ručního importu se použije první čitelný čas z hlaviček `Received`, případně datum odeslání avíza.

### DATART – osobní odběr

Sedmnáct vzorů od `noreply@datart.cz` pokrývá osobní odběr a RYCHLART na prodejně. Parser ověřuje způsob doručení nebo výslovnou výzvu k odběru na prodejně DATART a shodu čísla objednávky s tělem zprávy.

| Avízo | Stav a doplněné údaje |
| --- | --- |
| Potvrzení objednávky a přijetí platby | Připravuje se. Doplní pobočku, popisek z nejdražší položky, dostupný odhad a odkaz na detail objednávky. |
| Cesta na prodejnu | Na cestě. Doplní cílovou pobočku. |
| Výzva k vyzvednutí | K vyzvednutí. Doplní adresu, PIN a poslední den odběru. |
| Faktura nebo daňový doklad | Vyzvednuto pouze u již evidovaného osobního odběru. |
| Potvrzení storna | Stornováno pouze u již evidovaného osobního odběru. |

Avíza k externí dopravě se nepřiřazují. Odkaz na detail objednávky se bere z e-mailu, protože jeho identifikátor se liší od čísla objednávky.

### Alza – storno objednávky

Obě doložené šablony používá odesílatel `sluzebnicek@alza.cz`. Zpráva může potvrdit storno nebo oznámit zrušení po uplynutí lhůty pro odběr. Číslo v předmětu a těle musí souhlasit. Storno uzavírá již evidovanou objednávku Alzy daného vlastníka. Pokud číslo odpovídá více zásilkám, zpráva vyžaduje ruční kontrolu.
