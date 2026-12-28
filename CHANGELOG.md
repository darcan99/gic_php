# Cronologia

## 0.40.0 — 2026-12-28

- **Data precisa di ammissione e cessazione** nel libro degli associati, nella
  scheda del socio e nei periodi di attività. Nello stesso campo si scrive
  «12/03/2015» o, se il giorno non si sa, solo «2015».
- Un socio nuovo è ammesso oggi, uno segnato non attivo cessa oggi, salvo
  indicare un'altra data. Chi esce e rientra conserva tutte le sue date.
- Sopra il libro soci, solo a schermo, c'è l'elenco di chi ha ancora
  soltanto l'anno, con il collegamento alla scheda.
- Database: `database/019_date_socio.sql`, si applica da sé.

## 0.39.0 — 2026-12-28

- **Certificato medico nella scheda del socio**: la scadenza la scrive un
  amministratore, il socio la vede. È facoltativo; in Configurazione si può
  chiedere a tutti, e allora la home e l'elenco soci segnalano a chi manca,
  senza bloccare niente. Vale anche quello già portato per un corso.
- **Tutte le stampe su un unico modello**: carta intestata, titolo, tabelle,
  firme con i nomi di chi è in carica, piè di pagina con data e numero di
  pagina. Le firme non finiscono mai da sole su un foglio.
- **Stampe nuove**: libro degli associati, organi in carica e storico delle
  cariche, registro delle delibere, foglio delle presenze per assemblee e
  riunioni, scheda del socio, dati associativi, relazioni di attività, uscite
  e progetti, prima nota, registro delle ricevute, quote, e gli altri elenchi.
  Il pulsante «Stampa» è nella loro pagina e tiene i filtri scelti.
- Il verbale riporta l'ordine del giorno e i voti di ogni delibera.
- Database: `database/018_certificato.sql`, si applica da sé.

## 0.38.0 — 2026-12-28

- **Promemoria automatici via email**: quota non pagata, tessera da
  rinnovare, certificato medico e qualifiche in scadenza, riunione vicina. Si
  accendono in Configurazione, dove si vede chi li riceverà. Nascono spenti e
  partono dal giorno dopo; non serve programmare niente sull'hosting.
- Database: `database/017_promemoria.sql`, si applica da sé.

## 0.37.0 — 2026-12-28

- **Scheda di sicurezza** dell'uscita, da stampare e lasciare a chi aspetta
  notizie: dove siete, quando rientrate, dopo quanto dare l'allarme e come,
  telefoni e contatti di emergenza. Quel che manca resta da scrivere a penna.
- Ogni socio ha un **contatto di emergenza**, scritto una volta sola nella
  sua scheda. Lo vedono lui, gli amministratori e chi partecipa alla stessa
  uscita. Per un allievo che diventa socio si riprende il genitore.
- Database: `database/016_sicurezza.sql`, si applica da sé.

## 0.36.0 — 2026-12-28

- **«Partecipo»**: i soci si iscrivono da soli alle uscite pianificate, con
  una nota («ho 3 posti in auto»), e si tolgono con «Non vengo più». Chi
  organizza può fissare i posti e la chiusura delle iscrizioni.
- Ora e luogo del ritrovo, rientro previsto.
- **Appuntamento in calendario** via email: arriva a chi si iscrive, si
  aggiorna se cambiano giorno, orari o ritrovo, si cancella se l'uscita
  salta. Senza email: «Aggiungi a Google Calendar» o il file .ics.
- Database: `database/015_adesioni.sql`, si applica da sé.

## 0.35.1 — 2026-12-23

- Corretto: sugli hosting che non ammettono `Options` nei file `.htaccess`
  (su Aruba è stato segnalato) ogni pagina avrebbe dato errore 500. La riga è
  tolta; le cartelle riservate restano chiuse dai loro `.htaccess`.
- Guida: sezione per Aruba Hosting Linux con un sito già presente.

## 0.35.0 — 2026-12-23

- **Corretto un difetto grave**: nel repository mancava `app/lib/Config.php`,
  escluso per errore da `.gitignore`. Le copie scaricate da GitHub prima di
  questa versione non si installavano.
- **Pronto per un hosting vero**: guida passo passo in `docs/HOSTING.md`.
- L'installazione controlla prima il server (versione di PHP, estensioni,
  cartelle, versione del database) e dice che cosa manca.
- **Controllo del server** in Configurazione: requisiti, https, limite dei
  file, e se da fuori si riescono ad aprire documenti e file riservati.
- Corretto: sugli hosting che disattivano `set_time_limit`, `ini_set` o
  `mail`, le pagine che le usano (backup, email, archivio) si fermavano.
- https riconosciuto anche dietro il proxy dell'hosting.
- Lo zip scaricato da GitHub non contiene più le prove automatiche.

## 0.34.0 — 2026-12-23

- **Attività creata dalla lezione**: dal calendario del corso o dalla lezione,
  un pulsante apre la nuova attività già compilata con data, luogo,
  descrizione, organizzatore e presenti. Salvandola resta collegata alla
  lezione. Prima si riscriveva tutto in Attività e poi si tornava a collegarla.
- Corretto: salvando una lezione, un'attività collegata ma di un altro giorno
  veniva scollegata senza avviso.

## 0.33.0 — 2026-12-23

- **Nuovo socio con il suo accesso**: nella scheda del nuovo socio la casella
  «Crea anche l'accesso al gestionale» crea l'utenza con l'email già scritta e
  mostra subito la password temporanea. Prima serviva passare da Utenze.
- L'anno di associazione di un socio nuovo è già compilato con l'anno in corso.

## 0.32.0 — 2026-12-23

