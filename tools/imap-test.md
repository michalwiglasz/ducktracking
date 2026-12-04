# Jednorázový test IMAP na webhostingu

1. Nahraj `imap-test.php` do kořene webu přístupného přes HTTPS. Skript je samostatný, vyžaduje PHP 8.3+ s OpenSSL a funkcemi pro síťové streamy. Funguje i bez Composeru a rozšíření imap.
2. **O úroveň výš, mimo veřejný adresář**, vytvoř soukromý soubor `imap-test.local.php` podle následujícího vzoru. Použij celou adresu vyhrazené importní schránky, její heslo pro IMAP a samostatný náhodný klíč testu (alespoň 24 znaků, lze vygenerovat správcem hesel). Soubor s vyplněnými údaji vytvářej mimo pracovní kopii Gitu.

   ```php
   <?php
   return [
       'key' => '',
       'username' => '',
       'password' => '',
   ];
   ```

3. Otevři na své doméně přes HTTPS cestu `/imap-test.php`, zadej klíč testu a stiskni **Otestovat připojení**. Výsledek se zobrazí v prohlížeči. Skript ověří certifikát serveru `imap.seznam.cz:993`, přihlásí se a otevře INBOX příkazem EXAMINE. Funguje i s prázdnou schránkou. Nečte obsah zpráv a nemění jejich příznaky.
4. Pokud selže TLS, ověř na hostingu dostupnost odchozího portu 993 a podporu OpenSSL. Při chybě přihlášení ověř celou adresu a heslo pro poštovní aplikaci. Po dokončení odstraň z hostingu oba soubory.

Test pokrývá spojení z webového PHP a přístup ke schránce. Doručení přeposlaného avíza a jeho zpracování parserem se ověřuje samostatně.
