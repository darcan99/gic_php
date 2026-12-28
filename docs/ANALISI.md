# GIC-PHP — Analisi della riscrittura

Riscrittura in PHP + MySQL di **Gestionale Speleo (GIC) 1.3.4**
([poporni/GIC-gestionale-speleo](https://github.com/poporni/GIC-gestionale-speleo),
AGPL-3.0, © 2026 POPORNI). L'originale è React + Supabase (PostgreSQL, Auth,
Storage, una Edge Function). Questo documento dice dove è finita ogni regola
dell'originale, così la riscrittura si può verificare voce per voce.

Stato (0.5.0): **schema** fatto e provato; **accesso, utenze e permessi**
(§8), **soci e periodi di attività** (§9), **magazzino** (§10) e
**configurazione e copie di sicurezza** (§11) fatti e provati. Del resto le
colonne "Destinazione PHP" qui sotto sono il progetto da seguire. Fatti
finora: F-01…F-05, F-26…F-28, le regole R-SOCI-1…6 e R-MAG-1…3, le viste
materiale_v e magazzinieri_v, le policy 6–17 e 34–51.

---

## 1. Decisioni

| # | Decisione | Perché |
|---|---|---|
| D1 | **Pagine generate dal server, come CATAGEO.** Front controller `index.php?p=…`, niente mod_rewrite, niente Node, niente CDN, niente dipendenze composer in produzione. | Deve girare su un hosting condiviso economico ed essere manutenibile senza toolchain JavaScript. |
| D2 | **Nel database solo tabelle, chiavi, indici, CHECK e colonne calcolate.** Niente trigger, viste, procedure o funzioni. | Sugli hosting condivisi i privilegi TRIGGER / CREATE ROUTINE spesso mancano, e con il binlog attivo servirebbe SUPER. Uno script che usa solo DDL di base si installa ovunque da phpMyAdmin. |
| D3 | **Requisiti: MySQL 8.0.16+ o MariaDB 10.4+, InnoDB, utf8mb4_unicode_ci.** | Prima di MySQL 8.0.16 i CHECK sono accettati ma ignorati. La collation `_ci` sostituisce i `lower()` e gli `ilike` dell'originale. |
| D4 | **Partecipanti in una tabella relazionale** (`partecipanti`) al posto dei tre array paralleli per scheda. | Sparisce la sincronizzazione via trigger (`sync_partecipanti`) e la riscrittura dei nomi (`aggiorna_nomi_partecipanti`): il nome si legge per JOIN, e la chiave esterna protegge il socio dall'eliminazione. |
| D5 | **Gli id restano UUID in testo (CHAR(36)).** | Un gruppo che usa già GIC su Supabase può importare i suoi dati senza rinumerare niente. |
| D6 | **Utenti in una sola tabella `utenti`** (unione di `auth.users` e `profili_utenti`), password con `password_hash()`, sessioni PHP, freno ai tentativi falliti in `tentativi_accesso`. | Supabase Auth non c'è più: login, cambio password obbligatorio e creazione utenze diventano codice PHP. |
| D7 | **Loghi su disco** (`dati/loghi/`), non nel database. | Sostituisce il bucket Storage `logo-gruppo`. |
| D8 | **Stesse regole di accesso dell'originale, nessuna aggiunta.** | La prima versione deve essere equivalente: i dubbi sulle regole sono elencati in §7 e si decidono a parte. |

---

## 2. Tabelle

| Originale (PostgreSQL) | GIC-PHP (MySQL) | Differenze |
|---|---|---|
| `soci` | `soci` | `label_socio` calcolata come prima; in più `label_chiave` (TRIM) per l'indice unico, al posto di `lower(btrim())`. |
| `soci_riservati` | `soci_riservati` | — |
| `soci_periodi_attivita` | `soci_periodi_attivita` | L'indice parziale "un periodo aperto per socio" diventa la colonna calcolata `aperto` (1 o NULL) con UNIQUE(id_socio, aperto). |
| `auth.users` + `profili_utenti` | `utenti` | Unificate (D6). `user_id` → `id_utente`. |
| — | `tentativi_accesso` | Nuova (D6). |
| — | `schema_versione` | Nuova: versione dello schema per le migrazioni. |
| `configurazione_gruppo` | `configurazione_gruppo` | `avvio_completato` già inclusa. |
| `configurazione_permessi` | `configurazione_permessi` | CHECK su testo → ENUM. |
| `magazzinieri` | `magazzinieri` | — |
| `tipologia_materiale` | `tipologia_materiale` | — |
| `materiale` | `materiale` | `numeric` → DECIMAL(8,2). |
| `carico_scarico_magazzino` | `carico_scarico_magazzino` | — |
| `attivita`, `progetti`, `uscite_di_progetto`, `pianificazione` | stesse | Tolte le colonne array `soci_partecipanti`, `id_partecipanti`, `ospiti_partecipanti` (D4). |
| — | `partecipanti` | Nuova (D4). |
| `pianificazione_materiale` | `pianificazione_materiale` | — |
| `trasferimento_materiale_*`, `dettaglio_trasferimento_*` | stesse | — |
| `backup_dati` | `backup_dati` | `jsonb` → LONGTEXT con CHECK JSON_VALID. |

Tipi: `text` → VARCHAR/TEXT, `boolean` → TINYINT(1), `timestamptz` →
DATETIME (si salva in UTC, il PHP converte in Europe/Rome), `integer[]` e
`text[]` → tabella `partecipanti`.

Default tolti: `DEFAULT CURRENT_DATE` e `DEFAULT gen_random_uuid()` non sono
portabili tra MySQL 8 e MariaDB 10.4, quindi date di compilazione e UUID li
imposta il PHP. `modificata_il` invece si aggiorna da sé (`ON UPDATE
CURRENT_TIMESTAMP`).

Chiavi esterne: tolto `ON UPDATE CASCADE` dove la chiave è un intero
autoincrementale o un UUID che non cambia mai. È rimasto solo su
`codice_articolo` e `codice_tipologia`, che si possono rinominare.

### Limite di MySQL 8 da ricordare

MySQL 8 non ammette un CHECK né una colonna calcolata su una colonna che ha
una chiave esterna con `ON DELETE CASCADE` o `SET NULL`. Per questo la regola
"ogni riga di `partecipanti` appartiene a una sola scheda" non è un CHECK:
la garantisce il PHP (§4, regola R-PART-1). Le altre colonne calcolate e gli
altri CHECK sono stati scelti per non toccare colonne di quel tipo.

---

## 3. Le 51 regole di accesso (RLS) → permessi PHP

Nell'originale la sicurezza stava nelle policy RLS di PostgreSQL. Qui ogni
lettura e scrittura passa da una funzione PHP che controlla il permesso
**prima** di eseguire la query. Le tre funzioni di base:

- `Permessi::isAdmin()` — l'utente collegato ha `ruolo = 'admin'`
  (era `private.is_admin()`).
- `Permessi::isMagazziniere()` — il socio dell'utente è in `magazzinieri`
  con `attivo = 1` (era `private.is_magazziniere()`).
- `Permessi::ha($chiave)` — admin sempre sì; altrimenti dipende dal livello
  in `configurazione_permessi`: `tutti` → sì, `admin_magazzinieri` → solo se
  magazziniere, `admin` → no (era `private.ha_permesso()`).

"Autenticato" = c'è una sessione valida. Nessuna pagina, tranne login e
logo, risponde senza sessione.

| # | Tabella | Policy originale | Operazioni | Chi | Destinazione PHP |
|---|---|---|---|---|---|
| 1 | attivita | accesso utenti autenticati | tutte | autenticato | `Attivita::*` |
| 2 | pianificazione | accesso utenti autenticati | tutte | autenticato | `Pianificazione::*` |
| 3 | pianificazione_materiale | accesso utenti autenticati | tutte | autenticato | `Pianificazione::materiale*` |
| 4 | progetti | accesso utenti autenticati | tutte | autenticato | `Progetti::*` |
| 5 | uscite_di_progetto | accesso utenti autenticati | tutte | autenticato | `Progetti::uscita*` |
| 6 | carico_scarico_magazzino | lettura | SELECT | autenticato | `Magazzino::movimenti()` |
| 7 | carico_scarico_magazzino | inserimento | INSERT | `ha('carico_scarico')` | `Magazzino::registraCaricoScarico()` |
| 8 | carico_scarico_magazzino | modifica | UPDATE | `ha('carico_scarico')` | `Magazzino::modificaCaricoScarico()` |
| 9 | carico_scarico_magazzino | eliminazione | DELETE | `ha('carico_scarico')` | `Magazzino::eliminaCaricoScarico()` |
| 10 | materiale | lettura | SELECT | autenticato | `Magazzino::articoli()` |
| 11 | materiale | inserimento | INSERT | `ha('articoli')` | `Magazzino::creaArticolo()` |
| 12 | materiale | modifica | UPDATE | `ha('articoli')` | `Magazzino::modificaArticolo()` |
| 13 | materiale | eliminazione | DELETE | `ha('articoli')` | `Magazzino::eliminaArticolo()` |
| 14 | tipologia_materiale | lettura | SELECT | autenticato | `Tipologie::elenco()` |
| 15 | tipologia_materiale | inserimento | INSERT | `ha('tipi_articolo')` | `Tipologie::crea()` |
| 16 | tipologia_materiale | modifica | UPDATE | `ha('tipi_articolo')` | `Tipologie::modifica()` |
| 17 | tipologia_materiale | eliminazione | DELETE | `ha('tipi_articolo')` | `Tipologie::elimina()` |
| 18 | trasferimento_materiale_attivita | lettura | SELECT | autenticato | `Movimentazione::trasferimenti()` |
| 19 | trasferimento_materiale_attivita | inserimento | INSERT | `ha('movimentazione')` | `Movimentazione::creaTrasferimento()` |
| 20 | trasferimento_materiale_attivita | modifica | UPDATE | `ha('movimentazione')` | `Movimentazione::modificaTrasferimento()` |
| 21 | trasferimento_materiale_attivita | eliminazione | DELETE | `ha('movimentazione')` | `Movimentazione::eliminaTrasferimento()` |
| 22 | trasferimento_materiale_progetto | lettura | SELECT | autenticato | come 18 |
| 23 | trasferimento_materiale_progetto | inserimento | INSERT | `ha('movimentazione')` | come 19 |
| 24 | trasferimento_materiale_progetto | modifica | UPDATE | `ha('movimentazione')` | come 20 |
| 25 | trasferimento_materiale_progetto | eliminazione | DELETE | `ha('movimentazione')` | come 21 |
| 26 | dettaglio_trasferimento_attivita | lettura | SELECT | autenticato | `Movimentazione::righe()` |
| 27 | dettaglio_trasferimento_attivita | inserimento | INSERT | `ha('movimentazione')` | `Movimentazione::aggiungiRiga()` |
| 28 | dettaglio_trasferimento_attivita | modifica | UPDATE | `ha('movimentazione')` | `Movimentazione::modificaRiga()` |
| 29 | dettaglio_trasferimento_attivita | eliminazione | DELETE | `ha('movimentazione')` | `Movimentazione::eliminaRiga()` |
| 30 | dettaglio_trasferimento_progetti | lettura | SELECT | autenticato | come 26 |
| 31 | dettaglio_trasferimento_progetti | inserimento | INSERT | `ha('movimentazione')` | come 27 |
| 32 | dettaglio_trasferimento_progetti | modifica | UPDATE | `ha('movimentazione')` | come 28 |
| 33 | dettaglio_trasferimento_progetti | eliminazione | DELETE | `ha('movimentazione')` | come 29 |
| 34 | magazzinieri | lettura | SELECT | autenticato | `Magazzinieri::elenco()` |
| 35 | magazzinieri | scrittura solo admin | INSERT/UPDATE/DELETE | admin | `Magazzinieri::salva()`, `::elimina()` |
| 36 | soci | lettura | SELECT | autenticato ¹ | `Soci::elenco()`, `::scheda()` |
| 37 | soci | scrittura solo admin | INSERT/UPDATE/DELETE | admin | `Soci::salva()`, `::elimina()` |
| 38 | soci_periodi_attivita | lettura utenti | SELECT | autenticato | `Soci::periodi()` |
| 39 | soci_periodi_attivita | scrittura admin | INSERT/UPDATE/DELETE | admin | `Soci::salvaPeriodo()`, `::eliminaPeriodo()` |
| 40 | soci_riservati | propria riga | tutte | il socio stesso | `Soci::riservati()`, `::salvaRiservati()` |
| 41 | soci_riservati | solo admin | tutte | admin | come 40 |
| 42 | profili_utenti | lettura propria o admin | SELECT | sé stesso o admin | `Utenti::profilo()`, `::elenco()` |
| 43 | configurazione_gruppo | lettura | SELECT | **anche senza login** | `Configurazione::gruppo()` (serve alla pagina di login) |
| 44 | configurazione_gruppo | modifica solo admin | UPDATE | admin | `Configurazione::salvaGruppo()` |
| 45 | configurazione_permessi | lettura | SELECT | autenticato | `Permessi::correnti()` |
| 46 | configurazione_permessi | scrittura solo admin | UPDATE | admin | `Configurazione::salvaPermessi()` |
| 47 | backup_dati | solo admin legge | SELECT | admin | `Backup::elenco()`, `::scarica()` |
| 48 | backup_dati | solo admin elimina | DELETE | admin | `Backup::elimina()` |
| 49 | storage logo-gruppo | scrittura solo admin | caricamento | admin | `Configurazione::caricaLogo()` |
| 50 | storage logo-gruppo | modifica solo admin | sostituzione | admin | come 49 |
| 51 | storage logo-gruppo | eliminazione solo admin | rimozione | admin | `Configurazione::rimuoviLogo()` |

