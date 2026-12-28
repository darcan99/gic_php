# Mettere GIC-PHP su un hosting

Per chi amministra il sito del gruppo: serve il pannello dell'hosting e un
programma FTP (o il gestore di file del pannello).

## Prima di cominciare

- **PHP 8.1 o più recente**: di solito si sceglie dal pannello.
- **Un database vuoto**, MySQL 8.0.16 o MariaDB 10.4 o più recenti. Segna i
  quattro dati che dà il pannello: indirizzo del server (non sempre è
  `localhost`), nome, utente e password.
- **https attivo** sul dominio: senza, le password viaggiano in chiaro.

## Installare

1. Da <https://github.com/darcan99/gic_php> scarica **Code → Download ZIP** e
   scompattalo.
2. Carica **il contenuto** della cartella `gic_php-main` dove vuoi il
   gestionale, per esempio `gestionale/`. Controlla che ci siano anche i file
   `.htaccess`: alcuni programmi FTP li nascondono.
3. Apri `https://indirizzo-del-sito/gestionale/installa.php`. Se al server
   manca qualcosa, la pagina dice che cosa. Altrimenti scrivi i dati del
   database e quelli del primo amministratore.
4. Entra e apri **Configurazione → Controllo del server**.

Installa subito dopo aver caricato i file: finché l'installazione non è
fatta, la pagina la può usare chiunque la trovi.

## Aruba Hosting Linux, con il sito del gruppo già presente

I piani offrono PHP da 8.0 a 8.5 e MySQL 8; nel piano Basic il database è a
pagamento. I nomi delle voci nel pannello possono cambiare.

1. **Copia di sicurezza del sito attuale**, file e database.
2. **Versione di PHP**: guardala nel pannello di controllo. Se è 8.1 o più
   recente non toccarla. Se è più vecchia, cambiarla può riguardare anche il
   sito del gruppo: prima verifica che regga la versione nuova.
3. **Database**: scegline uno **vuoto**, mai quello del sito. Aprilo con
   phpMyAdmin per controllare che non abbia tabelle. Copia dal pannello
   indirizzo del server, nome e utente: l'indirizzo di solito non è `localhost`.
4. **File**: con l'FTP entra nella cartella dove sta il sito, crea
   `gestionale` e carica lì dentro i file. Non toccare niente fuori da quella
   cartella, in particolare `index.php` e `.htaccess` del sito.
5. Apri `https://www.dominio-del-gruppo.it/gestionale/installa.php`.

I promemoria via email partono con la prima pagina aperta nella giornata. Per
non dipendere da chi entra, un'attività pianificata del pannello, se c'è, può
aprire ogni mattina `https://www.dominio-del-gruppo.it/gestionale/index.php?p=login`.

Se il gestionale mostra la pagina «non trovata» del sito, sono le regole del
`.htaccess` del sito: segnalalo prima di modificarlo. Per toglierlo del tutto
basta cancellare la cartella `gestionale` e svuotare il suo database.

## La prova, in ordine

1. **Controllo del server**: tutto «a posto» e tutti i file «protetti». Se un
   file risulta «aperto a tutti», fermati: non caricare dati veri.
2. **Email**: in Configurazione scegli come spedire e manda l'email di prova.
3. **Un documento**: caricalo in Archivio e riscaricalo.
4. **Backup completo**: crealo e scaricalo. È la prova più pesante per un
   hosting economico.
5. **Ripristino**: rimetti lo stesso pacchetto da Configurazione e ricontrolla
   che il documento ci sia.
6. **Google Drive**, per ultimo: l'indirizzo da registrare presso Google è
   quello definitivo del sito.

## Se qualcosa non va

- **Pagina bianca o errore 500 appena caricati i file**: controlla la versione
  di PHP. Se è giusta, guarda nel registro degli errori se l'hosting rifiuta
  una riga di `.htaccess` («not allowed here») e segnalala.
- **«Connessione al database non riuscita»**: quasi sempre è l'indirizzo del
  server, che va copiato dal pannello.
- **Il backup si interrompe**: l'hosting limita la durata delle pagine. Chiedi
  di alzare `max_execution_time`.
- Per tutto il resto, il registro degli errori di PHP nel pannello dice il
  file e la riga. Prima di mandarlo a qualcuno, controlla che non contenga
  password o dati dei soci.

## Ricominciare da zero

Svuota il database, togli `config.php` e la cartella `dati/`, e riapri
`installa.php`. Si perde tutto: solo sulle installazioni di prova.
