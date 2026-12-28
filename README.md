# GIC-PHP

Gestionale gratuito e open source per gruppi speleologici: soci, attività e
progetti, pianificazione, magazzino del materiale (chi ha preso cosa e quando
lo riporta), rendiconto annuale e, per le associazioni di promozione sociale,
contabilità per cassa con le ricevute e i rimborsi spese ai soci (anche su
autocertificazione dei volontari), organi sociali, assemblee e riunioni con i
verbali e le convocazioni per email, anagrafica completa dei soci con foto e
controllo del codice fiscale, tesseramenti SSI/CAI.

È la riscrittura in **PHP + MySQL** di
[Gestionale Speleo (GIC)](https://github.com/poporni/GIC-gestionale-speleo) di
POPORNI, nato in React + Supabase. Lo scopo è farlo girare su un normale
hosting condiviso: niente servizi esterni, niente Node, niente compilazione.

## Stato

**In costruzione.** Si installa, si entra, si gestiscono utenze, soci,
magazzino, configurazione con le copie di sicurezza, attività, progetti con le
loro uscite e movimentazione del materiale, rendiconto con CSV e stampa,
importazione delle copie di sicurezza (anche dall'originale su Supabase).
Avvio guidato del primo accesso per l'admin, pianificazione delle uscite.
La conversione dell'originale è completa. In più rispetto all'originale:
contabilità per cassa dell'APS con il rendiconto Modello D e le ricevute,
rimborsi spese ai soci collegati al magazzino, organi sociali e cariche,
assemblee e riunioni con presenze, deleghe, numero legale, verbali e delibere,
convocazioni per email, anagrafica con codice fiscale e foto, tesseramenti,
tesserino del socio, archivio documenti con i file ordinati in cartelle,
scuola di speleologia con corsi, allievi, presenze, quote e attestati,
specchio dell'archivio su Google Drive, backup completo in un file unico
con ripristino (anche su un server nuovo).

| Parte | Stato |
| --- | --- |
| Schema MySQL (`database/001_installazione.sql`, `002_contabilita.sql`, `003_rimborsi.sql`, `004_autocertificazioni.sql`, `005_organi.sql`, `006_email.sql`, `007_anagrafica.sql`, `008_magazzino.sql`, `009_archivio.sql`, `010_scuola.sql`, `011_drive.sql`, `012_relazioni.sql`, `013_tesoriere.sql`, `014_associazione.sql`, `015_adesioni.sql`, `016_sicurezza.sql`, `017_promemoria.sql`, `018_certificato.sql`, `019_date_socio.sql`) | fatto, 209 prove |
| Mappa delle regole dell'originale (`docs/ANALISI.md`) | fatta |
| Installazione dal browser | fatta |
| Accesso, utenze e permessi | fatto, 70 prove via HTTP |
| Soci e periodi di attività | fatto, 100 prove via HTTP |
| Dati associativi, tipologie di socio con la quota, incasso delle quote in blocco, affiliazioni del gruppo ad altri enti | fatti, 51 prove via HTTP; non c'è nell'originale |
| Pagina iniziale: azioni rapide, cose da fare, appuntamenti, la mia situazione | fatta, 22 prove via HTTP |
| Tesoriere: la contabilità a chi ne ha la carica | fatto, 36 prove via HTTP |
| Attività, progetti e uscite, con i partecipanti | fatto, 154 prove via HTTP (con la movimentazione e chi può modificare) |
| Pianificazione delle uscite | fatta, 59 prove via HTTP |
| Tesserino del socio, singolo o in blocco | fatto, nella prova dell'anagrafica |
| Archivio documenti in locale: cartelle per argomento e anno, documenti collegati a soci, articoli e riunioni, collegamenti esterni, ZIP | fatto, 45 prove via HTTP |
| Backup completo in un file unico (database con password, file, applicativo), cifratura facoltativa, ripristino da Configurazione o con `ripristina.php` su un server nuovo | fatto, 45 prove via HTTP; non c'è nell'originale |
| Specchio dell'archivio su Google Drive (a senso unico, cartella dei riservati a parte, coda senza cron) | fatto, 36 prove via HTTP con un Drive finto; non c'è nell'originale |
| Scuola di speleologia: corsi con direttore e istruttori, allievi soci o esterni, calendario e presenze, requisiti, quote con ricevuta, esito e attestati, qualifiche con scadenze | fatta, 83 prove via HTTP; non c'è nell'originale |
| Magazzino: articoli, carichi e scarichi con il motivo, tipologie con la vita e scadenza degli articoli, rottamazione, magazzinieri | fatto, 119 prove via HTTP |
| Movimentazione del materiale su attività e progetti | fatta |
| Configurazione del gruppo (nome, colori, loghi, permessi) e copie di sicurezza | fatto, 64 prove via HTTP |
| Avvio guidato del primo accesso | fatto, 36 prove via HTTP |
| Rendiconto ed esportazioni (CSV, stampa) | fatto, 55 prove via HTTP (con l'importazione) |
| Stampe su modello comune e certificato medico | fatto, 37 prove via HTTP |
| Importazione da un'installazione Supabase o da una copia di GIC-PHP | fatta |
| Contabilità per cassa dell'APS (prima nota, conti, Modello D) e ricevute; consultazione in lettura per i soci | fatta, 82 prove via HTTP; non c'è nell'originale |
| Rimborsi spese ai soci (anche senza scontrino, art. 17 CTS), anno e spesa d'acquisto del materiale | fatti, 86 prove via HTTP; non c'è nell'originale |
| Organi sociali e cariche; assemblee e riunioni con convocazione, presenze e deleghe, numero legale, verbale, delibere ed elezioni | fatti, 67 prove via HTTP; non c'è nell'originale |
| «Partecipo» alle uscite pianificate, con posti, note e appuntamento in calendario via email | fatto, 54 prove via HTTP con un server SMTP finto; non c'è nell'originale |
| Scheda di sicurezza dell'uscita, con i contatti di emergenza dei soci | fatto, provata insieme a «Partecipo»; non c'è nell'originale |
| Promemoria automatici via email: quote, tessere, scadenze, riunioni | fatto, 31 prove via HTTP con un server SMTP finto; non c'è nell'originale |
| Convocazioni per email (SMTP o posta dell'hosting) con registro degli invii | fatte, 35 prove via HTTP con un server SMTP finto; non c'è nell'originale |
| Codice socio, anagrafica con codice fiscale controllato, foto; tesseramenti SSI, CAI e altri enti | fatti, 82 prove via HTTP; non c'è nell'originale |

## Aggiornare un'installazione

Si sostituiscono i file sul server lasciando `config.php` e la cartella
`dati/`. Alla prima pagina aperta GIC-PHP crea da sé le tabelle nuove (la
0.10.0 quelle della contabilità, `database/002_contabilita.sql`; la 0.11.0
quelle dei rimborsi e due colonne del materiale, `database/003_rimborsi.sql`;
la 0.12.0 le colonne delle autocertificazioni, `database/004_autocertificazioni.sql`;
la 0.13.0 organi, cariche e riunioni, `database/005_organi.sql`; la 0.14.0
impostazioni e registro delle email, `database/006_email.sql`; la 0.15.0
anagrafica, codice socio e tesseramenti, `database/007_anagrafica.sql`; la
0.17.0 motivo degli scarichi e vita delle tipologie, `database/008_magazzino.sql`;
la 0.19.0 l'archivio documenti, `database/009_archivio.sql`; la 0.20.0 la
scuola di speleologia, `database/010_scuola.sql`; la 0.21.0 lo specchio su
Google Drive, `database/011_drive.sql`; la 0.23.0 chi può modificare le
relazioni, `database/012_relazioni.sql`; la 0.24.0 il tesoriere,
`database/013_tesoriere.sql`; la 0.28.0 tipologie di socio, affiliazioni e
materiale previsto, `database/014_associazione.sql`; la 0.36.0 le iscrizioni alle uscite,
`database/015_adesioni.sql`; la 0.37.0 la scheda di sicurezza,
`database/016_sicurezza.sql`; la 0.38.0 i promemoria,
`database/017_promemoria.sql`; la 0.39.0 il certificato medico,
`database/018_certificato.sql`; la 0.40.0 le date del socio,
`database/019_date_socio.sql`): non
serve phpMyAdmin. Prima di aggiornare conviene scaricare una copia di
sicurezza da Configurazione. Le foto dei soci (`dati/foto`) non sono nella
copia di sicurezza: si salvano copiando la cartella `dati/`.

## Provare la demo

La cartella `demo/` installa GIC-PHP con un gruppo speleologico inventato:
soci, magazzino, attività e progetti, pianificazione, prima nota e ricevute,
note spese in tutti gli stati, direttivo eletto in assemblea, verbali,
archivio dei documenti, scuola di speleologia con corsi e allievi.

**Dal browser**, al posto dell'installazione normale:

1. Carica i file sul sito (o in `C:\xampp\htdocs\gic`) e crea un database
   **vuoto**.
2. Apri `indirizzo-del-sito/demo/` (es. `http://localhost/gic/demo/`),
   scrivi i dati del database e premi «Installa la demo». Ci vuole meno di
   un minuto.

**Da riga di comando**, con XAMPP: crea (o ricrea da zero) la cartella e il
database `gic_demo`:

    php strumenti/demo.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root

Utenze: `admin@demo.it` / `Demo-Admin-1` (amministratore), `anna@demo.it`
e `luca@demo.it` / `Demo-Socio-1` (soci), `giulia@demo.it` / `Demo-Socio-1` (tesoriera). Le password sono pubbliche: la
demo serve solo a provare, mai per i dati veri. Dettagli in
[`demo/LEGGIMI.md`](demo/LEGGIMI.md).

## Requisiti

- PHP 8.1 o successivo con PDO MySQL
- MySQL 8.0.16+ oppure MariaDB 10.4+
- Apache con `.htaccess` attivo (su altri server vanno riprodotti i divieti
  di accesso alle cartelle `app/`, `database/`, `strumenti/`, `prove/`,
  `docs/`, `dati/` e al file `config.php`)
- La cartella `dati/` (la crea l'applicativo) dev'essere scrivibile dal
  server web: ci vanno i loghi caricati
- Per il backup completo, l'estensione zip di PHP; per lo specchio su Drive,
  l'estensione curl

Il database usa solo tabelle, chiavi e vincoli: niente trigger, viste o
procedure. Si installa quindi anche dove l'hosting non dà quei privilegi.

## Installare

Per un hosting vero c'è la guida passo passo: [`docs/HOSTING.md`](docs/HOSTING.md).

1. Crea dal pannello dell'hosting un database MySQL **vuoto** e un utente.
2. Carica i file sul sito.
3. Apri il sito nel browser: si apre `installa.php`. Scrivi i dati del
   database e quelli del primo amministratore.
4. Entra con l'email e la password appena scelte, apri **Utenze** e collega
   il tuo account al tuo socio.

L'installazione scrive `config.php`, che contiene la password del database.
A installazione fatta `installa.php` rifiuta di ripartire.

## Spostare su un altro server

Da **Configurazione → Backup completo** si scarica un pacchetto `.zip` con
tutto: applicativo, database con le utenze, documenti, loghi e foto (con una
parola d'ordine, se la scegli, è cifrato). Sul server nuovo:

1. Crea un database MySQL **vuoto**.
2. Carica nella cartella del sito il pacchetto e `ripristina.php` (si
   scarica dalla stessa sezione).
3. Apri `ripristina.php` nel browser e scrivi i dati del database.

Alla fine `ripristina.php` cancella sé stesso e il pacchetto, e si entra
con le utenze di prima. Lo stesso pacchetto si ripristina anche sul sito
che c'è, da Configurazione. Va custodito come un dato sensibile.

## Prove

Non sono nello zip scaricato da GitHub: servono i file presi con `git clone`.

Non usarle su un server di produzione: creano e cancellano database.

```
php strumenti/prova_schema.php 127.0.0.1 3306 root
php prove/prova-accesso.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root
php prove/prova-soci.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root
php prove/prova-magazzino.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root
php prove/prova-configurazione.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root
```

Le prove in `prove/` copiano l'applicativo in una cartella usa e getta
sotto la radice web, lo installano dal browser e lo usano via HTTP. Alla fine
cancellano copia e database.

## Struttura

| Cartella | Contenuto |
| --- | --- |
| `index.php` | Unico punto d'ingresso, pagine scelte con `?p=` |
| `installa.php` | Installazione dal browser |
| `demo/` | Installatore della demo con dati inventati |
| `app/lib/` | Una classe per file |
| `app/pagine/`, `app/view/` | Pagine e layout |
| `assets/` | CSS, Bootstrap e icone serviti dal sito (niente CDN) |
| `database/` | Schema |
| `docs/` | Analisi: decisioni e mappa di ogni regola dell'originale |
| `prove/`, `strumenti/` | Prove e script da riga di comando |

## Licenza

GIC-PHP è un'opera derivata da Gestionale Speleo (GIC),
Copyright (C) 2026 POPORNI, e ne mantiene la licenza:
**GNU Affero General Public License v3.0** (AGPL-3.0). Chi pubblica una
versione modificata, anche solo come sito web, deve rendere disponibile agli
utenti il codice sorgente della propria versione con la stessa licenza. Ogni
pagina ha nel piede il collegamento al sorgente: se pubblichi una tua
versione, cambia `GIC_SORGENTE` in `app/bootstrap.php`. Il testo completo
della licenza è in [LICENSE](LICENSE).

Bootstrap e Bootstrap Icons (`assets/vendor/`) sono distribuiti con licenza
MIT.

Riscrittura in PHP: Dario Candela.