¹ Nell'interfaccia originale la pagina Soci si nasconde agli utenti non admin
se `configurazione_gruppo.pagina_soci_utenti = false`, ma la tabella resta
leggibile a tutti (serve agli elenchi dei partecipanti). Si mantiene così.

`backup_dati` non ha regole di inserimento: una copia nasce solo da
`Backup::crea()` (funzione F-26). `profili_utenti` non ha regole di scrittura:
le utenze le crea solo la gestione utenze (F-28).

---

## 4. Le 27 funzioni e i 23 trigger → regole PHP

Ogni regola ha un codice. Quando il PHP esiste, il codice va citato nel
commento della funzione che la applica, così la si ritrova con una ricerca.

### Funzioni di permesso

| Codice | Originale | Destinazione PHP |
|---|---|---|
| F-01 | `private.is_admin()` | `Permessi::isAdmin()` |
| F-02 | `private.is_magazziniere()` | `Permessi::isMagazziniere()` |
| F-03 | `private.ha_permesso(chiave)` | `Permessi::ha($chiave)` |
| F-04 | `public.permessi_correnti()` | `Permessi::correnti()`: elenco chiave → sì/no per l'utente collegato |
| F-05 | `public.contatti_socio(id)` | `Soci::contatti($id)`: email e telefono se admin, se è il socio stesso, oppure se `contatti_soci_utenti = 1`. La data di nascita mai. |

### Soci e periodi

| Codice | Originale (trigger → funzione) | Regola | Destinazione PHP |
|---|---|---|---|
| R-SOCI-1 | `soci_senza_anno_non_attivo` → `soci_senza_anno_non_attivo()` | Un socio inserito senza anno di associazione nasce non attivo. | `Soci::salva()`, in inserimento |
| R-SOCI-2 | `trg_sync_periodi_attivita` → `sync_periodi_attivita()` | Inserimento attivo con anno → apre un periodo da max(anno, 1950). Passaggio a non attivo → chiude il periodo aperto all'anno corrente (mai prima dell'inizio). Ritorno ad attivo → riapre il periodo chiuso quest'anno, se c'è, altrimenti ne apre uno nuovo da quest'anno. | `Soci::salva()`, nella stessa transazione |
| R-SOCI-3 | `associazione_prima_periodi` → `associazione_prima_periodi()` | L'anno di associazione non può essere successivo al primo anno dei periodi. | `Soci::salva()` |
| R-SOCI-4 | `periodo_dopo_associazione` → `periodo_dopo_associazione()` | Un periodo non può iniziare prima dell'anno di associazione. | `Soci::salvaPeriodo()` |
| R-SOCI-5 | `soci_disattiva_magazziniere` → `disattiva_magazziniere_se_socio_non_attivo()` | Socio disattivato → il suo magazziniere diventa non attivo. | `Soci::salva()` |
| R-SOCI-6 | `socio_partecipante_protetto` → `socio_non_eliminabile_se_partecipante()` | Non si elimina un socio che ha partecipato: messaggio con l'elenco di dove compare, e invito a segnarlo non attivo. | Già garantita dalla chiave esterna `partecipanti.id_socio`; `Soci::elimina()` costruisce il messaggio leggibile prima di tentare. |
| — | `soci_rinominato` → `aggiorna_nomi_partecipanti()` | Riscriveva i nomi negli array dopo un cambio di nome. | **Non serve più** (D4): i nomi si leggono per JOIN. |

### Partecipanti

| Codice | Originale | Regola | Destinazione PHP |
|---|---|---|---|
| R-PART-1 | — (nuova, per D4) | Ogni riga di `partecipanti` ha esattamente una tra `id_attivita`, `id_uscita`, `id_progetto`, `id_pianificazione`. | `Partecipanti::salva($tipo, $id, $elenco)` è l'unico punto che scrive la tabella. |
| R-PART-2 | 4 × `sync_partecipanti` → `sync_partecipanti()` | Un nome che corrisponde a un socio (senza badare a maiuscole e spazi) diventa quel socio, gli altri diventano ospiti. Niente doppioni, ordine mantenuto, prima i soci poi gli ospiti. Un id socio inesistente è un errore. | `Partecipanti::salva()`: cancella e riscrive le righe della scheda nella transazione del salvataggio. |

### Schede: compilatore e pianificazione

| Codice | Originale | Regola | Destinazione PHP |
|---|---|---|---|
| R-COMP-1 | 4 × `trg_forza_compilatore` → `forza_compilatore()` | In inserimento `id_socio` = socio dell'utente collegato; in modifica non cambia. Unica eccezione: la trasformazione di un'attività (R-TRAS-1), che conserva il compilatore originale. | `Attivita::salva()`, `Progetti::salva()`, `Progetti::salvaUscita()`, `Pianificazione::salva()` ignorano `id_socio` arrivato dal modulo. |
| R-PIAN-1 | `trg_pianificazione_salvataggio` → `pianificazione_prima_del_salvataggio()` | Senza data inizio e stato "programmata" → "da_pianificare"; con data inizio e stato "da_pianificare" → "programmata". `creata_il` non cambia in modifica. | `Pianificazione::salva()`. `modificata_il` lo aggiorna già MySQL. |

### Magazzino

| Codice | Originale | Regola | Destinazione PHP |
|---|---|---|---|
| R-MAG-1 | `magazzinieri_socio_attivo` → `magazziniere_richiede_socio_attivo()` | Un magazziniere attivo deve essere un socio attivo. | `Magazzinieri::salva()` |
| R-MAG-2 | `articolo_protetto` → `articolo_protetto()` | Non si elimina un articolo con movimenti: messaggio con il numero di movimenti. | Già garantita dalle chiavi esterne; `Magazzino::eliminaArticolo()` conta e spiega prima di tentare. |
| R-MAG-3 | `tipologia_protetta` → `tipo_articolo_protetto()` | Non si elimina una tipologia in uso, e non se ne cambia il codice se in uso (il nome sì). | Eliminazione: chiave esterna + messaggio in `Tipologie::elimina()`. Cambio codice: `Tipologie::modifica()` lo rifiuta se ci sono articoli (la chiave esterna lo propagherebbe in cascata). |

### Materiale in giro

| Codice | Originale | Regola | Destinazione PHP |
|---|---|---|---|
| R-GIRO-1 | `controlla_in_giro_attivita()` + trigger differiti `in_giro_dettaglio_attivita`, `in_giro_trasferimento_attivita` | Per ogni attività e articolo, la somma di `numero_per_in_giro` non va sotto zero (non si riconsegna più di quanto consegnato). | `Movimentazione::verificaInGiro('attivita', $id)` chiamata da ogni operazione su trasferimenti e righe, **dopo** le modifiche e **prima** del COMMIT; se fallisce, ROLLBACK. Se un trasferimento cambia attività si controllano la vecchia e la nuova. |
| R-GIRO-2 | `controlla_in_giro_progetto()` + trigger differiti `in_giro_dettaglio_progetti`, `in_giro_trasferimento` | Come R-GIRO-1 per i progetti. | `Movimentazione::verificaInGiro('progetto', $id)` |

Le quattro funzioni `trg_in_giro_*` dell'originale servivano solo a chiamare
quelle di controllo dai trigger: in PHP non hanno un equivalente a sé.

### Operazioni composte

