# Demo di GIC-PHP

Installa GIC-PHP con un **gruppo speleologico inventato**, per provarlo
senza inserire dati a mano.

## Cosa contiene

| Area | Dati |
| --- | --- |
| Soci | 8 soci (uno non più attivo) con codici, anagrafica e codici fiscali di prova, iscrizioni SSI e CAI su due anni |
| Utenze | un amministratore e due soci |
| Magazzino | 10 articoli: corde (una scaduta, una in scadenza), moschettoni, ancoraggi, caschi; carichi e scarichi con il motivo |
| Uscite | 4 attività con partecipanti e materiale consegnato, 2 progetti con uscite, pianificazione |
| Contabilità | conti con saldo iniziale, prima nota su due anni, 20 ricevute numerate, 3 note spese in stati diversi |
| Organi | direttivo eletto in assemblea, 3 riunioni con verbali e la prossima assemblea |
| Archivio | 8 documenti: verbale firmato, statuto, rendiconto, scheda tecnica, certificato, rilievo… |
| Scuola | un corso concluso con presenze, quote e attestati, uno con le iscrizioni aperte, 4 allievi, qualifiche degli istruttori |

Le date sono calcolate dal giorno dell'installazione (anno in corso e anno
precedente), quindi la demo sembra sempre «viva». Le email dei soci sono su
`example.org`: nessun messaggio arriva a persone vere.

## Installare dal browser

1. Carica GIC-PHP sul sito e crea un database MySQL o MariaDB **vuoto**.
   Non aprire `installa.php`: ci pensa la demo.
2. Apri `indirizzo-del-sito/demo/`, scrivi i dati del database, spunta la
   conferma e premi «Installa la demo».
3. Entra con una delle utenze qui sotto.

L'installatore funziona solo dove GIC-PHP non è ancora installato (nessun
`config.php`). Inserisce i dati passando dall'applicazione come farebbe un
utente, quindi il server deve poter aprire il proprio indirizzo: su qualche
hosting questo è bloccato, e allora resta la strada della riga di comando.

## Installare da riga di comando

    php strumenti/demo.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD] [NOME]
    php strumenti/demo.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root

Copia l'applicativo in `RADICE_WEB/gic_demo` e lo installa nel database
`gic_demo`. **Ogni volta cancella e ricrea da zero** cartella e database.

## Utenze

| Email | Password | Ruolo |
| --- | --- | --- |
| admin@demo.it | Demo-Admin-1 | amministratore |
| anna@demo.it | Demo-Socio-1 | socia |
| luca@demo.it | Demo-Socio-1 | socio |
| giulia@demo.it | Demo-Socio-1 | tesoriera |

Queste password sono pubbliche: **la demo serve solo a provare**. Per i dati
veri del gruppo si installa da `installa.php`.

## File

| File | Cosa fa |
| --- | --- |
| `index.php` | l'installatore dal browser |
| `dati-demo.php` | i dati inventati, in comune con `strumenti/demo.php` |