- **Esiti di fine corso in un solo elenco**: frequenza, requisiti ed esito di
  tutti gli allievi in una pagina, con un solo salvataggio. L'esito è già
  proposto quando frequenza e requisiti lo permettono, e si può segnare il
  corso come concluso nello stesso momento.
- Nella pagina iniziale, admin e direttore trovano tra le cose da fare i corsi
  finiti con esiti ancora da segnare.

## 0.31.0 — 2026-12-23

- **Nuovo articolo già con i pezzi**: il modulo chiede anche quanti pezzi
  entrano in magazzino e in che data, e registra da sé il primo carico. Il
  campo si può lasciare vuoto, e lo vede solo chi può registrare i carichi.
- Se l'articolo esiste già, il messaggio spiega che per altri pezzi basta un
  carico dalla sua scheda.

## 0.30.0 — 2026-12-23

- **Approva e rimborsa** in un solo passaggio dalla nota spese: si sceglie da
  quale conto e come, e la nota è approvata, pagata e in prima nota. Chi vuole
  pagare più avanti usa «Approva, pago dopo».
- Se il rimborso non si può registrare, la nota resta da approvare e i campi
  restano compilati.
- Corretto: due approvazioni inviate nello stesso istante non possono più
  riportare indietro una nota già rimborsata.

## 0.29.0 — 2026-12-23

**Pagina iniziale.** Al posto del solo elenco dei permessi, quello che serve
appena si entra. Dettagli in `docs/ANALISI.md` §35.

- **Azioni rapide**: nuova attività, pianifica un'uscita, rimborso e, per chi
  può, incassa quote, registra una spesa, consegna materiale, nuovo socio.
- **Cose da fare**: rimborsi, quote, affiliazioni, uscite passate da
  registrare, materiale da consegnare, verbali, qualifiche in scadenza, copia
  di sicurezza. Ognuna porta alla pagina dove si fa.
- **La mia situazione**: quota dell'anno (con importo e IBAN se è da pagare),
  tessere, certificato medico, rimborsi in corso.
- **Prossimi appuntamenti**: uscite programmate, riunioni e lezioni.
- **Materiale che ho**, da riconsegnare, e **ultime attività** del gruppo.
- **Situazione in breve** per admin e tesoriere: conti, soci, quote, materiale
  in giro e scaduto.

## 0.28.0 — 2026-12-23

**Dati associativi, quote e affiliazioni.** Dettagli in `docs/ANALISI.md` §34.

- Nuova pagina «Dati associativi»: anagrafica dell'associazione (recapiti,
  PEC, IBAN…), affiliazioni e tipologie di socio. La leggono tutti i soci, la
  modificano admin e tesoriere. I dati si scrivono in un posto solo: ricevute,
  rendiconti e convocazioni li prendono da lì.
- **Tipologie di socio** configurabili, ognuna con la quota annuale; di serie
  Ordinario, Giovane, Onorario. Zero vuol dire «quota non dovuta».
- **Quote associative**: l'elenco dei soci con chi ha pagato e chi no; si
  spuntano quelli che hanno pagato e ognuno ha la sua ricevuta e la sua entrata.
- **Affiliazioni** del gruppo ad altri enti (SSI, federazioni…) con il costo
  annuale. Registrare il pagamento scrive da sé l'uscita in prima nota.
- La quota ha il suo anno: quella dell'anno prossimo si può incassare a
  dicembre. In assemblea, con il voto legato alla quota, vota anche chi non la
  deve.
- Sulle ricevute codice fiscale e indirizzo del socio si compilano da soli.
- **Materiale pianificato**: con «Registra come…» l'elenco non si perde più. La
  consegna si apre con i pezzi già compilati e dice che cosa non basta.
- Schema: `database/014_associazione.sql`, si applica da sé.

## 0.27.0 — 2026-12-23

**Riconsegna in una volta sola.** Dettagli in `docs/ANALISI.md` §33.

- Accanto a «Consegna materiale» c'è un pulsante «Riconsegna di …» per ogni
  socio che ha ancora materiale. Mostra tutto quello che il socio ha ancora in giro
  in quell'attività o progetto, con i **pezzi già compilati**: se è tornato
  tutto basta confermare, altrimenti si corregge il numero.
- Dopo il salvataggio si legge se il socio ha restituito tutto o quanti
  pezzi restano in giro. I messaggi sul materiale ora compaiono nella sezione
  Materiale, dove la pagina si ferma: prima restavano fuori vista, in cima.
- Sostituisce i pulsanti «Riconsegna …», uno per articolo.
- Nessuna modifica allo schema.

## 0.26.0 — 2026-12-23

**Consegna di più articoli in una volta.** Dettagli in `docs/ANALISI.md` §32.

- Nelle attività e nei progetti «Consegna materiale» (prima «Nuovo
  trasferimento») chiede socio, magazziniere e data **una volta sola**, poi
  mostra l'elenco degli articoli disponibili: si scrivono i pezzi accanto a
  quelli che escono e si salva tutto insieme.
- L'elenco ha una ricerca e conta gli articoli scelti.
- Se finora ha prelevato un socio solo, si propone lui (e così il
  magazziniere, se chi registra non lo è); una nuova consegna
  allo stesso socio va nel suo trasferimento invece di aprirne un altro.
- «+ Altri articoli» in un trasferimento non richiede né socio né
  magazziniere. Se il trasferimento è uno solo, il riquadro è già aperto.
- Nessuna modifica allo schema.

## 0.25.1 — 2026-12-23