| Codice | Originale | Regola | Destinazione PHP |
|---|---|---|---|
| R-TRAS-1 | `public.trasforma_attivita(id, progetto, titolo, tipo)` | Un'attività diventa un'uscita di progetto: su un progetto esistente (i partecipanti dell'attività si aggiungono a quelli del progetto) o su uno nuovo creato con titolo e tipo. L'uscita prende tutti i campi dell'attività. Ogni trasferimento di materiale passa al progetto con le sue righe. L'attività si elimina. Tutto in una transazione, con l'attività bloccata (`SELECT … FOR UPDATE`). | `Attivita::trasformaInUscita()` |
| F-26 | `public.crea_backup(versione)` | Solo admin. Copia di tutte le tabelle tranne `backup_dati` in un JSON, conta le righe, conserva le ultime 10 copie. | `Backup::crea()`. In più va escluso `tentativi_accesso`, e `utenti.password_hash` non va nella copia. |
| F-27 | `public.collega_mio_account(id_socio)` | Solo admin: collega il proprio account a un socio, che non deve essere già collegato a un altro. | `Utenti::collegaMioAccount()` (avvio guidato) |
| F-28 | Edge Function `gestione-utenze` | Solo admin. `crea`: utenza per un socio con email e ruolo, password temporanea di 12 caratteri, cambio obbligatorio al primo accesso. `reimposta_password`: nuova password temporanea. `revoca`: elimina l'utenza. | `Utenti::crea()`, `::reimpostaPassword()`, `::revoca()`. La password temporanea si mostra una volta sola all'admin. |

Conteggio: 22 funzioni nello schema `private` + 5 in `public` = 27.
Trigger: 19 normali + 4 differiti (CONSTRAINT TRIGGER) = 23.

---

## 5. Le 10 viste → query PHP

Le viste non sono nello schema (D2). Le stesse query staranno nelle classi PHP.

| Vista originale | Cosa calcola | Destinazione PHP |
|---|---|---|
| `materiale_v` | Etichetta articolo; giacenza (carichi − scarichi); in giro (somma su attività e progetti); disponibilità = giacenza − in giro. | `Magazzino::articoli()` |
| `magazzinieri_v` | Magazziniere con nome e stato del socio. | `Magazzinieri::elenco()` |
| `attivita_v` | Attività con etichetta "AAAA/MM/GG tipo luogo" e nome del compilatore. | `Attivita::elenco()` |
| `progetti_v` | Come sopra per i progetti. | `Progetti::elenco()` |
| `attivita_unificate` | Attività e uscite di progetto in un solo elenco. | `Rendiconto::attivitaUnificate()` |
| `partecipazioni` | Una riga per partecipante per attività o uscita. | `Rendiconto::partecipazioni()`, ora una JOIN su `partecipanti` |
| `pianificazione_v` | Pianificazione con compilatore, progetto e numero di articoli. | `Pianificazione::elenco()` |
| `pianificazione_materiale_v` | Per ogni articolo pianificato: necessario, già sul posto nel progetto, da portare, disponibile. | `Pianificazione::materiale()` |
| `materiale_in_loco_progetto_v` | Saldo in giro per progetto e articolo. | `Movimentazione::inLocoProgetto()` |
| `trasferimenti_unificati` | Tutte le righe di movimento, di attività e progetti, con la destinazione. | `Movimentazione::righeUnificate()` |

L'etichetta articolo di `materiale_v` aggiunge un dettaglio secondo le prime
3 lettere della tipologia: CRD/CDN/FTT la lunghezza (senza zeri finali),
NCR il tipo di ancoraggio, MSC forma e "con/senza ghiera".

---

## 6. Importare un'installazione Supabase esistente

Fatta nella 0.7.0 (§13). Fonte: il file `backup_….json` scaricato dalla
pagina Configurazione dell'originale (il JSON di `crea_backup()`). Passi:

1. Tabelle con struttura uguale: copia diretta, gli UUID restano.
2. Array dei partecipanti → righe di `partecipanti`, con `posizione` presa
   dall'ordine nell'array.
3. ~~`profili_utenti` → `utenti`~~ — **cambiato**: come
   `ripristino_da_backup.sql` dell'originale, l'importazione non tocca le
   utenze (le password di Supabase non sono esportabili comunque). Gli
   account si creano dalla pagina Utenze; quelli già presenti restano
   collegati al loro socio.
4. Verifica con conteggi tabella per tabella (anteprima) e con R-GIRO-1/2 su
   tutte le destinazioni (avvisi dopo l'importazione).

---

## 7. Punti aperti (da decidere, non cambiati)

1. ~~Attività, progetti e uscite: chiunque è collegato può modificare ed
   eliminare le schede di tutti~~ (policy 1–5, `USING (true)`). **Deciso
   nella 0.23.0**: solo chi le ha compilate e gli admin, con un interruttore
   (R-REL-1, §29). La pianificazione resta di tutti.
2. **I loghi sono pubblici** anche senza login (servono alla pagina di
   accesso). Si mantiene.
3. **`soci` leggibile a tutti gli utenti** anche quando la pagina Soci è
   nascosta (nota ¹ in §3). Si mantiene.

---

## 8. Accesso, utenze e permessi (0.2.0)

Classi: `Auth` (sessione, accesso, cambio password, gettone anti-CSRF),
`Freno` (tentativi falliti), `Password`, `Permessi` (F-01…F-04), `Utenti`
(F-27, F-28). Pagine: `login`, `esci`, `cambia-password`, `home`, `utenze`.
Installazione dal browser: `installa.php`. Prove: `prove/prova-accesso.php`,
70 verifiche via HTTP.

**Come funziona la sessione.** In sessione stanno solo l'id dell'utente e
un'impronta (HMAC) del suo hash di password. Ruolo e socio collegato si
rileggono dal database a ogni richiesta. Quindi:

- un'utenza revocata è fuori alla richiesta successiva;
- una promozione ad admin vale subito, senza rientrare;
- una password cambiata o reimpostata fa decadere tutte le altre sessioni
  aperte con la password vecchia.

**I permessi si controllano nel punto di scrittura.** Ogni metodo di `Utenti`
chiama `Permessi::esigiAdmin()` da sé: la pagina che mostra i pulsanti non è
l'unica strada per arrivare al dato. Le prove lo verificano con una POST
diretta di un utente non admin.

### Differenze dall'originale, dichiarate

Equivalenti nella sostanza, ma da sapere:

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Accesso | Supabase Auth | `password_hash()` + sessioni PHP | D6 |
| Tentativi falliti | li frena Supabase | 5 per email e 30 per IP in 15 minuti (`Freno`) | senza, la password si indovina per forza bruta |
| Gestione utenze | nella scheda del socio | pagina `p=utenze` | la pagina Soci non esiste ancora; i metodi sono gli stessi |
| Primo admin | utente creato a mano su Supabase + `002_primo_admin.sql` | `installa.php` | nessuna console SQL necessaria |
| Password oltre 72 byte | accettata | rifiutata | bcrypt ignora tutto dopo il 72° byte |

### Aggiunte rispetto all'originale

Vanno oltre D8 ("nessuna aggiunta"). Le ho tenute perché chiudono buchi di
sicurezza o di blocco, non cambiano chi può fare cosa:

1. **Un admin non può revocare la propria utenza.** Nell'originale poteva, e
   l'ultimo admin che lo facesse lasciava il gruppo senza nessuno capace di
   creare utenze.
2. **Il cambio facoltativo della password chiede quella attuale.** Il cambio
   obbligatorio dopo una temporanea no, come prima.
3. **La reimpostazione da parte dell'admin toglie anche il blocco** dei
   tentativi falliti su quell'email.
4. **Uscire richiede una POST con gettone**, non un collegamento: un'uscita
   via GET si potrebbe provocare da un'immagine su un altro sito.

### Limiti noti

- Le utenze **non collegate a un socio** (per esempio il primo admin prima
  di collegarsi) si vedono nella pagina Utenze ma non si possono
  reimpostare né revocare da lì: i metodi lavorano per socio, come la Edge
  Function originale.
- **Non provati in automatico:** la scadenza della sessione per inattività
  (vorrebbe un'attesa di minuti), il freno per IP (30 tentativi), e la
  parità dei tempi di risposta fra email esistente e inesistente.
  Quest'ultima è garantita dalla costruzione (si esegue sempre un
  `password_verify()` su un hash bcrypt vero), ma non è misurata.

---

## 9. Soci e periodi di attività (0.3.0)

Classe `Soci`; pagine `soci` (elenco), `soci-csv`, `socio` (scheda con
contatti, periodi, progetti e storico), `socio-modulo` (nuovo e modifica).
Prove: `prove/prova-soci.php`, 85 verifiche via HTTP.

Le regole che nell'originale erano trigger stanno in `Soci::salva()`,
`::segnaNonAttivo()`, `::salvaPeriodo()` ed `::elimina()`, ciascuna con il
suo codice R-SOCI nel commento. Le scritture su più tabelle (socio,
periodi, magazziniere, dati riservati) sono in una sola transazione.

**Chi vede cosa** (policy 36, 40, 41 e F-05), tutto in `Soci::riservati()`:

| Chi guarda | Email e telefono | Data di nascita |
|---|---|---|
| admin, o il socio stesso | sì | sì |
| gli altri, con `contatti_soci_utenti` attivo | sì | no |
| gli altri, altrimenti | no | no |

Nell'elenco la ricerca su email e telefono c'è solo per gli admin: se ci
fosse per tutti, un utente potrebbe scoprire di chi è un numero cercandolo,
anche senza vederlo.

**Organizzatore e partecipante.** Nello storico della scheda, come
nell'originale, «organizzatore» è il campo di testo `organizzatore`
confrontato col nome del socio, senza maiuscole e spazi ai bordi:
`id_socio` di attività, uscite e progetti è il compilatore, non chi
organizza. «Partecipante» invece viene dalla tabella `partecipanti`.

### Aggiunte rispetto all'originale

1. **Un admin non può eliminare il socio collegato alla propria utenza.**
   Con la chiave esterna in SET NULL resterebbe un admin senza socio.
2. **Email e data di nascita si controllano.** L'originale salvava
   qualunque testo; qui un'email malformata o il 30 febbraio sono rifiutati.
3. **Il controllo dei periodi sovrapposti sta nel server.** Nell'originale
   lo faceva solo il componente React; ora vale anche per una POST diretta.
4. **Riattivare un socio che ha già un periodo aperto non dà errore.** Con
   dati incoerenti (per esempio importati) l'originale avrebbe urtato
   l'indice «un solo periodo aperto»; qui il periodo aperto resta com'è.
5. **La propria scheda si apre sempre**, anche quando la pagina Soci è
   nascosta agli utenti: è l'unico posto dove un socio corregge i propri
   contatti.
6. **L'avviso sul magazziniere** compare solo se il socio era davvero
   magazziniere, non a ogni salvataggio di un socio non attivo.

### Limiti noti

- La scheda non ha i pulsanti «precedente / successivo» dell'originale, né
  l'esportazione CSV dello storico di attività e uscite. L'elenco dei soci
  si esporta.
- Dopo un nuovo socio l'originale apriva una finestra per creargli
  l'utenza; qui c'è un messaggio e il pulsante «Crea utenza» nella scheda,
  che porta alla pagina Utenze.
- Lo storico e i progetti della scheda sono provati con righe inserite
  direttamente nel database: le pagine di attività e progetti non ci sono
  ancora.

---

## 10. Magazzino (0.4.0)

Classi `Magazzino` (articoli, carichi e scarichi), `Tipologie`,
`Magazzinieri`. Pagine `magazzino` (inventario), `articolo`,
`articolo-modulo`, `carico-scarico`, `movimento`, `tipologie`,
`magazzinieri`, più `magazzino-csv`, `carico-scarico-csv` e
`magazzino-stampa`. Prove: `prove/prova-magazzino.php`, 84 verifiche via
HTTP.

**Permessi nel punto di scrittura.** Ogni metodo che scrive chiama
`Permessi::esigi()` con la sua chiave: `tipi_articolo` per le tipologie,
`articoli` per creare, modificare ed eliminare articoli, `carico_scarico`
per i movimenti. I magazzinieri li gestisce solo l'admin (policy 35).
Leggere è per tutti gli utenti collegati, come nell'originale.

**materiale_v** è la costante `Magazzino::SQL_ARTICOLI`, usata da
inventario, scheda, modulo del movimento, CSV e stampa: non possono
mostrare numeri diversi. L'etichetta riproduce `concat` e `trim_scale` di
PostgreSQL: «60.00» diventa «60», «12.50» diventa «12.5».

**Codice automatico.** `Magazzino::codiceAutomatico()` è la regola di
`computeAutoCode` dell'originale. `assets/js/articolo.js` la ripete solo
per l'anteprima nel modulo; se il codice resta vuoto lo calcola il server.

### Differenze dall'originale, dichiarate

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Stampa giacenza | PDF generato nel browser (jsPDF) | pagina da stampare, A4 orizzontale; «Salva come PDF» del browser | nessuna libreria sul server; stesse colonne e stesso ordine |
| Pagina Tipologie | solo admin, anche se il permesso `tipi_articolo` è dato ad altri | aperta a chi ha il permesso | nell'originale il permesso dato a un non admin non aveva una pagina dove usarlo |
| Ordinamento dell'inventario | clic sull'intestazione, in memoria | clic sull'intestazione, nell'indirizzo | si conserva ricaricando e vale anche per il CSV |
| Scelta dell'articolo in un movimento | elenco con ricerca | menu a tendina con etichetta, codice e giacenza | niente JavaScript necessario |

### Aggiunte rispetto all'originale

1. **Lo scarico oltre la giacenza si segnala dopo il salvataggio**, con la
   giacenza che c'era: l'originale lo diceva mentre si scriveva. Il
   movimento si registra comunque, come prima.
2. **I campi che non c'entrano con la tipologia si azzerano** anche se
   arrivano nel POST (per esempio una lunghezza su un moschettone).
3. **Pezzi, data e articolo di un movimento si controllano nel server**:
   l'originale li controllava nel modulo React.

### Limiti noti

- **La movimentazione** (consegne e riconsegne su attività e progetti,
  R-GIRO-1/2, permesso `movimentazione`) è arrivata con la 0.6.0 (§12).
  Il numero «in giro» c'è già: è calcolato sui trasferimenti, provato con
  righe inserite direttamente nel database.
- **La scheda dell'articolo non ha ancora la sezione «Attività e progetti»**
  (dove si trova in giro, chi l'ha preso), per lo stesso motivo.
- **«Rottamato» non si imposta da nessuna pagina**, come nell'originale:
  arriva dai dati importati. Si vede e si filtra.
- **Il logo del gruppo nella stampa** manca: i loghi arriveranno con la
  pagina Configurazione.

---

## 11. Configurazione e copie di sicurezza (0.5.0)

Classi `Configurazione` (scrittura aggiunta) e `Backup`. Pagine
`configurazione` (solo admin), `backup-scarica` (solo admin, file JSON) e
`logo` (senza accesso: serve il logo caricato). Prove:
`prove/prova-configurazione.php`, 56 verifiche via HTTP.

**Cosa c'è, come nell'originale:** livelli dei quattro permessi del
magazzino; nome e quattro colori; logo dell'app e logo delle stampe (PNG,
massimo 2 MB, la stampa usa il logo dell'app se manca il suo); i due
interruttori della visibilità dei soci; copie di sicurezza (crea e scarica,
elenco delle ultime 10, scarica, elimina, avviso dopo 30 giorni). Ogni
metodo che scrive chiama `Permessi::esigiAdmin()`.

**Loghi su disco (D7).** In `dati/loghi/`, con un nome scelto dal server
(`logo-schermo-AAAAMMGGhhmmss-xxxxxxxx.png`). Alla prima scrittura nasce
`dati/.htaccess` con `Require all denied`: i file non si aprono
dall'indirizzo, li serve la pagina `logo`, che ricontrolla il nome letto dal
database prima di usarlo in un percorso. Il tipo si controlla sul contenuto
(firma PNG e `getimagesize`), non sul nome o sul tipo dichiarato. Sostituire
o rimuovere un logo cancella il file vecchio. Senza logo si usa
`assets/img/icona.png`, l'icona dell'originale.

**Formato delle copie.** Il file scaricato è quello dell'originale
(`formato: gestionale-speleo-backup`, `versione_app`, `creato_il`,
`tabelle`), così la futura importazione legge le copie di tutti e due.

### Differenze dall'originale, dichiarate

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Nome dell'app e sottotitolo | non modificabili dalla pagina | modificabili insieme al nome del gruppo | sono nella barra del menu, e l'installazione mette il nome del gruppo nel nome dell'app: senza modulo resterebbero fissi |
| Contenuto della copia | tutte le tabelle | tutte tranne `tentativi_accesso`, e `utenti` senza `password_hash` | una copia scaricata finisce su un computer: non deve portarsi dietro le password, nemmeno cifrate. I tentativi di accesso sono un registro tecnico |
| Colori | selettore più casella di testo #RRGGBB | solo il selettore del browser | dà sempre un valore valido senza JavaScript; il server controlla comunque il formato |
| Testo del permesso «tipi di articolo» | «il pannello resta visibile solo agli admin» | «dalla pagina Tipologie» | in GIC-PHP la pagina segue il permesso (§10) |

### Limiti noti

- ~~L'avvio guidato non c'è ancora~~: fatto nella 0.8.0 (§14).
- **Il ripristino di una copia** si fa con l'importazione (0.7.0, §13).
- **Su server diversi da Apache** (nginx) `dati/.htaccess` non vale: va
  negato l'accesso a `dati/` nella configurazione del server. Lo dice il
  README.

## 12. Attività, progetti, uscite e movimentazione (0.6.0)

Classi `Partecipanti`, `Attivita`, `Progetti` (con le uscite),
`Movimentazione`, più `Campi` (controlli comuni ai campi delle schede) e
`Viste` (pezzi di pagina condivisi). Pagine `attivita`, `attivita-scheda`,
`attivita-modulo`, `attivita-csv`, `progetti`, `progetto` (schede Dati,
Uscite, Materiale), `progetto-modulo`, `progetti-csv` (anche le uscite di un
progetto), `uscita` (scheda e modulo), `trasferimento`, `riga-materiale`,
`materiale-csv`. La scheda dell'articolo ha la sezione «Attività e
progetti»; la scheda del socio porta a progetti, attività e uscite. Prove:
`prove/prova-attivita-progetti.php`, 73 verifiche via HTTP.

**Cosa c'è, come nell'originale.** Elenchi con ricerca e filtri (anno,
tipo; per i progetti anche lo stato, di serie gli aperti), dalla scheda più
recente; CSV con le colonne dell'originale; Clona (attività: data di oggi,
link vuoto; progetti: « (copia)», inizio oggi, aperto); frecce precedente /
successiva in ordine cronologico; link ad allegati con `https://` aggiunto se
manca; tipi proposti ma testo libero; compilatore fisso (R-COMP-1). Ogni
utente collegato crea, modifica ed elimina attività, progetti e uscite
(policy 1, 4, 5); la movimentazione richiede il permesso `movimentazione`
(di serie admin e magazzinieri).

**Uscite (R-USC-1/2).** Erano regole della pagina React; qui stanno nella
classe, dentro la transazione del salvataggio. Una nuova uscita parte con
organizzatore e partecipanti del progetto. Chi partecipa a un'uscita entra
nel progetto, e la pagina dice chi è stato aggiunto. Chi viene tolto da
un'uscita, o perde l'uscita eliminata, e non è in nessun'altra uscita del
progetto viene *proposto* per la rimozione dal progetto: la conferma si dà
nella pagina del progetto, con una casella per persona.

**Movimentazione.** Un trasferimento è la coppia socio che preleva +
magazziniere (di serie quello dell'utente); dopo averlo creato si apre la
prima consegna. Regole controllate nel server, non solo nel modulo:

| Regola | Cosa |
|---|---|
| R-MOV-1 | Si consegna al massimo la disponibilità, e non un articolo rottamato. In modifica i pezzi della riga stessa tornano disponibili. |
| R-MOV-2 | Si riconsegna al massimo quanto quel socio ha ancora in giro in quella destinazione (sommato su tutti i suoi trasferimenti) e non oltre l'in giro della destinazione. La riga va nel trasferimento (socio, magazziniere che riceve), creato se manca. |
| R-GIRO-1/2 | Dopo ogni scrittura nessun articolo della destinazione resta con saldo negativo: così una consegna già riconsegnata non si elimina né si riduce, e un trasferimento non si elimina se le sue consegne coprono riconsegne di altri. |

Ogni operazione blocca la scheda di destinazione (`SELECT … FOR UPDATE`)
per tutta la transazione: due movimenti contemporanei sulla stessa attività
si mettono in fila e il controllo dei saldi vede i dati giusti.

**Trasforma in uscita (R-TRAS-1).** Come la funzione SQL dell'originale:
progetto nuovo (titolo obbligatorio, proposto dal luogo; tipo; inizio = data
dell'attività; compilatore e referente dell'attività) o esistente (i
partecipanti si aggiungono); l'uscita prende tutti i campi e il compilatore
dell'attività; i trasferimenti passano al progetto con le loro righe;
l'attività si elimina; alla fine si apre il progetto.

### Differenze dall'originale, dichiarate

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Scelta dei partecipanti | menu con ricerca (JavaScript) | caselle per i soci attivi (più quelli già scelti, segnati «non attivo») e un campo «ospiti, uno per riga» | funziona senza JavaScript; R-PART-2 trasforma comunque in socio un ospite scritto col nome di un socio |
| Organizzatore e referente | menu dei soci o testo libero | campo di testo con i soci attivi proposti | stesso risultato (è testo libero anche nell'originale) senza script |
| Scelta del progetto in «Trasforma» | filtro Aperti / Chiusi / Tutti | un elenco con i gruppi «Aperti» e «Chiusi» | stessa scelta in un solo controllo |
| Elenco dei partecipanti nelle schede | separati da virgola | separati da punto e virgola, ospiti in corsivo con «(ospite)» | l'etichetta del socio è «Cognome, Nome»: con la virgola non si capisce dove finisce una persona |
| Proposta di rimozione (R-USC-2) | finestra di conferma | riquadro nella pagina del progetto | la pagina dell'uscita si chiude col salvataggio; la proposta viaggia in sessione |
| Elimina progetto con uscite o materiale | errore della chiave esterna, tradotto | controllo prima di eliminare, col numero di uscite e trasferimenti e il pulsante «Segna come chiuso» | messaggio più preciso |

### Limiti noti

- **Restano fuori** le scorciatoie del menu (pianificazione, rendiconto e
  «Materiale in giro» sono arrivati nella 0.7.0 e nella 0.9.0) e la procedura «Movimenta» lanciata
  dalla scheda dell'articolo.
- **Un trasferimento non cambia destinazione**: non c'è un modulo per
  spostarlo, quindi R-GIRO controlla sempre una sola attività o un solo
  progetto.
- **Ricerca**: come nell'originale non guarda i nomi dei partecipanti.

---

## 13. Rendiconto e importazione (0.7.0)

### Rendiconto (`index.php?p=rendiconto`, per tutti gli utenti)

Stessi conteggi dell'originale (`Rendiconto.tsx`), calcolati in
`app/lib/Rendiconto.php` sulle attività e le uscite di progetto dell'anno:

- **filtri**: anno, origine (attività / uscita di progetto), tipo, mesi,
  progetti; stanno nell'indirizzo, quindi una vista filtrata si può salvare
  o mandare;
- **riepilogo** in 8 numeri; «soci attivi nell'anno» viene dai periodi di
  attività, come nell'originale;
- **calendario** del mese con attività, uscite e pianificazioni
  «programmate»; clic su un giorno per l'elenco;
- **per mese, per tipo, per progetto**: ogni grafico ignora il proprio
  filtro (si vedono gli altri mesi mentre se ne sceglie uno), come
  nell'originale; clic su una barra per filtrare;
- **presenze** per partecipante (soci e ospiti) ed **elenco completo**;
- **materiale in giro** oggi, con il filtro Progetti e attività / Solo
  progetti / Solo attività;
- un **CSV** per ogni sezione, con le colonne e i nomi di file
  dell'originale; una **pagina di stampa** con tutti i filtri applicati.

### Importazione (`index.php?p=importa`, solo admin)

`app/lib/Importazione.php`. Accetta le copie dell'originale e quelle di
GIC-PHP (stesso formato `gestionale-speleo-backup`):

1. il file caricato si controlla e resta in attesa in `dati/importazioni/`
   (protetta da `.htaccess`; i file abbandonati si cancellano dopo un giorno);
2. l'anteprima mostra righe nel file e righe attuali per tabella, colonne e
   tabelle che non si importano, avvisi;
3. con la conferma esplicita si crea **prima una copia di sicurezza** dei
   dati attuali, poi in **una sola transazione** si svuotano e ricaricano le
   tabelle. Un errore qualsiasi annulla tutto, e il messaggio dice tabella e
   riga.

Conversioni: vero/falso → 1/0; date-ora con fuso → UTC; colonne calcolate
(etichette, giacenze, pezzi in giro) ricalcolate; array dei partecipanti →
righe, scartando i soci che nel file non ci sono (con avviso); schede
vecchie con i soli nomi → R-PART-2. Della configurazione si copiano nome,
colori validi, interruttori dei soci e livelli dei permessi validi.

### Differenze dall'originale, dichiarate

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Grafici | Recharts (JavaScript) | barre in CSS, col titolo che dice i numeri | niente librerie; si stampano |
| Clic su grafici e calendario | stato della pagina | link con i filtri nell'indirizzo | funziona senza JavaScript, si può salvare |
| Esporta PDF | jsPDF | pagina di stampa: «Stampa o salva in PDF» dal browser | niente librerie, stesso contenuto |
| Immagini PNG dei grafici | sì | no | richiederebbe una libreria; la stampa la sostituisce |
| «In carico a» nel materiale in giro | solo per i progetti | anche per le attività | il dato c'è |
| Importazione | solo con lo script SQL `ripristino_da_backup.sql` | pagina con anteprima e conferma | non serve l'accesso al database |
| Prima di importare | niente | copia di sicurezza automatica | si può tornare indietro |

### Limiti noti

- **Dimensione del file**: comanda `upload_max_filesize` di PHP (la pagina
  lo mostra); oltre 64 MB si rifiuta comunque.
- **Loghi e utenze** non viaggiano nelle copie: si rimettono a mano.
- Le tabelle del file che GIC-PHP non conosce restano fuori (le elenca
  l'anteprima).

---

## 14. Avvio guidato (0.8.0)

Riproduce `AvvioGuidato.tsx` con gli stessi dieci passi: benvenuto, nome e
colori, loghi, permessi del magazzino, tipologie, soci, collegamento del
proprio account a un socio (F-27, `Utenti::collegaMioAccount()`),
magazzinieri, utenze, fine.

- **Quando**: dopo l'accesso, se `configurazione_gruppo.avvio_completato`
  è 0, la pagina iniziale di un admin porta a `index.php?p=avvio`. Una sola
  volta per accesso: «Più tardi» lo rimanda al prossimo, «Concludi» lo
  segna come completato. Si riapre sempre da Configurazione.
- **Passi che si spuntano da soli**: nome del gruppo, logo per lo schermo,
  almeno una tipologia, un socio, un magazziniere, l'account collegato,
  più di un'utenza. I passi solo informativi si spuntano quando sono stati
  visti in questo accesso.
- **«Apri …»** porta alla pagina (o alla sezione di Configurazione) del
  passo e lascia in tutte le pagine il pulsante fisso «Torna all'avvio
  guidato · passo N».
- Lo stato della procedura (proposta, ridotta a pulsante, passi visti) sta
  nella sessione: `app/lib/Avvio.php`.

### Differenze dall'originale, dichiarate

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Presentazione | finestra sopra la pagina | pagina a sé, con i pallini dei passi come link | funziona senza JavaScript |
| Scelta del socio da collegare | tutti i soci | solo i soci senza utenza | gli altri sarebbero rifiutati comunque da F-27 |
| Passo «Utenze» | dalla scheda del socio | dalla pagina Utenze | in GIC-PHP le utenze si creano lì (§8) |
| Promemoria finali | pausa di Supabase, `integrita_dati.sql` | copie dell'hosting (i loghi in `dati/` non sono nelle copie dell'app) | su un hosting PHP i rischi sono altri |
| Benvenuto | — | segnala l'importazione da Gestionale Speleo su Supabase | chi arriva dall'originale parte da lì |

---

## 15. Pianificazione (0.9.0)

Riproduce `Pianificazione.tsx` e `esportaPianificazione.ts` in
`app/lib/Pianificazione.php` e nelle pagine `pianificazione*.php`.

- **Elenco** con ricerca (anche su partecipanti, catasto, progetto,
  materiale extra) e filtri per stato, tipo e priorità. Di serie «da fare»
  (programmate e da pianificare); «da registrare» sono le programmate con la
  data passata. Ordine dell'originale: prima le voci future dalla più vicina,
  poi quelle senza data per priorità e luogo, in fondo le passate.
- **Scheda** con «Apri in mappa» (gradi decimali e UTM, stessa conversione
  dell'originale), materiale con «serve / già sul posto / da portare» e i
  disponibili a magazzino; precedente e successiva nell'ordine dell'elenco
  filtrato. Azioni: Registra come…, Modifica, Stampa scheda, Annulla uscita /
  Riporta in programma, Elimina.
- **R-PIAN-1** in `Pianificazione::statoCoerente()`: senza data
  «programmata» diventa «da pianificare», con la data il contrario;
  un'annullata resta annullata. **R-COMP-1**: il compilatore è chi crea.
- **Materiale da magazzino**: solo un promemoria, non prenota niente.
  «Già sul posto» è il materiale in giro nel progetto collegato
  (`materiale_in_loco_progetto_v` dell'originale).
- **«Registra come…»**: attività, uscita del progetto collegato (R-USC-1)
  oppure uscita di un progetto nuovo o esistente (attività creata e subito
  trasformata, R-TRAS-1). Poi la voce si toglie. Nell'originale erano più
  chiamate separate, con il rischio di un'attività orfana o di una voce
  rimasta; qui è **una sola transazione** (per questo `Db::transazione()` è
  diventata annidabile).
- **CSV** con le colonne dell'originale; **programma di un periodo** (A4
  orizzontale) e **scheda** (A4 verticale, con le caselle per preparare il
  materiale) come pagine da stampare.

### Difetto trovato dalle prove

`Partecipanti::sqlNomi()` chiamava `p` la tabella dei partecipanti: una query
che chiamasse `p` anche la propria tabella confrontava la colonna con se
stessa, e ogni voce mostrava i partecipanti di tutte. Attività e progetti non
ne erano toccati (usano altri alias); ora gli alias sono `gic_nomi_p` e
`gic_nomi_s`, e la prova controlla che ogni voce mostri solo i suoi.

### Differenze dall'originale, dichiarate

| Cosa | Originale | GIC-PHP | Perché |
|---|---|---|---|
| Moduli | finestre sopra la pagina | pagine a sé | funziona senza JavaScript |
| Righe di materiale nel modulo | aggiunte una alla volta con «+» | righe già scelte (con «togli») e tre righe vuote; «Salva e aggiungi altro materiale» per averne altre | senza script |
| «Cancella la data» | pulsante che svuota le date | si svuotano i campi data | R-PIAN-1 rimette lo stato da sé |
| Registrazione | più chiamate separate | una transazione | niente attività orfane né voci rimaste |
| PDF del programma e della scheda | jsPDF | pagine «Stampa o salva in PDF» | niente librerie, stesso contenuto |
| Disponibili a magazzino nella scheda | no | sì, in rosso se non bastano | il dato c'è e serve a preparare l'uscita |
| Pianificate nel calendario del rendiconto | testo | link alla scheda | comodo |
| Scorciatoia «Nuova attività pianificata» dal menu | sì | no | le scorciatoie del menu restano fuori (§12) |

---

## 16. Contabilità dell'APS e ricevute (0.10.0)

Modulo **nuovo**: nell'originale non c'è. Lo ha chiesto Dario, con queste
scelte:

- rendiconto **per cassa, Modello D** del DM 5 marzo 2020 (enti con entrate
  sotto i 220.000 euro);
- ricevute per **quote associative, erogazioni liberali, corsi e altre
  attività**;
- numerazione **progressiva per anno**, un'unica serie, senza buchi;
- regime del bollo **scelto in Configurazione**: APS iscritta al RUNTS ed
  esente (art. 82, c. 5, D.Lgs. 117/2017) oppure bollo dovuto sopra la
  soglia (77,47 euro, modificabile), con marca o in modo virtuale.

Le voci del Modello D sono trascritte dallo schema pubblicato nella GU n. 102
del 18-4-2020 (Allegato 1, MOD. D), con le colonne dell'esercizio e di quello
precedente. Sono fisse per decreto: stanno in `Contabilita::VOCI`, non in una
tabella, e un movimento ne salva il codice (`E-A4`, `U-IMP`…). I costi e
proventi figurativi, facoltativi, non ci sono.

### Tabelle (`database/002_contabilita.sql`)

| Tabella | Contenuto |
|---|---|
| `contabilita_impostazioni` | una riga: dati dell'ente, regime e soglia del bollo, testo per le liberalità |
| `contabilita_conti` | cassa e conti in banca o in posta, con saldo iniziale e data |
| `contabilita_movimenti` | la prima nota: entrate, uscite e giroconti |
| `ricevute` | il registro, con dati dell'ente e bollo fissati all'emissione |

Lo script si può ripetere senza danni. `Schema::aggiorna()` lo esegue da sé,
alla prima richiesta, sulle installazioni che non hanno ancora la tabella
`ricevute`: chi aggiorna i file sull'hosting non deve fare altro.

### Regole

| Codice | Regola | Dove |
|---|---|---|
| R-CONT-1 | La voce è del tipo del movimento; il giroconto non ha voce e va fra due conti diversi. | `Contabilita::salvaMovimento()` e vincolo CHECK |
| R-CONT-2 | Niente movimenti prima della data del saldo iniziale del conto. | `salvaMovimento()`, `salvaConto()` |
| R-CONT-3 | Una cassa non va sotto zero, giorno per giorno (anche eliminando un movimento). | `Contabilita::verificaCassa()` |
| R-CONT-4 | Un movimento con una ricevuta valida non si elimina e non cambia data, importo, tipo. | `salvaMovimento()`, `eliminaMovimento()` |
| R-CONT-5 | Un conto con movimenti non si elimina: si segna come non più in uso. | `eliminaConto()` e chiave esterna |
| R-RIC-1 | Numero progressivo per anno solare, assegnato all'emissione. | `Ricevute::emetti()`, chiave unica (anno, numero) |
| R-RIC-2 | La numerazione segue le date; niente date future. | `emetti()` |
| R-RIC-3 | Una ricevuta non si modifica né si cancella: si annulla con un motivo e il numero resta. | `Ricevute::annulla()` |
| R-RIC-4 | Ogni ricevuta è legata a un'entrata; un'entrata ha al più una ricevuta valida. | `emetti()` |
| R-RIC-5 | Bollo e dati dell'ente si fissano all'emissione (una ristampa è identica). | colonne `bollo`, `testo_bollo`, `dati_ente` |

Una ricevuta nuova registra anche l'entrata nella prima nota, nella stessa
transazione; dalla scheda di un'entrata già registrata si emette la ricevuta
per quella. La voce si propone dal tipo: quota → A1, erogazione liberale → A4,
corso → A3 (socio) o A7 (non socio).

Il rendiconto controlla la **quadratura**: la variazione di cassa e banca
nell'anno dev'essere l'avanzo complessivo. Se non torna (di solito per il
saldo iniziale di un conto aperto nell'anno) lo dice sotto il prospetto.

### Accesso, copie, importazione

- (Superato dalla 0.24.0: vedi §30.) Tutto è riservato agli **amministratori**: un ruolo «tesoriere» richiederebbe
  di cambiare i ruoli delle utenze, e per ora non c'è.
- La copia di sicurezza comprende le quattro tabelle. L'importazione le
  sostituisce **solo se il file le contiene**: una copia dell'originale o di
  GIC-PHP prima della 0.10.0 lascia la contabilità com'è, e avvisa se dei
  movimenti perdono il legame con un socio sostituito (nomi e importi restano).

### Da far verificare a chi segue i conti

Le diciture stampate (esenzione dal bollo, testo per le erogazioni liberali)
sono modificabili in Configurazione e vanno controllate da chi segue la
contabilità dell'associazione: GIC-PHP le riporta, non dà consulenza fiscale.
Sulle erogazioni liberali in contanti il modulo ricorda che le agevolazioni
richiedono di norma un pagamento tracciabile.

## 17. Rimborsi spese ai soci e acquisto del materiale (0.11.0)

Non c'è nell'originale. Caso tipico: un socio compra una corda per il gruppo,
il gruppo gli rimborsa lo scontrino e la corda entra in magazzino. Prima si
faceva a mano, con un'uscita in prima nota e un carico in magazzino senza
legame tra loro.

### Flusso

1. **Nota spese.** La inserisce il socio (solo per sé: il socio è quello
   collegato alla sua utenza) oppure un admin (per qualunque socio). Ogni
   riga è una spesa: data, descrizione, importo, scontrino e, se è materiale
   che entra in magazzino, articolo e pezzi. L'articolo deve già esistere.
2. **Approvazione.** La nota del socio nasce «da approvare»; quella
   dell'admin nasce già approvata. L'admin può respingerla con un motivo: il
   socio la vede, la corregge e salvandola la ripresenta.
3. **Rimborso.** L'admin sceglie data, conto e mezzo di pagamento. In una
   sola transazione nascono un'uscita della prima nota per ogni voce del
   Modello D (legata al socio) e un carico di magazzino per ogni spesa con un
   articolo; la nota diventa «rimborsata».
4. **Annullamento** (per un rimborso registrato per errore): toglie uscite e
   carichi e riporta la nota a «da rimborsare». Si ferma se il materiale è
   già stato scaricato o se la cassa andrebbe sotto zero.

### Tabelle (`database/003_rimborsi.sql`)

- `note_spese`: socio (con il nome copiato, per non perderlo), data, stato,
  chi l'ha inserita e approvata, motivo del rifiuto, data, conto e mezzo del
  rimborso.
- `note_spese_righe`: le spese, con voce (A1 se non la cambia l'admin),
  articolo e pezzi, e dopo il rimborso il carico e l'uscita nati da ognuna.
- `materiale` prende `anno_acquisto` e `id_movimento_acquisto` (l'uscita che
  ha pagato l'articolo; se l'uscita si elimina il legame si svuota).

### Regole

| Codice | Regola |
| --- | --- |
| R-RIMB-1 | Una nota ha almeno una spesa; ogni spesa ha data non futura, descrizione e importo positivo; con l'articolo servono i pezzi. |
| R-RIMB-2 | Il socio inserisce solo note sue, le corregge o elimina finché sono da approvare o respinte; correggere una respinta la ripresenta. Non sceglie la voce del rendiconto. |
| R-RIMB-3 | Una nota inserita da un admin è già approvata. |
| R-RIMB-4 | Si respinge solo con un motivo. |
| R-RIMB-5 | Si rimborsa solo una nota approvata, non prima dell'ultima spesa; vale la regola della cassa (R-CONT-3). |
| R-RIMB-6 | Una nota rimborsata non si modifica né si elimina. Le sue uscite non si eliminano e non cambiano data, importo, tipo o conto dalla prima nota (voce e descrizione sì); i suoi carichi non si toccano dal magazzino. |
| R-RIMB-8 | Una nota da approvare si può approvare e rimborsare insieme. Se il rimborso non si può registrare (cassa, date, limiti) la nota resta da approvare. Dalla 0.30.0. |

Inoltre: un socio con note spese non si elimina (si segna non attivo); un
articolo usato in una nota spese non si elimina.

### Anno e spesa d'acquisto

L'anno di acquisto, facoltativo, va da quello di fabbricazione all'anno in
corso; lo vede e lo cambia chi gestisce gli articoli. La spesa d'acquisto è
un'uscita della prima nota: la scelgono e la vedono solo gli admin, perché la
contabilità è loro; chi modifica l'articolo senza essere admin la lascia
com'è. Il rimborso li compila da sé se l'articolo non li ha già (l'anno è
quello della spesa). Se più spese della stessa nota hanno la stessa voce,
l'uscita è una sola e l'articolo rimanda a quella: il costo del singolo
articolo si legge nella riga della nota spese, che la scheda dell'articolo
elenca.

### Accesso, copie, importazione

- La voce «Rimborsi» compare agli admin e a chi ha un socio collegato
  all'utenza; gli altri non possono presentare note.
- Le due tabelle fanno parte del gruppo della contabilità: l'importazione le
  sostituisce insieme a essa, solo se il file la contiene. Il materiale
  arriva prima delle uscite, quindi il legame alla spesa d'acquisto si
  rimette dopo, se l'uscita c'è.

### Lasciato fuori, di proposito

- Le **autocertificazioni** dei volontari senza scontrino (art. 17 del CTS):
  hanno limiti e una delibera a monte, si valuteranno a parte.
- Il **costo** nel magazzino come colonna a sé: resta nella riga della nota
  spese o nell'uscita collegata.

## 18. Rimborsi ai volontari su autocertificazione (0.12.0)

L'art. 17 del D.Lgs. 117/2017 (Codice del Terzo settore) vieta i rimborsi
forfettari ai volontari (comma 3) ma, al comma 4, ammette il rimborso su
autocertificazione resa ai sensi dell'art. 46 del DPR 445/2000, se le spese
non superano **10 € al giorno e 150 € al mese** e l'organo sociale competente
**delibera** le tipologie di spesa e le attività di volontariato per cui è
ammesso. Il comma 4 non vale per la donazione di sangue e di organi, che qui
non interessa.

### Configurazione

Sezione «Rimborsi ai volontari senza scontrino»: interruttore, estremi della
delibera, tipologie ammesse (una per riga), limiti al giorno e al mese. I
limiti predefiniti sono quelli di legge e si possono solo abbassare (anche il
database lo impedisce). Senza delibera o senza tipologie l'interruttore non
si accende.

### Regola R-RIMB-7

- Una spesa è autocertificata quando ha una tipologia: deve essere tra quelle
  ammesse in quel momento, non ha scontrino e non può essere materiale di
  magazzino (che va documentato).
- Per ogni socio, nei giorni e nei mesi delle spese della nota, le spese
  autocertificate di tutte le sue note **non respinte** (rimborsate comprese)
  restano nei limiti. Il controllo si fa al salvataggio, all'approvazione e
  al rimborso: se i limiti scendono nel frattempo, la nota si ferma. Le note
  già chiuse in giorni e mesi diversi non bloccano le nuove.
- La tipologia si copia nella spesa: togliere una tipologia dalla delibera non
  cambia le note già presentate (in modifica resta proponibile).

### Stampa

La nota spese aggiunge la dichiarazione sostitutiva di certificazione, con le
spese autocertificate, il totale e la delibera, sopra la firma del socio.

### Schema (`database/004_autocertificazioni.sql`)

Colonne in `contabilita_impostazioni` (autocert_*) e in `note_spese_righe`
(`autocertificata`, `tipologia`). Lo script aggiunge solo colonne: Schema lo
riconosce dal segno `note_spese_righe.autocertificata` (manca la colonna →
errore 42S22 → si esegue).

### Da far verificare a chi segue i conti

Il testo della dichiarazione e la voce del Modello D in cui registrare questi
rimborsi (l'admin la sceglie spesa per spesa) vanno confermati da chi tiene la
contabilità. Non si controlla che il socio sia iscritto al registro dei
volontari (art. 17, comma 1): GIC-PHP non tiene quel registro.

## 19. Organi sociali, assemblee e riunioni (0.13.0)

Modulo nuovo, non c'è nell'originale. Richiesta di Dario: registrare le
cariche sociali, vedere il direttivo in carica, gestire assemblee e riunioni
del direttivo. Scelte: organi e ruoli configurabili; convocazione, presenze
con deleghe e numero legale, verbale con delibere, elezioni; tutti i soci
leggono, gli admin scrivono. L'invio delle convocazioni per email è della
0.14.0.

### Organi, ruoli, cariche (`Organi`)

Si parte da Consiglio direttivo (Presidente, Vicepresidente, Segretario,
Tesoriere, Consigliere), Organo di controllo e Collegio dei probiviri; l'admin
li adatta allo statuto. Una carica è socio + ruolo + periodo (dal, al; al
vuoto = in carica), col nome del socio copiato come per le note spese.

| Regola | Cosa | Dove |
| --- | --- | --- |
| R-ORG-1 | Un ruolo «a persona unica» non ha periodi sovrapposti | `Organi::controllaSovrapposizioni` |
| R-ORG-2 | Un socio non ha due cariche insieme nello stesso organo | idem |
| R-ORG-3 | Organo o ruolo con cariche o riunioni non si elimina (l'organo si disattiva) | `eliminaOrgano`, `eliminaRuolo`, FK senza azione |
| R-ORG-4 | L'elezione apre le cariche dal giorno della riunione; col rinnovo chiude le uscenti il giorno prima, tutto in una transazione | `registraElezione` |

### Riunioni (`Riunioni`)

Due tipi: assemblea dei soci (ordinaria o straordinaria) e riunione di un
organo. Ogni tipo ha il suo **libro** (`A`, oppure `O` + id dell'organo), con
numerazione per anno di verbali e delibere.

| Regola | Cosa |
| --- | --- |
| R-RIU-1 | Convocazione con data, ora, luogo e almeno un punto; la seconda convocazione viene dopo la prima (anche CHECK) |
| R-RIU-2 | Aventi diritto: soci attivi (con la ricevuta della quota dell'anno, se richiesto) o componenti in carica alla data. Delega solo a un presente, al più `deleghe_massime` per socio; niente deleghe negli organi |
| R-RIU-3 | I voti di una delibera non superano i votanti (presenti + deleghe) |
| R-RIU-4 | Si chiude una riunione iniziata, con convocazione in cui si è tenuta, presidente, segretario, verbale di ogni punto e numero legale |
| R-RIU-5 | Alla chiusura: numero successivo del libro per l'anno, nell'ordine delle date, e numeri alle delibere; il numero degli aventi diritto si fissa. Si riapre solo l'ultimo verbale; chiuso non si modifica né si elimina |
| R-RIU-6 | I soci leggono convocazioni e verbali chiusi; bozze e scrittura agli admin |

**Numero legale.** Regole in `organi_impostazioni`, una per assemblea
ordinaria e straordinaria in prima e seconda convocazione, e una per gli
organi: metà, maggioranza, due terzi, tre quarti, qualunque numero. I valori
iniziali seguono l'art. 21 c.c. (metà in prima, qualunque numero in seconda,
tre quarti per le modifiche statutarie) e l'art. 24 CTS per le deleghe (3).
Il numero legale si conta su presenti più deleghe. Le maggioranze per
approvare non si calcolano: l'esito lo scrive chi verbalizza, con i voti.

**Ordine del giorno.** Una riga per punto; correggendo la convocazione un
punto con lo stesso titolo tiene verbale e delibere.

**Concorrenza.** La chiusura blocca le riunioni del libro e dell'anno
(`FOR UPDATE`) e c'è il vincolo UNIQUE (libro, anno, numero) su riunioni e
delibere.

### Schema (`database/005_organi.sql`)

`organi_impostazioni`, `organi`, `organi_ruoli`, `riunioni`,
`riunioni_punti`, `delibere`, `presenze`, `cariche`: 37 tabelle in tutto.
Punti, delibere e presenze cadono con la riunione; le cariche restano senza il
legame. I soci si legano con ON DELETE SET NULL, ma `Soci::elimina` blocca un
socio con cariche o presenze.

### Importazione

Gruppo `ORGANI`, sostituito solo se il file contiene `organi`, `riunioni` e
`cariche`. Altrimenti restano, e se i soci vengono sostituiti si dice quante
cariche e presenze perdono il legame.

### Da far verificare

Le regole del numero legale e delle deleghe vanno allineate allo statuto
dell'associazione. Il testo dell'avviso di convocazione e del verbale è un
modello generico.

## 20. Convocazioni per email (0.14.0)

Seconda parte della richiesta del §19: Dario ha scelto l'invio da GIC-PHP
con un server SMTP configurabile, non solo la stampa.

### Come si invia (`Posta`)

Tre modi: spento (predefinito), `mail()` di PHP (la posta dell'hosting
condiviso, senza credenziali), SMTP. Il client SMTP è scritto a mano, senza
librerie: `stream_socket_client`, EHLO, STARTTLS
(`stream_socket_enable_crypto`) oppure SSL diretto, AUTH LOGIN, una
connessione per tutta la serie di messaggi, RSET dopo un destinatario
rifiutato. I certificati si verificano. Messaggi di solo testo, UTF-8, corpo
in base64 (così nessuna riga comincia con un punto).

| Regola | Cosa |
| --- | --- |
| R-MAIL-1 | Password SMTP cifrata AES-256-GCM con una chiave tratta da `sicurezza.segreto` di `config.php`; il modulo non la rimostra (vuoto = tienila); la colonna è esclusa dalle copie di sicurezza. Se il segreto cambia la password va riscritta |
| R-MAIL-2 | Indirizzi controllati (`FILTER_VALIDATE_EMAIL`, niente `<>,;` né a capo); nomi e oggetti su una riga e codificati per intero (RFC 2047) se hanno caratteri non ASCII o speciali |
| R-MAIL-3 | Ogni messaggio va nel registro `email_invii` con l'esito; un destinatario rifiutato non ferma gli altri; se la connessione cade si riapre |
| R-RIU-7 | La convocazione parte per una riunione convocata (non annullata, verbale non chiuso) agli aventi diritto con l'indirizzo in `soci_riservati`; di norma solo a chi non l'ha ancora ricevuta, «di nuovo a tutti» a richiesta |

L'avviso ha lo stesso contenuto della stampa (§19) e, se in Configurazione
c'è l'indirizzo di GIC-PHP, il collegamento alla scheda della riunione.
L'indirizzo è un'impostazione e non si ricava dalla richiesta, così
l'intestazione Host di chi invia non finisce nelle email.

### Schema (`database/006_email.sql`)

`email_impostazioni` (una riga) ed `email_invii`: 39 tabelle. Il registro
copia nome, indirizzo e oggetto; riunione e socio si legano con ON DELETE SET
NULL.

### Copie e importazione

`email_impostazioni` non si importa: la posta resta quella del server su cui
si ripristina (e la password non c'è nel file). `email_invii` segue il gruppo
`ORGANI`.

### Prove

`prove/finto-smtp.php` è un server SMTP in PHP che parla in chiaro, chiede
AUTH LOGIN, rifiuta i destinatari con «rifiuta» e salva i messaggi in file.
`prove/prova-email.php` lo avvia su una porta a caso e controlla messaggi,
intestazioni e registro. STARTTLS e SSL non sono provati in automatico:
vanno provati con il server vero dell'associazione, con «Invia una email di
prova».

### Limiti

Niente coda: gli invii partono nella richiesta, adatto a qualche centinaio
di soci. Molti hosting condivisi limitano i messaggi l'ora.

## 21. Anagrafica e tesseramenti (0.15.0)

Richiesta di Dario: l'anagrafica dei soci era scarna. Si aggiungono codice
socio, nascita, residenza, codice fiscale, foto e il registro delle
iscrizioni annuali a SSI, CAI o altri enti. Non c'è nell'originale.

### Schema (`database/007_anagrafica.sql`)

- `soci.codice_socio` VARCHAR(20), UNIQUE: è un'informazione pubblica come
  il nome.
- `soci_riservati`: `sesso`, `luogo_nascita`, `provincia_nascita`,
  `codice_fiscale` (16 caratteri, o 11 cifre se provvisorio; UNIQUE),
  `cf_forzato`, `indirizzo`, `cap`, `comune`, `provincia`, `foto_file`.
- `enti` (SSI e CAI già presenti, altri si aggiungono) e `iscrizioni_enti`
  (socio, ente, anno, tessera, categoria, data di rinnovo, note; UNIQUE su
  socio+ente+anno; la riga cade con il socio). 41 tabelle.

### Regole

- **R-SOCI-7** codice fiscale: formato con le lettere di omocodia, carattere
  di controllo (mai forzabile), coerenza con cognome, nome, data di nascita e
  sesso (anno a due cifre, lettera del mese, giorno +40 per le donne). Se non
  torna lo accetta solo un admin con «Accetta comunque» (`cf_forzato = 1`);
  resta accettato finché il codice non cambia. Il codice provvisorio di 11
  cifre ha la sua cifra di controllo e richiede sempre la conferma. Il comune
  di nascita (codice catastale) non si controlla: servirebbe la tabella dei
  comuni. Provincia: due lettere, EE per l'estero; CAP di 5 cifre in Italia.
- **R-SOCI-8** foto: si controlla il contenuto (non l'estensione), si ruota
  secondo l'EXIF, si riduce a 600×800 e si riscrive in JPEG con GD: dal file
  nuovo spariscono i metadati. Nome casuale in `dati/foto`, servita da
  `foto-socio` solo all'admin e al socio stesso; la foto vecchia si cancella.
- **R-TESS-1…5** in `Tesseramenti`: un'iscrizione per socio, ente e anno;
  anno dal 1950 al prossimo, data di rinnovo fra l'inizio dell'anno prima e
  la fine dell'anno e non nel futuro; scrivono gli admin, il socio vede le
  proprie; un ente con iscrizioni si disattiva invece di eliminarsi e un ente
  non attivo non prende iscrizioni nuove; il rinnovo in blocco copia tessera
  e categoria dall'ultima iscrizione e salta chi ha già rinnovato.
- Visibilità: agli altri soci, anche con i contatti condivisi, solo email e
  telefono; mai nascita, residenza, codice fiscale, foto, iscrizioni.

### Copie e importazione

Enti e iscrizioni sono nel gruppo `TESSERAMENTI`: si sostituiscono solo se il
file li contiene. Altrimenti le iscrizioni si tengono da parte, si rimettono
ai soci che ci sono ancora e si dice quante si perdono. Le foto non sono nel
file JSON.

### Prove

`prove/prova-anagrafica.php`, 71 verifiche via HTTP: codice socio,
codice fiscale (controllo, omocodia, forzatura, provvisorio, unicità),
riservatezza, foto (riduzione, metadati tolti, accessi), tesseramenti,
copia e importazione.

## 22. Contabilità in lettura per i soci (0.16.0)

Richiesta di Dario: ogni socio deve poter vedere bilanci, prima nota e
inventario del magazzino, senza modificarli.

| Pagina | Admin | Socio |
| --- | --- | --- |
| Prima nota (`contabilita`) e CSV | tutto | lettura, nomi compresi; niente link al movimento |
| Rendiconto per cassa, stampa, CSV | sì | sì |
| Conti (`contabilita-conti`), movimento, nuova ricevuta | sì | no (403) |
| Ricevute (`ricevute`, `ricevuta`, `ricevuta-stampa`) | tutte | solo quelle con il proprio `id_socio` |
| CSV delle ricevute | sì | no (403) |
| Magazzino (articoli, giacenze) | sì | sì, già dalla 0.4.0 |

Le scritture erano già protette nei metodi (`Permessi::esigiAdmin` in
`Contabilita` e `Ricevute`): aprire le rotte non le apre. Il filtro delle
ricevute sta in `Ricevute::elenco` e `Ricevute::scheda`, quindi vale anche
per la stampa. Un'utenza non collegata a un socio non vede nessuna ricevuta.
Prove in `prove/prova-contabilita.php`, sezione 8.

## 23. Motivo degli scarichi e scadenza del materiale (0.17.0)

Domanda di Dario: si può dare a un articolo uno stato (disponibile, perso,
rotto, in uso, scaduto)? Un articolo vale per più pezzi (12 moschettoni: 8
disponibili, 3 in giro, 1 perso), quindi niente stato unico: «in uso» e
«disponibile» restano calcolati dai movimenti; perso e rotto diventano il
motivo dello scarico; scaduto si calcola.

### Schema (`database/008_magazzino.sql`)

- `tipologia_materiale.vita_anni` (1–50, NULL = nessun limite).
- `carico_scarico_magazzino.motivo_scarico` ENUM rotto, perso, scaduto,
  controllo, altro; `nota_scarico`; un CHECK vieta il motivo su un carico.

### Regole

- **R-MAG-4** (`Magazzino::registraMovimento`): uno scarico nuovo o
  modificato deve avere un motivo; «altro» vuole la nota; su un carico motivo
  e nota si azzerano.
- **R-MAG-5** (`SQL_ARTICOLI`): anno di scadenza = anno di fabbricazione (o
  di acquisto) + vita della tipologia. Scaduto se l'anno in corso lo supera;
  «in scadenza» se è l'anno di scadenza o quello prima. Non si segnano gli
  articoli rottamati né quelli senza anno o senza vita.

### Prove

`prove/prova-magazzino.php` sezioni 3b e 3c; `strumenti/prova_schema.php`.

## 24. Tesserino del socio (0.18.0)

Pagina `index.php?p=tesserino` (grezza, da stampare), classe `Tesserini`.

- **R-TESSERINO-1**: l'admin stampa il tesserino di chiunque, anche in blocco
  (`blocco=1`: soci attivi, oppure iscritti a un ente in un anno); il socio
  solo il proprio, perché sopra c'è la data di nascita. Altrimenti 403.
- **R-TESSERINO-2**: firma il presidente del primo organo in ordine (il
  direttivo) in carica oggi, se l'anno è quello in corso, o al 1° gennaio
  dell'anno scelto. Se non c'è, la firma resta vuota e la pagina lo dice.
- Le tessere degli enti sono quelle dell'anno del tesserino.
- Niente QR code: richiederebbe una libreria e una pagina pubblica di
  verifica; si valuterà a parte.

Prove: `prove/prova-anagrafica.php` sezione 5b.

## 25. Archivio documenti (0.19.0)

Richiesta di Dario: un archivio dove appoggiare i file, prima in locale e
con i file organizzati; Google Drive eventualmente dopo.

### Schema (`database/009_archivio.sql`)

- `archivio_cartelle`: codice (nome della cartella sul disco, minuscole e
  trattini, immutabile), nome, posizione, riservata.
- `documenti`: cartella, anno, titolo, descrizione, data, visibilità
  (`soci`/`admin`), collegamento libero `rif_tipo`/`rif_id` (socio, articolo,
  riunione: senza chiave esterna), percorso del file, nome originale, tipo,
  peso, impronta SHA-256, collegamento esterno, chi l'ha caricato e quando.
  Un CHECK vuole il file o il collegamento.

### Regole (`app/lib/Archivio.php`)

- **R-ARCH-1** il codice della cartella non cambia; una cartella con
  documenti non si elimina.
- **R-ARCH-2** l'admin vede tutto; il socio i documenti `soci` non legati a
  un socio e quelli legati a sé. Un documento legato a un socio è sempre
  `admin`.
- **R-ARCH-3** estensioni ammesse (elenco chiuso); firma del contenuto per
  PDF, immagini e formati ZIP; rifiutati PHP, HTML, SVG; niente doppioni
  (impronta). Il tipo con cui si serve viene dall'estensione; in linea solo
  PDF e immagini, con `nosniff` e CSP `sandbox`.
- **R-ARCH-4** il socio carica solo sulla propria scheda e modifica solo ciò
  che ha caricato lui.
- **R-ARCH-5** percorso `<cartella>/<anno>/<slug del titolo>-<8 esadecimali>.<est>`;
  il file segue la scheda quando cambiano cartella, anno o titolo; sostituito
  o eliminato, il vecchio si cancella e le cartelle vuote spariscono.
- **R-ARCH-6** socio, articolo o riunione con documenti non si eliminano.

### Copie di sicurezza

La copia JSON contiene le schede ma non i file; l'importazione non tocca
l'archivio (`NON_DATI`). I file si salvano con «Scarica tutto (ZIP)», che
riproduce le cartelle del server e aggiunge `indice.csv`.

### Prove

`prove/prova-archivio.php` (45 verifiche); `strumenti/prova_schema.php`.

## 26. Scuola di speleologia (0.20.0)

Richiesta di Dario: l'associazione ha una scuola; servono corsi, istruttori,
uscite e allievi. Decisioni: allievi soci o esterni (trasformabili in soci);
calendario e presenze, quote con ricevuta, requisiti, esito e attestato;
gestione di admin e direttore del corso; registro delle qualifiche con le
scadenze.

### Schema (`database/010_scuola.sql`)

- `scuola_qualifiche`: socio, ente, titolo, conseguita, scadenza.
- `corsi`: titolo, livello, ente, anno, date, sede, direttore (socio), quota,
  posti, frequenza minima %, stato, descrizione.
- `corsi_istruttori`: socio e ruolo (vicedirettore, istruttore, aiuto).
- `allievi`: anagrafica dell'esterno, genitore e telefono, `id_socio` quando
  diventa socio (UNIQUE).
- `corsi_iscritti`: allievo **o** socio (CHECK: esattamente uno; UNIQUE per
  corso), quota, date dei requisiti, ritiro, esito.
- `corsi_lezioni`: tipo, data, ora, argomento, luogo, attività collegata,
  `presenze_segnate`; `corsi_presenze` e `corsi_lezioni_istruttori`.
- `corsi_pagamenti`: ricevuta ↔ iscritto (la ricevuta tiene importo e
  annullamento).
- `documenti.rif_tipo` accetta anche `corso` e `allievo`.

### Regole (`app/lib/Scuola.php`)

- **R-SCU-1** admin tutto; il direttore gestisce il suo corso ma non nomina
  un altro direttore; gli istruttori del corso vedono gli iscritti e segnano
  le presenze; gli altri soci vedono corsi e calendario.
- **R-SCU-2** gli allievi esterni li vedono admin e direttori; gli
  istruttori solo quelli dei loro corsi.
- **R-SCU-3** il corso non finisce prima di cominciare; l'anno viene dalla
  data d'inizio; si elimina solo senza iscritti né documenti.
- **R-SCU-4** allievo: nome e cognome obbligatori, codice fiscale controllato
  e unico, email valida.
- **R-SCU-5** requisiti: mancano se non registrati; il certificato manca
  anche se scade prima della fine del corso; il consenso del genitore serve a
  chi ha meno di 18 anni all'inizio del corso.
- **R-SCU-6** iscrizione: non a corsi conclusi o annullati, nei posti, una
  sola volta; un allievo diventato socio si iscrive come socio. Le presenze
  accettano solo iscritti e staff del corso.
- **R-SCU-7** il pagamento è un'entrata in prima nota con ricevuta «corso»
  (voce E-A3 per i soci, E-A7 per gli esterni), solo admin; il pagato è la
  somma delle ricevute non annullate.
- **R-SCU-8** l'allievo diventa socio con il prossimo codice; la scheda
  dell'allievo resta.
- **R-SCU-9** socio con qualifiche, ruoli o iscrizioni: non si elimina.
- **R-SCU-10** qualifiche: solo admin; scadenza non prima del
  conseguimento; avviso a 90 giorni.
- **R-SCU-11** idoneo solo con i requisiti completi, salvo conferma; chi si
  ritira ha esito «ritirato»; l'attestato solo agli idonei.

### Archivio e importazione

Documenti di corso e allievo: li caricano admin e direttore, li vedono admin
e staff del corso (quelli dell'allievo sono sempre riservati). Nella copia
JSON ci sono le nove tabelle; importando un file senza la scuola, le righe
attuali si rimettono legate ai soci rimasti, e quelle che non trovano più
socio, attività o ricevuta si contano come perse.

### Prove

`prove/prova-scuola.php` (61 verifiche); `strumenti/prova_schema.php`.

## 27. Specchio dell'archivio su Google Drive (0.21.0)

Richiesta di Dario: appoggiare i file su Google Drive. Fra tre livelli
(copia con un pulsante, specchio a senso unico, sincronizzazione nei due
sensi) ha scelto lo specchio. Scelte: account Google del gruppo collegato
con OAuth; documenti riservati in una cartella radice a parte; invio subito,
con una coda di riserva, senza cron. La sincronizzazione nei due sensi è
scartata: conflitti, notifiche che vogliono un indirizzo pubblico, e il
permesso completo su Drive che per Google richiede una verifica di sicurezza.

### Schema (`database/011_drive.sql`)

- `drive_impostazioni` (una riga): client_id, segreto, refresh e access
  token cifrati (AES-256-GCM con il segreto di config.php), account, id delle
  due radici, ultimo giro della coda.
- `drive_cartelle`: radice + percorso («verbali/2026») → id su Drive.
- `drive_file`: documento → id su Drive, cartella, nome, impronta inviata.
- `drive_coda`: documento da allineare, tentativi, prossimo tentativo,
  errore, sessione di caricamento e byte già inviati.

Nessuna entra nelle copie di sicurezza né si importa.

### Regole (`app/lib/Drive.php`)

- **R-DRV-1** credenziali del progetto Google solo admin; l'ID client deve
  finire con `.apps.googleusercontent.com`; il segreto si cifra.
- **R-DRV-2** collegamento OAuth con `access_type=offline`, `prompt=consent`,
  scope `drive.file` e stato contro le richieste altrui; il ritorno passa da
  `drive-ritorno.php` (Google vuole un indirizzo fisso). Un account diverso
  dal precedente fa ripartire da zero.
- **R-DRV-3** salvataggio ed eliminazione di un documento lo mettono in coda
  (`Archivio::salva`, `Archivio::elimina`); la coda contiene il documento, non
  l'operazione: quando tocca a lui si guarda com'è adesso.
- **R-DRV-4** la coda si lavora dopo aver mandato la pagina (fino a 20 s
  dopo una modifica, 8 s alle altre pagine, una volta ogni 30 s), con un
  lucchetto MySQL; errori: attese di 1, 5, 30 minuti, poi 2 ore.
- **R-DRV-5** visibilità «admin» → Riservati, altrimenti Archivio; cartella
  argomento/anno; nome = titolo + estensione; contenuto ricaricato solo se
  cambia l'impronta; senza file (documento eliminato o solo collegamento) la
  copia va nel cestino.
- **R-DRV-6** caricamento «resumable» a pezzi (8 MB); sessione e byte inviati
  in coda; alla ripresa si chiede a Google a che punto è; dopo un 5xx la
  sessione resta, dopo un 404 si ricomincia.
- **R-DRV-7** prima di creare si cerca: cartelle con lo stesso nome e file
  con lo stesso nome e MD5 si riusano; file o cartelle spariti o nel cestino
  si ricreano.

### Limiti

L'hosting deve avere curl e poter uscire verso Google. Su Apache con
mod_php la pagina si chiude prima dell'invio con `Content-Length` e
`Connection: close`; con PHP-FPM con `fastcgi_finish_request`. Su Windows
può servire indicare i certificati (`drive.certificati` in config.php).

### Prove

`prove/prova-drive.php` (36 verifiche) contro `prove/finto-drive.php`, un
Drive finto avviato con il server di PHP; `strumenti/prova_schema.php`.

## 28. Backup completo (0.22.0)

Richiesta di Dario: «un qualcosa tipo Akeeba Backup che possa salvare tutto,
db compreso, in un unico file ed eventualmente ripristinarlo». Integrare
Akeeba è scartato: è un'estensione di Joomla e WordPress, e la versione
autonoma è un'applicazione intera con utenti suoi. Si fa dentro GIC, con le
stesse idee: un archivio unico e un ripristinatore autonomo (Kickstart).
Scelte di Dario: il pacchetto contiene password e segreti (ripristino
identico); la parola d'ordine è facoltativa, a ogni backup.

### Il pacchetto (`app/lib/Pacchetto.php`)

| Voce | Contenuto |
|---|---|
| `gic-pacchetto.json` | formato, versione, data, gruppo, cifrato, righe per tabella, file: mai cifrato |
| `config.json` | config.php senza `db` (c'è il segreto: decifra SMTP e Drive) |
| `database/<tabella>.json` | `{"colonne":[…],"righe":[[…],…]}`, tutte tranne `backup_dati` e `tentativi_accesso` |
| `dati/…` | archivio, loghi, foto; non `importazioni/` né `pacchetti/` |
| `codice/…` | l'applicativo, senza `config.php`, `dati/`, `.git` |

### Regole

- **R-PAC-1** solo admin; si crea in un file temporaneo e si manda a pezzi,
  fuori dal buffer della pagina.
- **R-PAC-2** parola facoltativa, almeno 10 caratteri e ripetuta; con la
  parola ogni voce tranne la descrizione è cifrata AES-256 (ZIP standard).
- **R-PAC-3** si apre solo un pacchetto di GIC, con la parola giusta, di una
  versione non più nuova dell'applicativo che lo riceve.
- **R-PAC-4** ripristino da Configurazione, con conferma esplicita: prima i
  file in una cartella a parte, poi una copia JSON dei dati attuali, poi il
  database, infine lo scambio delle cartelle di `dati/`. Se il segreto del
  pacchetto è diverso, si riscrive in config.php. Poi la sessione si chiude;
  se Drive è collegato si riallinea.
- **R-PAC-5** il database si carica in una transazione con i vincoli
  sospesi: si svuotano tutte le tabelle e si riempiono con le colonne
  presenti in entrambi, escluse le calcolate. Le tabelle venute dopo il
  pacchetto restano vuote.
- **R-PAC-6** l'estrazione rifiuta percorsi assoluti, `..` e `\`.
- **R-PAC-7** i pacchetti in `dati/pacchetti/` (via FTP) si ripristinano
  senza caricarli dal browser, e restano dove sono.

### ripristina.php (`strumenti/ripristina.php`)

Lo consegna Configurazione. Va caricato nella cartella del sito accanto al
pacchetto. Rifiuta se c'è già `config.php`; gettone in un cookie contro i
moduli di altri siti; controlla pacchetto, parola e database (che deve
essere vuoto) prima di scrivere un file. Poi estrae `codice/`, carica le
classi appena estratte, estrae `dati/`, crea lo schema, carica il database,
scrive `config.php` e cancella sé stesso e il pacchetto.

### Prove

`prove/prova-pacchetto.php` (45 verifiche): contenuto, cifratura,
ripristino caricato e via FTP, rifiuti, server nuovo con ripristina.php.

## 29. Chi può modificare, e la rottamazione (0.23.0)

Risolve il punto 1 del §7. Nell'originale (e qui fino alla 0.22) il
compilatore era registrato ma non limitava niente.

- **R-REL-1** (`Permessi::puoModificareRelazione()`): attività, progetti e
  uscite li modifica, elimina, trasforma o chiude chi li ha compilati
  (`id_socio`); le uscite anche chi ha compilato il progetto. Gli admin
  sempre. Senza compilatore: solo gli admin. Con
  `configurazione_gruppo.relazioni_solo_proprie = 0` tutti modificano tutto.
- Il controllo è nei metodi che scrivono (`Attivita`, `Progetti`), non solo
  nei pulsanti; i moduli di modifica rispondono 403.
- L'**organizzatore** non conta: è un testo libero, non un socio, e
  confrontare i nomi darebbe permessi a un omonimo.
- Registrare un'uscita in un progetto altrui ne aggiorna comunque i
  partecipanti (R-USC-1). La rimozione proposta da R-USC-2 vale solo per le
  persone proposte, che stanno in sessione.
- La pianificazione resta di tutti: è un programma comune. Registrare una
  voce come uscita di progetto non passa da R-REL-1.
- Il materiale consegnato segue il permesso «movimentazione», come prima.
- **R-MAG-6** (`Magazzino::rottama()`): rifiutata con pezzi in giro; la
  giacenza si scarica nella stessa transazione, con motivo (R-MAG-4), e
  serve quindi anche il permesso di carico e scarico. Un rottamato non si
  consegna né si carica; `rimettiInUso()` toglie il segno e non tocca gli
  scarichi.

Prove: `prova-attivita-progetti.php` (parte 8), `prova-magazzino.php` (parte 9).

## 30. Il tesoriere (0.24.0)

- **R-TES-1** (`Permessi::isContabile()`, `esigiContabile()`): gestisce la
  contabilità chi è admin, o chi oggi ha una carica il cui ruolo ha
  `organi_ruoli.contabilita = 1` (di serie «Tesoriere»), in un organo
  attivo, da socio attivo. Si controlla a ogni richiesta: non c'è un
  permesso da ricordarsi di togliere. Le cariche e la spunta le cambia solo
  l'admin, quindi nessuno se lo dà da sé. In `index.php` le pagine hanno
  l'accesso `contabile`.
- **R-TES-2** sulle note spese ha i poteri dell'admin, **anche sulle
  proprie** (scelta del gruppo): una nota inserita da lui nasce approvata.
  `approvata_da` e `inserita_da` dicono chi è stato.
- **R-TES-3** impostazioni delle ricevute in `contabilita-impostazioni`; il
  modulo (`app/view/impostazioni-ricevute.php`) è lo stesso della
  Configurazione. Le autocertificazioni, legate a una delibera, restano
  all'admin.
- **R-TES-4** `Magazzino::collegaSpesa()` cambia solo la spesa d'acquisto:
  per il resto dell'articolo serve il permesso «articoli».
- **R-TES-5** (`Scuola::soloConti()`): degli iscritti a un corso che non
  segue riceve nome, quota, pagamenti, genitore e codice fiscale (per la
  ricevuta). Il resto è tolto dai dati, non solo dalla pagina.
- Dopo il ripristino di una copia precedente alla 0.24 che contiene gli
  organi, la spunta «Contabilità» va rimessa a mano sul ruolo.

Prove: `prova-tesoriere.php` (36 verifiche).

## 31. Rifiniture su soci e consegne (0.25.0)

| Codice | Regola |
|---|---|
| R-MOV-3 | Dalla scheda dell'articolo si consegna in un passo solo. La consegna va nel trasferimento di quel socio con quel magazziniere nella destinazione scelta, creato se manca; poi vale R-MOV-1. Trasferimento e riga stanno nella stessa transazione: una consegna rifiutata non lascia un trasferimento vuoto. |

- **Chi**: serve il permesso «movimentazione», controllato nella classe. Il
  pulsante c'è solo se l'articolo non è rottamato e ha pezzi disponibili.
- **Articolo scaduto**: un avviso prima della consegna, non un divieto, come
  nel resto del magazzino. Dalla 0.25.1 anche nella consegna da attività e
  progetti: segnato nell'elenco, e avviso dopo la registrazione.
- **Destinazioni proposte**: i progetti aperti e le 100 attività più recenti
  (`Movimentazione::ATTIVITA_RECENTI`). È un limite dell'elenco, non un
  divieto: per le altre si passa dalla loro scheda, come prima.
- **Frecce nella scheda del socio**: scorrono i soci dello stesso stato, in
  ordine alfabetico, senza tenere conto dei filtri dell'elenco. Se la pagina
  dei soci è riservata agli admin, il socio che apre la propria scheda non
  le vede: mostrerebbero i nomi degli altri.
- **CSV del socio** (`socio-csv`): lo scarica chi può aprire la scheda. I
  filtri sono in `Soci::storico()`, la stessa funzione usata dalla pagina.

## 32. Consegna di più articoli (0.26.0)

| Codice | Regola |
|---|---|
| R-MOV-4 | Una consegna può comprendere più articoli per lo stesso socio, magazziniere e data. O si registrano tutti o nessuno; ogni articolo segue R-MOV-1, e l'errore dice quale non va. Senza almeno un articolo la consegna è rifiutata: non nascono più trasferimenti vuoti. |

- **Prima** si creava il trasferimento (socio e magazziniere) e poi si
  registrava un articolo per volta. Chi ripartiva da «Nuovo trasferimento»
  riscriveva il socio per ogni articolo e otteneva tanti trasferimenti dello
  stesso socio.
- **Lo schema non cambia**: il trasferimento era già la testata con le sue
  righe. `Movimentazione::consegnaMolti()` serve anche la consegna dalla
  scheda dell'articolo (R-MOV-3).
- **Magazzini grandi**: PHP scarta senza avvisare i campi oltre
  `max_input_vars`. Lo script non spedisce le caselle vuote, e l'ultimo campo
  del modulo fa da testimone: se manca, non si registra niente.
- La riconsegna restava un articolo per volta: vedi §33.

## 33. Riconsegna di più articoli (0.27.0)

| Codice | Regola |
|---|---|
| R-MOV-5 | Un socio riconsegna più articoli insieme, con la stessa data e lo stesso magazziniere che riceve. O si registrano tutti o nessuno; ogni articolo segue R-MOV-2, e l'errore dice quale non va. |

- **Che cosa si propone**: tutto quello che il socio ha in giro nella
  destinazione, sommato sui suoi trasferimenti, con i pezzi già compilati.
  Una casella vuota o a zero vuol dire «non riconsegnato»: resta in giro.
- **Dove**: accanto a «Consegna materiale», un pulsante per ogni socio con
  materiale in giro. Non dentro il riquadro del trasferimento, che con più
  soci è chiuso.
- **Magazziniere che riceve**: chi registra, se è magazziniere; altrimenti
  quello del trasferimento. Se è diverso da chi ha consegnato, le righe vanno
  in un trasferimento a parte, come già per R-MOV-2.
- **Messaggi**: `Auth::messaggio()` accetta la sezione che li mostra; quelli
  sul materiale vanno in «Materiale». Se la pagina non ha quella sezione
  compaiono in cima, come tutti gli altri.
- Una riga già registrata si corregge come prima, con «Modifica».

## 34. Dati associativi, quote, affiliazioni (0.28.0)

| Codice | Regola |
|---|---|
| R-QUO-1 | Ogni socio ha una tipologia, e la tipologia ha la quota annuale. Vuota = importo da stabilire; zero = quota non dovuta. |
| R-QUO-2 | La ricevuta di una quota dice a che anno si riferisce (`ricevute.anno_quota`), che può non essere quello del pagamento. |
| R-QUO-3 | Le quote si incassano in blocco, tutte o nessuna; ogni socio ha la sua entrata e la sua ricevuta. |
| R-QUO-4 | Una quota è pagata se c'è una ricevuta valida di quell'anno. Se la ricevuta è annullata ma l'entrata c'è ancora, non si incassa di nuovo: si rifà la ricevuta. |
| R-AFF-1 | Un'affiliazione è attiva, in corso (domanda presentata) o cessata. Solo quelle attive hanno una quota da pagare. |
| R-AFF-2 | Il pagamento di un anno è un'uscita della prima nota (voce U-A5), una per anno. Pagare una domanda in corso la rende attiva. |
| R-AFF-3 | Eliminata l'uscita, l'anno torna da pagare. Un'affiliazione con pagamenti non si elimina: si segna cessata. |
| R-MOV-6 | L'elenco del materiale di una voce pianificata passa all'attività o al progetto creato, meno quello che nel progetto c'è già. Ogni consegna lo scala; il resto si può scartare. |

- **Affiliazioni e tesseramenti sono cose diverse**: `affiliazioni` riguarda
  l'associazione, `enti` e `iscrizioni_enti` le tessere dei singoli soci.
- **Nessun registro doppio**: chi ha pagato si ricava dalle ricevute, e
  importo e data di un'affiliazione dalla prima nota.
- **Importi cambiati**: una quota nuova vale per chi deve ancora pagare; le
  ricevute già emesse restano com'erano. L'importo si può correggere socio per
  socio al momento dell'incasso.
- **Diritto di voto** (`voto_solo_quota`): conta l'anno della quota, e vota
  anche chi ha una tipologia con quota zero.
- **Importazione**: una copia più vecchia non ha tipologie né affiliazioni.
  Restano quelle attuali, i soci prendono la prima tipologia e la quota ha
  l'anno della ricevuta.

## 35. Pagina iniziale (0.29.0)

| Codice | Regola |
|---|---|
| R-HOME-1 | «Cose da fare» mostra solo ciò che chi guarda può fare davvero, con il collegamento alla pagina dove si fa. Un'uscita passata da registrare la vedono gli admin e chi l'ha inserita. |
| R-HOME-2 | Tra gli appuntamenti un socio trova uscite, assemblee, riunioni degli organi di cui fa parte e lezioni dei corsi che segue o tiene. Gli admin li trovano tutti. |
| R-HOME-3 | Quota, tessere, certificato, rimborsi e materiale sono sempre e solo quelli di chi è collegato. |

- **Niente dati nuovi**: `Home` legge dalle altre classi e non scrive nulla.
- **Certificato medico**: è la scadenza più lontana tra quelle registrate nei
  corsi, l'unico posto in cui oggi si scrive. Chi non ha seguito corsi non
  vede la riga.
- **Riquadri vuoti**: spariscono se non riguardano chi guarda; appuntamenti e
  ultime attività restano e dicono che non c'è niente.

## 36. Nuovo articolo con i pezzi (0.31.0)

- **R-MAG-7** (`Magazzino::creaConPezzi()`): articolo e primo carico si
  registrano insieme, tutto o niente. Pezzi vuoti o zero creano solo
  l'articolo. Servono tutti e due i permessi, `articoli` e `carico_scarico`:
  a chi ha solo il primo il modulo non mostra i pezzi.

## 37. Esiti di fine corso (0.32.0)

- **R-SCU-12** (`Scuola::salvaEsiti()`): gli esiti si salvano tutti o nessuno.
  La regola sui requisiti (R-SCU-11) vale per quelli che cambiano, con la
  conferma allievo per allievo. Chi si è ritirato non compare nell'elenco: la
  data del ritiro si segna nella sua scheda.
- **La proposta non è un esito** finché non si salva. Frequenza sotto il
  minimo: «frequenza insufficiente». Frequenza e requisiti a posto: «idoneo».
  Requisiti mancanti o presenze mai segnate: nessuna proposta.

## 38. Nuovo socio con l'accesso (0.33.0)

- `Utenti::creaConSocio()` salva socio e utenza insieme, tutto o niente: con
  un'email mancante o già usata da un'altra utenza non resta nemmeno il socio.
- La password temporanea si mostra nella risposta al salvataggio, senza
  rinvio, come in Utenze: così non passa dalla sessione né dal registro.
  Ricaricare la pagina non crea un doppione, perché il socio c'è già.

## 39. Attività creata dalla lezione (0.34.0)

- **R-SCU-13** (`Scuola::creaAttivita()`): attività e collegamento si salvano
  insieme, e una lezione ha una sola attività. La crea chi gestisce il corso.
- **Partecipanti proposti**: i presenti segnati; se le presenze non ci sono
  ancora, tutti gli iscritti non ritirati e gli istruttori. Chi è socio (anche
  diventato tale dopo il corso) entra come socio, gli altri come ospiti.
- **Nomi degli allievi**: la scuola li mostra solo a chi segue il corso
  (R-SCU-2), le attività invece le leggono tutti i soci. Il modulo lo dice
  prima di salvare, e i nomi si possono togliere.
- L'attività non segue le presenze corrette dopo: è una scheda a sé.

## 40. Verso un hosting vero (0.35.0)

- `app/requisiti.php` usa la sintassi di PHP 5.4 e `installa.php` quella di
  PHP 7.1: devono poter dire «PHP è troppo vecchio».
- Le funzioni disattivate dall'hosting in PHP 8 non esistono: chiamarle è un
  errore che la `@` non nasconde. `bootstrap.php` le ridefinisce come «no».
- La protezione delle cartelle la verifica il browser dell'admin: il server
  che chiama sé stesso spesso non può, e non vede il sito da fuori.

## 41. «Partecipo» e inviti in calendario (0.36.0)

- Regole **R-ADE-1…4** in `Adesioni.php`. L'iscrizione è una riga di
  `partecipanti`, la stessa che scrive chi organizza: quando l'uscita si
  registra, i partecipanti ci sono già.
- L'invito è un'email con una parte `text/calendar` (iTIP REQUEST e CANCEL).
  Stesso UID e `SEQUENCE` che cresce: il calendario aggiorna l'evento.
- La risposta data dal calendario non torna al gestionale: l'email dice di
  usare «Non vengo più».
- Le **coordinate** non vanno nell'evento: finirebbe in calendari esterni.
- Tra gli invitati c'è solo chi riceve: gli indirizzi degli altri non girano.
- L'email parte dopo il salvataggio: se fallisce, l'iscrizione resta.

## 42. Scheda di sicurezza (0.37.0)

- Regole **R-SIC-1…3** in `Sicurezza.php`: il permesso si controlla dove si
  leggono i numeri, non nel pulsante.
- I contatti di emergenza sono dati di altre persone: non seguono la
  condivisione dei contatti tra soci e non vanno nel CSV né in calendario.
- **Limite noto**: chi preme «Partecipo» vede i numeri degli altri
  partecipanti, perché l'iscrizione vale subito.
- Il programma non dà l'allarme: lo dà la persona che ha la scheda.

## 43. Promemoria automatici (0.38.0)

- Regole **R-PRO-1…6** in `Promemoria.php`. Il primo che apre una pagina
  nella giornata li fa partire, dopo la risposta: la data scritta con una
  sola UPDATE evita che due visite insieme li mandino due volte.
- `email_invii.chiave` dice di che cosa parla ogni promemoria: è quella a
  impedire le ripetizioni, anche se un giro si interrompe a metà.
- Una copia ripristinata in un'altra cartella resta muta: manderebbe email
  vere ai soci veri.
- Il certificato medico si conosceva solo per chi ha fatto un corso: dalla
  0.39.0 sta anche nella scheda (§44).

## 44. Certificato medico e stampe (0.39.0)

- **R-CER-1**: di ogni socio conta la scadenza più lontana fra scheda e corsi.
  **R-CER-2**: è facoltativo; se richiesto si segnala, non blocca.
  **R-CER-3**: corretto in un posto, vale dappertutto. È un dato sanitario: lo
  vedono solo il socio e gli amministratori (per gli iscritti, anche chi
  dirige il corso).
- **R-STA-1…4**: `Stampa.php` scrive testata, tabelle, firme e piè di pagina;
  le pagine `*-stampa.php` mettono solo i dati, letti dalle stesse classi
  della pagina a schermo, che decidono i permessi.
- Numero di pagina e data a piè di foglio usano i riquadri di margine CSS:
  funzionano con Chrome ed Edge recenti; dove mancano, il resto non cambia.

## 45. Date di ammissione e cessazione (0.40.0)

- Il giorno sta accanto all'anno (`soci.data_associazione`,
  `soci_periodi_attivita.data_inizio` e `data_fine`): l'anno resta la base di
  quote e statistiche, e chi ha solo quello non va corretto per forza. Un
  vincolo impedisce che giorno e anno si contraddicano.
- **R-SOCI-9**: la data di ammissione è anche l'inizio del primo periodo, da
  qualunque delle due parti la si scriva.
- **R-SOCI-10**: la cessazione chiude il periodo in corso; a socio già cessato
  corregge l'ultimo; se manca la data, vale oggi.
- **Limite noto**: chi cessa e rientra nello stesso anno riapre il periodo di
  quell'anno, come prima, e la cessazione intermedia non resta.