- **Materiale scaduto**: anche consegnando dalla scheda di un'attività o di
  un progetto l'elenco segna gli articoli scaduti, e dopo la consegna compare
  un avviso. Come nella scheda dell'articolo, la consegna non è impedita.

## 0.25.0 — 2026-12-23

**Tre rifiniture.** Dettagli in `docs/ANALISI.md` §31.

- **Consegna dalla scheda dell'articolo**: il pulsante «Consegna» chiede in
  un solo modulo progetto o attività, socio, magazziniere e pezzi. Prima
  bisognava passare dalla scheda dell'attività o del progetto. Se
  l'articolo è scaduto la pagina avverte, senza impedire la consegna.
- **Scheda del socio**: frecce verso il socio precedente e il successivo, in
  ordine alfabetico fra quelli dello stesso stato (attivi o non attivi).
- **CSV di attività e uscite del socio**, con i filtri scelti nella scheda.
- Nessuna modifica allo schema.

## 0.24.0 — 2026-12-23

**Il tesoriere.** Finora la contabilità la scriveva solo un admin. Dettagli
in `docs/ANALISI.md` §30.

- Chi ha **in corso la carica di Tesoriere** (Organi sociali) gestisce prima
  nota, conti, ricevute e rimborsi senza essere admin. Il permesso comincia
  e finisce con la carica. **Vale da subito** anche per chi risulta già
  tesoriere quando si aggiorna.
- In Organi, ruoli e regole la spunta «Contabilità» dà lo stesso permesso
  anche ad altri ruoli, o lo toglie al Tesoriere.
- **Rimborsi**: approva, respinge e paga tutte le note spese, anche le
  proprie; resta scritto chi ha approvato.
- **Impostazioni delle ricevute** in Contabilità → Impostazioni, oltre che
  in Configurazione. Le autocertificazioni restano all'admin.
- **Quote dei corsi**: registra i pagamenti; degli iscritti vede nome, quota
  e genitore, non requisiti, recapiti, frequenza, esito e note.
- **Magazzino**: vede e collega la spesa d'acquisto di un articolo.
- Demo: nuova utenza `giulia@demo.it`, tesoriera.
- Schema: `database/013_tesoriere.sql` (una colonna), si applica da sé.

## 0.23.0 — 2026-12-23

**Chi può modificare.** Finora ogni utente poteva modificare ed eliminare le
attività, i progetti e le uscite di tutti. Dettagli in `docs/ANALISI.md` §29.

- **Cambia il comportamento di serie**: una relazione la modifica, la
  elimina o la trasforma solo chi l'ha compilata; le uscite anche chi ha
  compilato il progetto. Gli admin possono sempre tutto, e a loro restano le
  relazioni senza compilatore.
- Per tornare a prima: Configurazione → «Chi può modificare attività,
  progetti e uscite» → «Ognuno modifica solo le proprie» spento.
- Restano di tutti: leggere, clonare, registrare relazioni nuove, aggiungere
  uscite a qualunque progetto, la pianificazione.
- **Rottamazione** dalla scheda dell'articolo: «Rottama» scarica i pezzi in
  giacenza con il motivo e segna l'articolo, che non si può più consegnare
  né caricare; si rifiuta se ci sono pezzi in giro. «Rimetti in uso» toglie
  il segno. Prima il filtro «rottamati» c'era, ma nessuna pagina lo
  impostava.
- Schema: `database/012_relazioni.sql` (una colonna), si applica da sé.

## 0.22.1 — 2026-12-17

- **Cartella `demo/`** con un installatore dal browser: aperto
  `indirizzo-del-sito/demo/` su un GIC non ancora installato, crea tutto con
  il gruppo inventato e le utenze di prova. Istruzioni in `demo/LEGGIMI.md`.
- I dati della demo stanno in `demo/dati-demo.php`, in comune con
  `strumenti/demo.php` (riga di comando), che resta com'era.
- Prova `prove/prova-demo.php` (12 verifiche).

## 0.22.0 — 2026-12-17

Backup completo in un file unico, sul modello di Akeeba Backup. Dettagli
in `docs/ANALISI.md` §28.

- **Un pacchetto ZIP con tutto**: database con utenze e password, archivio
  dei documenti, loghi, foto, la configurazione (senza i dati di accesso al
  database) e l'applicativo stesso. Da Configurazione → Backup completo.
- **Parola d'ordine facoltativa**: con la parola il contenuto è cifrato
  AES-256 (si apre anche con 7-Zip); resta in chiaro solo la descrizione.
- **Ripristino da Configurazione**: rimette dati e file come nel pacchetto,
  in una transazione; prima salva da sé una copia JSON dei dati di adesso.
  Rifiuta gli ZIP che non sono di GIC, la parola sbagliata e i pacchetti di
  una versione più nuova. Per i pacchetti troppo grossi per il browser:
  caricarli via FTP in `dati/pacchetti/` e sceglierli dall'elenco.
- **Ripristino su un server nuovo** con `ripristina.php` (come Kickstart):
  si carica accanto al pacchetto, si apre dal browser, vuole un database
  vuoto; estrae tutto, crea le tabelle, scrive `config.php` e cancella sé
  stesso e il pacchetto. Si entra con le utenze di prima.
- La copia di sicurezza JSON di prima resta com'è, senza password.
- Il `.htaccess` di radice nega anche gli `.zip`.

## 0.21.0 — 2026-12-17

Specchio dell'archivio su Google Drive. Dettagli in `docs/ANALISI.md` §27.

- **A senso unico**: GIC resta l'originale; Drive ne è una copia ordinata.
  Ogni documento caricato, rinominato, spostato, sostituito o eliminato si
  aggiorna anche su Drive (l'eliminato va nel cestino di Drive). Quello che
  si cambia a mano su Drive non torna in GIC.
- **Due cartelle** sull'account del gruppo: «Archivio», da condividere con i
  soci, e «Riservati» (documenti solo admin, certificati, documenti degli
  allievi), da non condividere. Dentro, le stesse cartelle per argomento e
  anno; i file hanno il titolo del documento.
- **Collegamento** da Configurazione → Google Drive: istruzioni passo passo
  per il progetto Google, ID e segreto client (cifrati), «Collega Drive» con
  l'account del gruppo. Permesso «drive.file»: GIC vede solo i file creati da
  lui, e Google non chiede di verificare l'app.
- **Subito, con coda di riserva**: l'invio parte appena si salva, dopo aver
  mandato la pagina. Se Google non risponde il documento resta in coda e si
  ritenta dopo 1, 5, 30 minuti e poi ogni 2 ore, alla prima pagina aperta da
  chiunque: niente cron. Errori in vista in Configurazione, con «Riprova ora».
- **File grossi** a pezzi da 8 MB: un invio interrotto riprende da dove era.
- **Si ripara da sé**: file o cartelle cancellati a mano su Drive si
  ricreano; «Riallinea tutto» ricontrolla l'intero archivio; ricollegando lo
  stesso account si riusano cartelle e file già presenti.
- Nell'archivio, per gli admin, il collegamento alla copia su Drive.
- Le impostazioni e i token di Drive non entrano nelle copie di sicurezza.
- Schema `011_drive.sql` (56 tabelle). Serve l'estensione curl di PHP.

## 0.20.0 — 2026-12-17

Scuola di speleologia. Dettagli in `docs/ANALISI.md` §26.

- **Corsi** (Scuola → Corsi): titolo, livello, ente, date, sede, quota,
  posti, frequenza minima e stato (in preparazione, iscrizioni aperte, in
  corso, concluso, annullato). Li vedono tutti i soci.
- **Chi fa cosa**: l'admin crea il corso e nomina il direttore; il direttore
  gestisce il suo corso (istruttori, calendario, iscritti, requisiti, esito);
  gli istruttori del corso vedono gli allievi e segnano le presenze; il socio
  iscritto vede calendario, sue presenze ed esito.
- **Allievi** soci o esterni. Gli esterni hanno una scheda a parte (dati,
  genitore per i minori, note), con il codice fiscale controllato; l'admin li
  trasforma in soci con un clic e la scheda resta, legata al socio.
- **Calendario e presenze**: lezioni teoriche, palestra, uscite in grotta,
  ognuna collegabile all'attività dello stesso giorno (e al materiale che si
  porta dietro); presenze di allievi e istruttori, frequenza in percentuale.
- **Requisiti**: certificato medico (con la scadenza, che deve coprire il
  corso), assicurazione, privacy, liberatoria e, per i minori, il consenso
  del genitore. I documenti vanno nell'archivio, collegati all'allievo o al
  corso: li vedono admin e staff del corso.
- **Quote**: il pagamento lo registra l'admin, come entrata in prima nota con
  la ricevuta «quota corso», intestata al genitore se l'allievo è minore.
  Pagato e residuo per ogni iscritto; le ricevute annullate non contano.
- **Esito e attestato**: idoneo, non idoneo, frequenza insufficiente,
  ritirato; l'idoneità chiede i requisiti completi (o la conferma del
  direttore). Attestati in A4 orizzontale, uno o tutti, con le firme di
  direttore e presidente; registro delle presenze da stampare.
- **Istruttori e qualifiche** (Scuola → Istruttori): titolo, ente, data e
  scadenza; scadute e in scadenza entro 90 giorni segnate, con un avviso agli
  admin nella pagina iniziale.
- I soci con un ruolo o un'iscrizione nella scuola, i corsi con iscritti e
  gli iscritti con pagamenti o presenze non si eliminano.
- Copia e importazione: la scuola viaggia nella copia JSON; un file senza la
  scuola la lascia com'è, legata ai soci che restano.
- Schema `010_scuola.sql` (52 tabelle). Demo con un corso concluso e uno
  con le iscrizioni aperte.

## 0.19.0 — 2026-12-17

Archivio documenti in locale. Dettagli in `docs/ANALISI.md` §25.

- **File ordinati sul server**: `dati/archivio/<cartella>/<anno>/<titolo>-<codice>.<est>`.
  Chi apre la cartella senza il programma trova già tutto in ordine. Se
  cambiano cartella, anno o titolo, il file si sposta; le cartelle rimaste
  vuote spariscono.
- **Cartelle configurabili** (Archivio → Cartelle): otto già pronte (verbali,
  statuto, attività e rilievi, materiale e DPI, contabilità, documenti dei
  soci, corrispondenza, altro). Le «riservate» fanno nascere i documenti
  visibili ai soli admin.
- **Chi vede cosa**: i documenti «per tutti i soci» li consulta ogni socio;
  quelli «solo admin» no. Un documento collegato a un socio (certificato
  medico, autocertificazione, attestato) lo vedono solo gli admin e lui.
- **Collegamenti**: riquadro «Documenti» nelle schede di socio, articolo di
  magazzino (schede tecniche, DPI) e riunione (verbale firmato).
- **Il socio** carica i propri documenti sulla sua scheda e può modificare o
  eliminare quelli che ha caricato lui.
- **File ammessi**: PDF, immagini, testi e fogli di calcolo, ZIP/7z, rilievi
  e tracce (DXF, KML, GPX, Therion, Compass, Visual Topo), fino a 50 MB (o
  meno, se PHP ha limiti più bassi). Il contenuto si controlla: niente pagine
  web o PHP travestiti, niente doppioni. PDF e immagini si aprono nel
  browser, il resto si scarica.
- **Collegamento esterno** al posto del file o insieme (es. Google Drive).
- **Scarica tutto (ZIP)**: le stesse cartelle del server con `indice.csv`.
  La copia di sicurezza JSON non contiene i file, e l'importazione lascia
  l'archivio com'è.
- Soci, articoli e riunioni con documenti collegati non si eliminano.
- Schema `009_archivio.sql` (43 tabelle). Demo con sette documenti.

## 0.18.0 — 2026-12-17

Tesserino del socio. Dettagli in `docs/ANALISI.md` §24.

- Formato carta di credito (85,6 × 54 mm), dieci per foglio A4, da stampare
  o salvare in PDF: logo e nome del gruppo, anno, foto, cognome e nome,
  codice socio, nascita, socio dal, tessere SSI/CAI/altri enti dell'anno,
  firma del presidente in carica.
- Il socio stampa il proprio dalla sua scheda; l'admin quello di chiunque, o
  tutti insieme dalla pagina Soci (tutti gli attivi, oppure solo gli iscritti
  a un ente in un anno).
- Nessuna tabella nuova.

## 0.17.0 — 2026-12-17

Stato del materiale: perché manca e quando scade. Dettagli in
`docs/ANALISI.md` §23.

- **Motivo dello scarico** (obbligatorio): rotto, perso, scaduto, ritirato
  per controllo, altro (con nota obbligatoria). Colonna e filtro in
  Carico/Scarico, riepilogo dei pezzi scaricati per motivo nell'anno, motivo
  nella scheda dell'articolo e nel CSV. Gli scarichi di prima restano «non
  indicato».
- **Scadenza**: ogni tipologia può avere una vita in anni (es. 10 per le
  corde), contata dall'anno di fabbricazione o, se manca, da quello di
  acquisto. Nell'inventario gli articoli si segnano «Scaduto» o «Scade nel
  …» (l'anno in corso e il prossimo), con un filtro, un avviso in cima e le
  colonne nel CSV. Gli articoli rottamati non si segnano. Il materiale
  scaduto non sparisce da solo: si scarica con il motivo «scaduto».
- «In uso» e «disponibile» restano calcolati dai movimenti, come prima.
- **Demo**: vita di 10 anni per corde e caschi, una corda scaduta e una in
  scadenza, scarichi con il motivo.

## 0.16.0 — 2026-12-17

Trasparenza verso i soci: la contabilità si consulta. Dettagli in
`docs/ANALISI.md` §22.

- **Contabilità per tutti, in sola lettura**: ogni socio con l'utenza apre la
  prima nota (con i nomi, come deciso da Dario), i saldi dei conti, il
  rendiconto per cassa (Modello D) con stampa e CSV. Registrare, correggere
  e gestire i conti resta agli admin.
- **Le mie ricevute**: un socio vede e ristampa solo le ricevute intestate a
  sé; il registro completo e il suo CSV restano agli admin. Le ricevute degli
  altri rispondono «non trovata», anche aprendo l'indirizzo a mano.
- L'inventario del magazzino (articoli, giacenze, stampa e CSV) era già
  consultabile da tutti i soci.

## 0.15.0 — 2026-12-17

Anagrafica completa dei soci e tesseramenti. Dettagli in `docs/ANALISI.md` §21.

- **Codice socio**: unico, visibile a tutti, si cerca nell'elenco. Per un
  socio nuovo si propone il successivo (0042 → 0043) se i codici sono numeri.
- **Dati personali**: sesso, luogo e provincia di nascita, codice fiscale,
  indirizzo, CAP, comune e provincia di residenza. Li vedono solo il socio e
  gli admin, anche quando i contatti sono condivisi.
- **Codice fiscale controllato per intero**: formato, carattere di controllo,
  omocodia, coerenza con cognome, nome, data di nascita e sesso. Se non torna
  si rifiuta; un admin può accettarlo lo stesso (codici provvisori di 11
  cifre, casi particolari) e la scheda lo segnala. Un errore di battitura non
  si forza. Data di nascita e sesso mancanti si prendono dal codice.
- **Foto del socio**: JPEG, PNG o WebP fino a 8 MB, ridotta a 600×800 e
  salvata di nuovo senza metadati (posizione GPS compresa). La vedono solo il
  socio e gli admin; sta in `dati/foto` e **non entra nelle copie di
  sicurezza**.
- **Tesseramenti** (Associazione, solo admin): iscrizioni annuali a SSI, CAI o
  altri enti configurabili, con numero di tessera, categoria e data di
  rinnovo. Per ente e anno: rinnovati, da rinnovare, fermi da più anni, mai
  iscritti; rinnovo di più soci insieme con le tessere dell'anno prima; CSV e
  stampa con i dati da mandare all'ente. Nessun movimento di denaro.
- Il socio vede le proprie iscrizioni nella scheda. Un socio con iscrizioni
  non si elimina.
- Copie di sicurezza e importazione comprendono enti e iscrizioni; un file
  senza tesseramenti lascia le iscrizioni ai soci che restano.
- **Demo**: codici socio, codici fiscali calcolati, iscrizioni SSI e CAI.

## 0.14.0 — 2026-12-17

Convocazioni per email. Dettagli in `docs/ANALISI.md` §20.

- **Configurazione → Email**: posta dell'hosting (funzione `mail()`) o un
  server SMTP con STARTTLS o SSL, utente e password; mittente, indirizzo per
  le risposte, indirizzo di GIC-PHP per il collegamento nelle email; email di
  prova e ultimi invii. La password si salva cifrata con il segreto di
  `config.php`, non si rimostra e non entra nelle copie di sicurezza.
- **Scheda della riunione**: «Invia a chi non l'ha ancora ricevuta» manda
  l'avviso agli aventi diritto con l'indirizzo nella scheda (soci attivi per
  l'assemblea, componenti in carica per un organo); dice chi non ha
  l'indirizzo e quali invii non sono riusciti. «Invia di nuovo a tutti» dopo
  una correzione.
- Ogni invio, riuscito o no, finisce nel registro, che segue le riunioni
  nelle copie di sicurezza.
- Nomi e oggetti si codificano per intero nelle intestazioni: un nome con la
  virgola o un a capo non aggiunge destinatari.
- **Demo**: tutti i soci hanno un indirizzo su `example.org`.
## 0.13.0 — 2026-12-17

Organi sociali, assemblee e riunioni: modulo nuovo, non c'è nell'originale.
Dettagli e regole in `docs/ANALISI.md` §19.

- **Organi sociali**: tutti vedono chi è in carica oggi (direttivo, organo di
  controllo, probiviri…) e lo storico delle cariche; gli admin le registrano
  con le date. Un ruolo «a persona unica» (presidente, tesoriere…) non ha due
  persone nello stesso periodo, e nessuno ha due cariche insieme nello
  stesso organo. Organi e ruoli si adattano allo statuto.
- **Assemblee e riunioni degli organi**: convocazione con prima e seconda
  convocazione, luogo, collegamento online e ordine del giorno; avviso
  stampabile con il modulo di delega.
- **Presenze, deleghe e numero legale**: gli aventi diritto sono i soci attivi
  (volendo solo con la quota dell'anno) o i componenti in carica; deleghe solo
  a soci presenti e fino al massimo stabilito; il numero legale si calcola per
  la prima e la seconda convocazione con le regole della Configurazione.
- **Verbale e delibere**: verbale per punto, delibere con i voti; chiudendo il
  verbale, verbale e delibere prendono il numero del libro per l'anno, senza
  buchi e nell'ordine delle date. Si riapre solo l'ultimo. Registro delle
  delibere e stampa del libro dei verbali dell'anno.
- **Elezioni**: dalla riunione si registrano le cariche elette; con il
  rinnovo, quelle uscenti si chiudono il giorno prima.
- I soci leggono convocazioni e verbali chiusi; le bozze restano agli admin.
  Un socio con cariche o presenze nei verbali non si elimina.
- Copie di sicurezza e importazione comprendono organi e riunioni (si
  sostituiscono solo se il file li contiene).
## 0.12.2 — 2026-12-17

- Titoli dei gruppi del menu evidenziati con i colori del gruppo.

## 0.12.1 — 2026-12-17

- **Menu laterale** al posto della barra con diciassette voci in fila: le
  voci sono raggruppate per area (Uscite e attività, Magazzino,
  Associazione, Amministrazione) e la pagina aperta è evidenziata. Sotto i
  992 px il menu diventa un pannello che si apre con il pulsante in alto.
  La barra in alto tiene solo logo, utente ed «Esci».

## 0.12.0 — 2026-12-17

Rimborsi ai volontari senza scontrino, su autocertificazione (art. 17,
comma 4, D.Lgs. 117/2017). Dettagli in `docs/ANALISI.md` §18.

- **Configurazione**: si ammettono con gli estremi della delibera e le
  tipologie di spesa ammesse; limiti al giorno e al mese, al più 10 e 150 €.
- **Note spese**: una spesa può essere «senza scontrino» scegliendo la
  tipologia; non vale per il materiale di magazzino. I limiti si controllano
  per socio, contando le note non respinte, quando si salva, si approva e si
  rimborsa.
- **Stampa**: la nota porta la dichiarazione sostitutiva (art. 46 DPR
  445/2000) con le spese autocertificate e la delibera, da firmare.
- Gli aggiornamenti dello schema riconoscono anche gli script che aggiungono
  solo colonne (`tabella.colonna`).
- **Demo**: `strumenti/demo.php` crea un'istanza con dati di esempio.

## 0.11.0 — 2026-12-17

Rimborsi spese ai soci e acquisto del materiale: modulo nuovo, non c'è
nell'originale. Dettagli e regole in `docs/ANALISI.md` §17.

- **Note spese**: il socio inserisce le spese anticipate per l'associazione
  (con scontrino e, se è materiale, articolo e pezzi); un admin la approva o
  la respinge con un motivo, e il socio può correggerla e ripresentarla. Una
  nota inserita da un admin è già approvata.
- **Rimborso**: in un colpo solo registra le uscite nella prima nota (una per
  voce del Modello D, legate al socio) e carica in magazzino il materiale
  comprato. Si annulla dalla nota, se è stato registrato per errore.
- Le uscite e i carichi di un rimborso non si eliminano né cambiano importo
  dalla prima nota o dal magazzino: si passa dalla nota.
- Riepilogo per l'admin di quanto si deve a ogni socio; stampa della nota da
  far firmare; voce «Rimborsi» nel menu per chi ha un socio collegato.
- **Magazzino**: anno di acquisto dell'articolo, per le verifiche periodiche,
  e (per l'admin) l'uscita della prima nota che l'ha pagato. Il rimborso li
  compila da sé; la scheda dell'articolo mostra la spesa e le note spese da
  cui viene, la scheda dell'uscita gli articoli che ha pagato.
- Un socio con note spese, o un articolo comprato con una nota, non si
  eliminano. Copie di sicurezza e importazione comprendono le note spese.

## 0.10.0 — 2026-12-17

Contabilità per cassa dell'APS e ricevute: modulo nuovo, non c'è
nell'originale. Dettagli e regole in `docs/ANALISI.md` §16.

- **Prima nota** di entrate, uscite e giroconti, con le voci del Modello D,
  filtri, totali, saldi dei conti e CSV. La cassa non va mai sotto zero.
- **Conti**: cassa e banche o posta, con saldo iniziale e data.
- **Rendiconto per cassa (Modello D)** con l'anno precedente, la quadratura
  con cassa e banca, stampa e CSV.
- **Ricevute** per quote, erogazioni liberali, corsi e altre attività:
  numerazione progressiva per anno senza buchi, annullamento con motivo,
  bollo secondo la Configurazione (esente RUNTS o dovuto sopra soglia, con
  marca o virtuale), importo in lettere, stampa, registro e CSV.
- **Configurazione**: dati dell'ente e regime del bollo.
- **Aggiornamento automatico** del database: le tabelle nuove si creano alla
  prima richiesta dopo l'aggiornamento dei file.
- Copie di sicurezza e importazione comprendono la contabilità.

## 0.9.0 — 2026-12-17

Pianificazione delle uscite: con questa versione la conversione
dell'originale è completa. Dettagli e differenze in `docs/ANALISI.md` §15.

- **Elenco** con ricerca e filtri (da fare, da registrare, stati, tipo,
  priorità), nell'ordine dell'originale; CSV.
- **Scheda** con mappa, materiale da portare (meno quello già sul posto nel
  progetto collegato), annulla / riporta in programma, elimina.
- **Modulo** con partecipanti previsti, progetto, materiale da magazzino come
  promemoria, coordinate e catasto.
- **«Registra come…»**: attività, uscita del progetto collegato o di un
  progetto nuovo o esistente, in una sola transazione.
- **Stampe**: programma di un periodo e scheda con le caselle per il
  materiale.
- Le pianificate nel calendario del rendiconto portano alla loro scheda.
- Corretto: `Partecipanti::sqlNomi()` poteva mostrare i partecipanti di
  tutte le schede se la query esterna usava l'alias `p`.

## 0.8.0 — 2026-12-16

Avvio guidato. Dettagli e differenze dall'originale in `docs/ANALISI.md` §14.

- Dopo l'accesso, finché non è concluso, l'admin trova i dieci passi
  dell'originale: nome e colori, loghi, permessi, tipologie, soci,
  collegamento del proprio account a un socio, magazzinieri, utenze.
- I passi si spuntano da soli quando sono fatti; «Apri …» porta alla pagina
  giusta e lascia il pulsante «Torna all'avvio guidato».
- «Più tardi» lo ripropone al prossimo accesso, «Concludi» lo nasconde; si
  riapre da Configurazione.

## 0.7.0 — 2026-12-16

Rendiconto e importazione. Dettagli e differenze dall'originale in
`docs/ANALISI.md` §13.

- **Rendiconto**: riepilogo, filtri per anno, origine, tipo, mesi e
  progetti; calendario; grafici per mese, tipo e progetto; presenze;
  elenco completo; materiale in giro. Un CSV per sezione, con le colonne
  dell'originale, e una pagina da stampare o salvare in PDF.
- **Importazione** (solo admin, da Configurazione → Copie di sicurezza):
  copie dell'originale e di GIC-PHP, con anteprima, conferma esplicita,
  copia di sicurezza automatica prima di sostituire e annullamento
  completo in caso di errore. Le utenze non cambiano.
- Le prove di configurazione leggono la versione da `app/bootstrap.php`.

## 0.6.0 — 2026-12-16

Attività, progetti, uscite e movimentazione del materiale. Dettagli e
differenze dall'originale in `docs/ANALISI.md` §12.

- **Attività**: elenco con ricerca e filtri per anno e tipo, CSV, scheda
  con frecce precedente / successiva, nuova, modifica, clona, elimina.
- **Progetti**: elenco (di serie gli aperti) con filtri e CSV; scheda con
  Dati, Uscite e Materiale; clona; un progetto con uscite o materiale non
  si elimina ma si propone di chiuderlo.
- **Uscite di progetto**: partono con referente e partecipanti del
  progetto; chi partecipa entra nel progetto; chi non è più in nessuna
  uscita si propone per la rimozione, con conferma.
- **Partecipanti**: caselle per i soci e un campo per gli ospiti esterni;
  un ospite scritto col nome di un socio diventa quel socio.
- **Materiale su attività e progetti**: trasferimenti, consegne e
  riconsegne, riepilogo per articolo, CSV; consegne entro la disponibilità,
  riconsegne entro quanto il socio ha in giro, saldi mai negativi.
  Permesso «movimentazione».
- **Trasforma in uscita di progetto**: un'attività passa a un progetto
  nuovo o esistente, con partecipanti e materiale.
- La scheda dell'articolo dice dove è in giro e mostra i movimenti su
  attività e progetti; la scheda del socio porta alle sue schede.
- `prove/prova-attivita-progetti.php`: 73 verifiche via HTTP.

## 0.5.0 — 2026-12-16

Configurazione e copie di sicurezza. Dettagli e differenze dall'originale
in `docs/ANALISI.md` §11.

- **Pagina Configurazione** (solo admin): livelli dei permessi del
  magazzino, nome dell'app, sottotitolo, nome del gruppo, quattro colori
  (con «Colori originali»), interruttori della visibilità dei soci.
- **Loghi**: logo dell'app (barra del menu e icona del browser) e logo delle
  stampe; PNG fino a 2 MB, tipo controllato sul contenuto; salvati in
  `dati/loghi/`, protetta, e serviti da `index.php?p=logo`.
- **Copie di sicurezza**: crea e scarica, elenco delle ultime 10, scarica,
  elimina; avviso se l'ultima ha più di 30 giorni. Formato del file uguale
  all'originale; fuori le password e i tentativi di accesso.
- La stampa della giacenza ha il logo del gruppo.
- Menu: si raccoglie nel pulsante sotto i 1400 px.
- `prove/prova-configurazione.php`: 56 verifiche via HTTP. Il browser delle
  prove manda anche moduli con file.

## 0.4.0 — 2026-12-16

Magazzino. Dettagli e differenze dall'originale in `docs/ANALISI.md` §10.

- **Inventario** con giacenza, in giro e disponibilità; ricerca, filtri
  (tipologia, marca, rottamati, solo in giro, solo disponibili) e ordine
  per colonna nell'indirizzo; **CSV** con gli stessi filtri.
- **Stampa della giacenza**: pagina A4 orizzontale da stampare o salvare in
  PDF dal browser, al posto del PDF generato con jsPDF.
- **Articoli**: nuovo, modifica, eliminazione; codice automatico come
  nell'originale, con anteprima nel modulo; etichette come `materiale_v`.
- **Carichi e scarichi**: registra, modifica, elimina; elenco con filtri e
  CSV; avviso quando uno scarico supera la giacenza.
- **Tipologie** (R-MAG-3): il codice di una tipologia in uso non cambia, il
  nome sì; in uso non si elimina.
- **Magazzinieri** (R-MAG-1): solo soci attivi; chi compare in un
  trasferimento non si elimina ma si segna non attivo.
- **Articoli con movimenti non si eliminano** (R-MAG-2), con il numero dei
  movimenti nel messaggio.
- I quattro permessi di magazzino si controllano nei metodi che scrivono.
- Menu: si raccoglie nel pulsante sotto i 1200 px, ora che le voci sono
  otto.
- `prove/prova-magazzino.php`: 84 verifiche via HTTP.

## 0.3.0 — 2026-12-16

Soci e periodi di attività. Dettagli e aggiunte rispetto all'originale in
`docs/ANALISI.md` §9.

- **Elenco dei soci** con ricerca e filtri (attivi / non attivi / tutti,
  anno di associazione) nell'indirizzo, ed **esportazione CSV** con gli
  stessi filtri e le stesse colonne dell'originale.
- **Scheda del socio**: contatti, anni di attività, progetti, storico di
  attività e uscite con ruolo (organizzatore, partecipante) e filtri.
- **Nuovo socio e modifica** (solo admin), dati riservati compresi.
- **Regole R-SOCI-1…6** in PHP: socio senza anno nasce non attivo; i
  periodi si aprono e chiudono da soli al cambio di «Attivo»; anno di
  associazione e periodi coerenti; magazziniere disattivato col socio;
  socio partecipante non eliminabile, con l'invito a segnarlo non attivo.
- **Periodi di attività** modificabili a mano dagli admin, senza
  sovrapposizioni; avviso se «Attivo» e periodi non tornano.
- **Chi vede i contatti** (policy 40/41, F-05): admin e socio stesso tutto;
  gli altri email e telefono solo se il gruppo li condivide, mai la data di
  nascita. Il socio corregge i propri dati dalla sua scheda.
- La pagina Soci si nasconde agli utenti se la configurazione lo chiede.
- `prove/prova-soci.php`: 85 verifiche via HTTP; funzioni comuni delle
  prove in `prove/comune.php`.

## 0.2.0 — 2026-12-16

Accesso, utenze e permessi. Dettagli e differenze dall'originale in
`docs/ANALISI.md` §8.

- **Installazione dal browser** (`installa.php`): schema, primo
  amministratore e `config.php` in un passo. Controlla i dati dell'admin
  prima di toccare il database, e riprende un tentativo interrotto.
- **Accesso** con email e password (`password_hash`), freno ai tentativi
  falliti (5 per email, 30 per IP, 15 minuti), stesso messaggio per email
  sconosciuta e password sbagliata.
- **Sessione** con solo l'id dell'utente e un'impronta della password: ruolo
  e socio si rileggono a ogni richiesta, quindi revoca, promozione e cambio
  password hanno effetto subito.
- **Cambio password** obbligatorio dopo una password temporanea; quello
  facoltativo chiede la password attuale.
- **Utenze** (solo admin): crea da un socio, reimposta la password, revoca,
  collega il proprio account a un socio. Un admin non può revocare sé stesso.
- **Permessi** di magazzino (`Permessi::ha()`) letti da
  `configurazione_permessi`, mostrati nella pagina iniziale.
- Barriere `.htaccess` su `app/`, `database/`, `docs/`, `prove/`,
  `strumenti/` e su `config.php`.
- `prove/prova-accesso.php`: 70 verifiche via HTTP su un'istanza usa e getta.
- Difetto trovato prima del rilascio: l'hash fittizio per le email
  inesistenti, scritto a mano, non era un bcrypt valido. `password_verify()`
  avrebbe risposto subito, e il tempo di risposta avrebbe rivelato quali
  email hanno un'utenza. Sostituito con un hash vero.

## 0.1.0 — 2026-12-16

- Schema MySQL/MariaDB equivalente a GIC 1.3.4: 23 tabelle, senza trigger,
  viste o procedure.
- Partecipanti in una tabella relazionale al posto degli array.
- Utenti in una sola tabella, pronta per login con `password_hash()`.
- `strumenti/prova_schema.php`: 60 prove sui vincoli.
- `docs/ANALISI.md`: dove finiscono in PHP le 51 regole di accesso, le 27
  funzioni, i 23 trigger e le 10 viste dell'originale.
