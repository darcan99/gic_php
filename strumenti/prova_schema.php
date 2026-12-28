<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: strumenti/prova_schema.php
 *  Descrizione ..: Prova da riga di comando che lo schema di
 *                  database/001_installazione.sql respinga i dati sbagliati
 *                  e accetti quelli giusti. Crea un database usa e getta,
 *                  ci installa lo schema, esegue le prove e lo elimina.
 *
 *                  Uso (mai su un database di produzione):
 *                    php strumenti/prova_schema.php HOST PORTA UTENTE [PASSWORD]
 *                  L'utente deve poter creare ed eliminare database.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0 2026-12-17  D.Candela  Vincoli di 002_contabilita.sql.
 *  0.11.0 2026-12-17  D.Candela  Vincoli di 003_rimborsi.sql.
 *  0.12.0 2026-12-17  D.Candela  Vincoli di 004_autocertificazioni.sql.
 *  0.13.0 2026-12-17  D.Candela  Vincoli di 005_organi.sql.
 *  0.14.0 2026-12-17  D.Candela  Vincoli di 006_email.sql.
 *  0.15.0 2026-12-17  D.Candela  Vincoli di 007_anagrafica.sql.
 *  0.17.0 2026-12-17  D.Candela  Vincoli di 008_magazzino.sql.
 *  0.19.0 2026-12-17  D.Candela  Vincoli di 009_archivio.sql; cronologia rimessa al suo posto.
 *  0.20.0 2026-12-17  D.Candela  Vincoli di 010_scuola.sql.
 *  0.21.0 2026-12-17  D.Candela  Vincoli di 011_drive.sql.
 *  0.23.0 2026-12-23  D.Candela  012_relazioni.sql.
 *  0.24.0 2026-12-23  D.Candela  013_tesoriere.sql.
 *  0.28.0 2026-12-23  D.Candela  014_associazione.sql.
 *  0.36.0 2026-12-28  D.Candela  015_adesioni.sql.
 *  0.37.0 2026-12-28  D.Candela  016_sicurezza.sql.
 *  0.38.0 2026-12-28  D.Candela  017_promemoria.sql.
 *  0.39.0 2026-12-28  D.Candela  018_certificato.sql.
 *  0.40.0 2026-12-28  D.Candela  019_date_socio.sql.
 * ============================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Solo da riga di comando.\n");
}

[$host, $porta, $utente, $password] = array_pad(array_slice($argv, 1), 4, '');
if ($host === '' || $porta === '' || $utente === '') {
    exit("Uso: php strumenti/prova_schema.php HOST PORTA UTENTE [PASSWORD]\n");
}

$nomeDb = 'gic_prova_schema_' . bin2hex(random_bytes(4));
$pdo = new PDO("mysql:host=$host;port=$porta;charset=utf8mb4", $utente, $password, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$pdo->exec("CREATE DATABASE `$nomeDb` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$pdo->exec("USE `$nomeDb`");

$esito = ['ok' => 0, 'ko' => 0];

/** Esegue SQL che deve riuscire. */
function deve_riuscire(PDO $pdo, string $titolo, string $sql, array &$esito): void
{
    try {
        $pdo->exec($sql);
        $esito['ok']++;
        echo "  ok    $titolo\n";
    } catch (PDOException $e) {
        $esito['ko']++;
        echo "  FALLITA  $titolo\n          doveva riuscire: {$e->getMessage()}\n";
    }
}

/** Esegue SQL che deve essere respinto dal database. */
function deve_fallire(PDO $pdo, string $titolo, string $sql, array &$esito): void
{
    try {
        $pdo->exec($sql);
        $esito['ko']++;
        echo "  FALLITA  $titolo\n          il database l'ha accettato\n";
    } catch (PDOException $e) {
        $esito['ok']++;
        echo "  ok    $titolo (respinto)\n";
    }
}

/** Confronta il risultato di una query a un solo valore. */
function deve_valere(PDO $pdo, string $titolo, string $sql, $atteso, array &$esito): void
{
    $valore = $pdo->query($sql)->fetchColumn();
    if ((string) $valore === (string) $atteso) {
        $esito['ok']++;
        echo "  ok    $titolo\n";
    } else {
        $esito['ko']++;
        echo "  FALLITA  $titolo\n          atteso «{$atteso}», trovato «{$valore}»\n";
    }
}

try {
    echo "Installazione dello schema in $nomeDb\n";
    $schema = file_get_contents(__DIR__ . '/../database/001_installazione.sql');
    $schema = preg_replace('/^\s*--.*$/m', '', $schema);
    // \R accetta sia LF sia CRLF (clone su Windows con autocrlf)
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $schema))) as $istruzione) {
        // il SELECT di verifica in fondo allo schema restituisce righe: vanno lette
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, '23 tabelle create',
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 23, $esito);
    deve_valere($pdo, '19 tipologie iniziali', 'SELECT COUNT(*) FROM tipologia_materiale', 19, $esito);

    echo "\nSoci\n";
    deve_riuscire($pdo, 'socio valido',
        "INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione) VALUES (1, 'Mario', 'Rossi', 2001)", $esito);
    deve_valere($pdo, 'label_socio = "Cognome, Nome"', 'SELECT label_socio FROM soci WHERE id_socio = 1', 'Rossi, Mario', $esito);
    deve_fallire($pdo, 'doppione che differisce solo per maiuscole e spazi',
        "INSERT INTO soci (nome, cognome) VALUES ('mario ', ' ROSSI')", $esito);
    deve_fallire($pdo, 'anno di associazione prima del 1950',
        "INSERT INTO soci (nome, cognome, anno_di_associazione) VALUES ('A', 'B', 1949)", $esito);
    deve_riuscire($pdo, 'secondo socio',
        "INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione) VALUES (2, 'Anna', 'Bianchi', 2010)", $esito);
    deve_riuscire($pdo, 'periodo aperto',
        "INSERT INTO soci_periodi_attivita (id_socio, anno_inizio) VALUES (1, 2001)", $esito);
    deve_fallire($pdo, 'secondo periodo aperto per lo stesso socio',
        "INSERT INTO soci_periodi_attivita (id_socio, anno_inizio) VALUES (1, 2005)", $esito);
    deve_riuscire($pdo, 'più periodi chiusi per lo stesso socio',
        "INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, anno_fine) VALUES (1, 1990, 1995), (1, 1996, 1999)", $esito);
    deve_fallire($pdo, 'periodo che finisce prima di iniziare',
        "INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, anno_fine) VALUES (2, 2012, 2011)", $esito);

    echo "\nUtenti\n";
    deve_riuscire($pdo, 'utente collegato a un socio',
        "INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio) VALUES (UUID(), 'a@esempio.it', 'x', 'admin', 1)", $esito);
    deve_fallire($pdo, 'stessa email con maiuscole diverse',
        "INSERT INTO utenti (id_utente, email, password_hash) VALUES (UUID(), 'A@Esempio.IT', 'x')", $esito);
    deve_fallire($pdo, 'secondo utente sullo stesso socio',
        "INSERT INTO utenti (id_utente, email, password_hash, id_socio) VALUES (UUID(), 'b@esempio.it', 'x', 1)", $esito);
    deve_fallire($pdo, 'ruolo inesistente',
        "INSERT INTO utenti (id_utente, email, password_hash, ruolo) VALUES (UUID(), 'c@esempio.it', 'x', 'capo')", $esito);

    echo "\nConfigurazione\n";
    deve_fallire($pdo, 'seconda riga di configurazione', 'INSERT INTO configurazione_gruppo (id) VALUES (2)', $esito);
    deve_fallire($pdo, 'colore non esadecimale',
        "UPDATE configurazione_gruppo SET colore_blu_logo = 'blu' WHERE id = 1", $esito);
    deve_riuscire($pdo, 'colore esadecimale minuscolo',
        "UPDATE configurazione_gruppo SET colore_blu_logo = '#a1b2c3' WHERE id = 1", $esito);
    deve_fallire($pdo, 'livello di permesso inesistente',
        "UPDATE configurazione_permessi SET livello = 'chiunque' WHERE chiave = 'articoli'", $esito);

    echo "\nMagazzino\n";
    deve_fallire($pdo, 'codice tipologia con cifre', "INSERT INTO tipologia_materiale VALUES ('CRD123', 'x')", $esito);
    deve_fallire($pdo, 'codice tipologia di 5 lettere', "INSERT INTO tipologia_materiale VALUES ('CRDXX', 'x')", $esito);
    deve_riuscire($pdo, 'corda',
        "INSERT INTO materiale (codice_articolo, codice_tipologia, anno_fabbricazione, lunghezza_corda) VALUES ('CRD-01', 'CRDSTT', 2020, 40)", $esito);
    deve_fallire($pdo, 'codice articolo doppione con maiuscole diverse',
        "INSERT INTO materiale (codice_articolo, codice_tipologia) VALUES ('crd-01', 'CRDSTT')", $esito);
    deve_riuscire($pdo, 'moschettone con forma in maiuscolo',
        "INSERT INTO materiale (codice_articolo, codice_tipologia, forma_moschettone, sicura_moschettone) VALUES ('MSC-01', 'MSCALL', 'HMS (pera)', 1)", $esito);
    deve_fallire($pdo, 'forma di moschettone inesistente',
        "INSERT INTO materiale (codice_articolo, codice_tipologia, forma_moschettone) VALUES ('MSC-02', 'MSCALL', 'tondo')", $esito);
    deve_fallire($pdo, 'tipo di ancoraggio inesistente',
        "INSERT INTO materiale (codice_articolo, codice_tipologia, tipo_ancoraggio) VALUES ('NCR-01', 'NCRACC', 'chiodo')", $esito);
    deve_fallire($pdo, 'lunghezza negativa',
        "INSERT INTO materiale (codice_articolo, codice_tipologia, lunghezza_corda) VALUES ('CRD-02', 'CRDSTT', -1)", $esito);
    deve_riuscire($pdo, 'carico di 10 pezzi',
        "INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo, pezzi_nuovi) VALUES (UUID(), 'Carico', 'CRD-01', 10)", $esito);
    deve_riuscire($pdo, 'scarico di 3 pezzi',
        "INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo, pezzi_rottamati) VALUES (UUID(), 'Scarico', 'CRD-01', 3)", $esito);
    deve_valere($pdo, 'giacenza calcolata = 7',
        "SELECT SUM(numero_per_giacenza) FROM carico_scarico_magazzino WHERE codice_articolo = 'CRD-01'", 7, $esito);
    deve_fallire($pdo, 'tipologia in uso non eliminabile', "DELETE FROM tipologia_materiale WHERE codice_tipologia = 'CRDSTT'", $esito);
    deve_fallire($pdo, 'articolo con movimenti non eliminabile', "DELETE FROM materiale WHERE codice_articolo = 'CRD-01'", $esito);
    deve_riuscire($pdo, 'il codice articolo si rinomina in cascata',
        "UPDATE materiale SET codice_articolo = 'CRD-001' WHERE codice_articolo = 'CRD-01'", $esito);
    deve_valere($pdo, 'i movimenti seguono il nuovo codice',
        "SELECT COUNT(*) FROM carico_scarico_magazzino WHERE codice_articolo = 'CRD-001'", 2, $esito);

    echo "\nAttività, progetti, partecipanti\n";
    deve_riuscire($pdo, 'progetto', "INSERT INTO progetti (id_progetto, data_inizio_progetto, id_socio) VALUES ('p1', '2024-05-01', 1)", $esito);
    deve_valere($pdo, 'anno_progetto calcolato', "SELECT anno_progetto FROM progetti WHERE id_progetto = 'p1'", 2024, $esito);
    deve_riuscire($pdo, 'attività', "INSERT INTO attivita (id_attivita, data_attivita, id_socio) VALUES ('a1', '2024-06-01', 1)", $esito);
    deve_riuscire($pdo, 'socio e ospite partecipanti',
        "INSERT INTO partecipanti (id_attivita, posizione, id_socio, nome_ospite) VALUES ('a1', 0, 2, NULL), ('a1', 1, NULL, 'Luca Verdi')", $esito);
    deve_fallire($pdo, 'stesso socio due volte nella stessa attività',
        "INSERT INTO partecipanti (id_attivita, id_socio) VALUES ('a1', 2)", $esito);
    deve_fallire($pdo, 'stesso ospite con maiuscole diverse',
        "INSERT INTO partecipanti (id_attivita, nome_ospite) VALUES ('a1', 'LUCA VERDI')", $esito);
    deve_fallire($pdo, 'riga che è socio e ospite insieme',
        "INSERT INTO partecipanti (id_progetto, id_socio, nome_ospite) VALUES ('p1', 1, 'X')", $esito);
    deve_fallire($pdo, 'riga che non è né socio né ospite',
        "INSERT INTO partecipanti (id_progetto) VALUES ('p1')", $esito);
    deve_riuscire($pdo, 'lo stesso socio partecipa anche al progetto',
        "INSERT INTO partecipanti (id_progetto, id_socio) VALUES ('p1', 2)", $esito);
    deve_fallire($pdo, 'socio partecipante non eliminabile', 'DELETE FROM soci WHERE id_socio = 2', $esito);
    deve_riuscire($pdo, 'uscita di progetto', "INSERT INTO uscite_di_progetto (id_uscita, progetto_padre) VALUES ('u1', 'p1')", $esito);
    deve_fallire($pdo, 'progetto con uscite non eliminabile', "DELETE FROM progetti WHERE id_progetto = 'p1'", $esito);

    echo "\nMovimentazione\n";
    deve_riuscire($pdo, 'magazziniere', 'INSERT INTO magazzinieri (id_magazziniere, id_socio) VALUES (1, 1)', $esito);
    deve_riuscire($pdo, 'trasferimento su attività',
        "INSERT INTO trasferimento_materiale_attivita VALUES ('t1', 'a1', 1, 2)", $esito);
    deve_riuscire($pdo, 'consegna 4 e riconsegna 1',
        "INSERT INTO dettaglio_trasferimento_attivita (id_dettaglio_attivita, id_trasferimento_materiale_attivita, ingresso_uscita, codice_articolo, pezzi_consegnati, pezzi_restituiti) VALUES ('d1', 't1', 'Consegna', 'CRD-001', 4, 0), ('d2', 't1', 'Riconsegna', 'CRD-001', 0, 1)", $esito);
    deve_valere($pdo, 'in giro calcolato = 3',
        "SELECT SUM(numero_per_in_giro) FROM dettaglio_trasferimento_attivita WHERE id_trasferimento_materiale_attivita = 't1'", 3, $esito);
    deve_fallire($pdo, 'verso di movimento inesistente',
        "INSERT INTO dettaglio_trasferimento_attivita (id_dettaglio_attivita, id_trasferimento_materiale_attivita, ingresso_uscita) VALUES ('d3', 't1', 'Prestito')", $esito);
    deve_fallire($pdo, 'magazziniere con movimenti non eliminabile', 'DELETE FROM magazzinieri WHERE id_magazziniere = 1', $esito);
    deve_riuscire($pdo, "eliminare l'attività", "DELETE FROM attivita WHERE id_attivita = 'a1'", $esito);
    deve_valere($pdo, '...elimina in cascata trasferimenti e righe',
        "SELECT (SELECT COUNT(*) FROM trasferimento_materiale_attivita) + (SELECT COUNT(*) FROM dettaglio_trasferimento_attivita)", 0, $esito);
    deve_valere($pdo, '...e i suoi partecipanti', "SELECT COUNT(*) FROM partecipanti WHERE id_attivita = 'a1'", 0, $esito);

    echo "\nPianificazione\n";
    deve_fallire($pdo, 'data fine prima della data inizio',
        "INSERT INTO pianificazione (id_pianificazione, data_inizio, data_fine) VALUES ('x1', '2025-02-02', '2025-02-01')", $esito);
    deve_fallire($pdo, 'stato inesistente',
        "INSERT INTO pianificazione (id_pianificazione, stato) VALUES ('x2', 'rimandata')", $esito);
    deve_riuscire($pdo, 'pianificazione legata al progetto',
        "INSERT INTO pianificazione (id_pianificazione, id_progetto) VALUES ('x3', 'p1')", $esito);
    deve_fallire($pdo, 'quantità zero di materiale',
        "INSERT INTO pianificazione_materiale VALUES ('r1', 'x3', 'CRD-001', 0)", $esito);
    deve_fallire($pdo, 'backup con contenuto non JSON',
        "INSERT INTO backup_dati (contenuto) VALUES ('non json')", $esito);
    echo "\nContabilità (002_contabilita.sql)\n";
    foreach (['002_contabilita.sql', '002_contabilita.sql'] as $volta => $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/' . $file));
        foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
            $pdo->query($istruzione)->fetchAll();
        }
    }
    deve_valere($pdo, '27 tabelle; lo script si può ripetere senza danni',
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 27, $esito);
    foreach (['003_rimborsi.sql', '004_autocertificazioni.sql'] as $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/' . $file));
        foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
            $pdo->query($istruzione)->fetchAll();
        }
    }
    deve_valere($pdo, '003_rimborsi.sql: 29 tabelle',
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 29, $esito);
    deve_valere($pdo, 'due conti iniziali, non duplicati', 'SELECT COUNT(*) FROM contabilita_conti', 2, $esito);
    deve_riuscire($pdo, 'entrata valida',
        "INSERT INTO contabilita_movimenti VALUES ('m1', '2026-01-10', 'entrata', 'E-A1', 50, 1, NULL, 'Quota', NULL, NULL, 'contanti', NULL, NULL, NOW(), NOW())", $esito);
    deve_fallire($pdo, 'importo zero',
        "INSERT INTO contabilita_movimenti VALUES ('m2', '2026-01-10', 'entrata', 'E-A1', 0, 1, NULL, 'x', NULL, NULL, NULL, NULL, NULL, NOW(), NOW())", $esito);
    deve_fallire($pdo, 'entrata senza voce',
        "INSERT INTO contabilita_movimenti VALUES ('m3', '2026-01-10', 'entrata', NULL, 5, 1, NULL, 'x', NULL, NULL, NULL, NULL, NULL, NOW(), NOW())", $esito);
    deve_fallire($pdo, 'giroconto sullo stesso conto',
        "INSERT INTO contabilita_movimenti VALUES ('m4', '2026-01-10', 'giroconto', NULL, 5, 1, 1, 'x', NULL, NULL, NULL, NULL, NULL, NOW(), NOW())", $esito);
    deve_fallire($pdo, 'giroconto con una voce',
        "INSERT INTO contabilita_movimenti VALUES ('m5', '2026-01-10', 'giroconto', 'E-A1', 5, 1, 2, 'x', NULL, NULL, NULL, NULL, NULL, NOW(), NOW())", $esito);
    deve_fallire($pdo, 'conto inesistente',
        "INSERT INTO contabilita_movimenti VALUES ('m6', '2026-01-10', 'uscita', 'U-A1', 5, 99, NULL, 'x', NULL, NULL, NULL, NULL, NULL, NOW(), NOW())", $esito);
    $ricevuta = "INSERT INTO ricevute (id_ricevuta, anno, numero, data, tipo, id_movimento, intestatario, importo, causale, metodo, bollo, dati_ente, creata_il)
                 VALUES ('%s', 2026, %d, '2026-01-10', 'quota', 'm1', 'Mario Rossi', 50, 'Quota', 'contanti', 'nessuno', '{}', NOW())";
    deve_riuscire($pdo, 'ricevuta valida', sprintf($ricevuta, 'r1', 1), $esito);
    deve_fallire($pdo, 'due ricevute con lo stesso numero nello stesso anno', sprintf($ricevuta, 'r2', 1), $esito);
    deve_fallire($pdo, 'numero zero', sprintf($ricevuta, 'r3', 0), $esito);
    deve_fallire($pdo, 'conto con movimenti: non si cancella', 'DELETE FROM contabilita_conti WHERE id_conto = 1', $esito);
    deve_riuscire($pdo, 'eliminata l\'entrata, la ricevuta resta', "DELETE FROM contabilita_movimenti WHERE id_movimento = 'm1'", $esito);
    deve_valere($pdo, '...con il legame vuoto', "SELECT COUNT(*) FROM ricevute WHERE id_ricevuta = 'r1' AND id_movimento IS NULL", 1, $esito);
    echo "\nRimborsi (003_rimborsi.sql)\n";
    $pdo->exec("INSERT INTO contabilita_movimenti (id_movimento, data, tipo, voce, importo, id_conto, descrizione, creato_il, modificato_il) VALUES ('m9', '2026-02-01', 'uscita', 'U-A1', 40, 2, 'Corda', NOW(), NOW())");
    deve_fallire($pdo, 'anno di acquisto 1900', "UPDATE materiale SET anno_acquisto = 1900 WHERE codice_articolo = 'CRD-001'", $esito);
    deve_riuscire($pdo, 'articolo con anno e spesa d\'acquisto', "UPDATE materiale SET anno_acquisto = 2026, id_movimento_acquisto = 'm9' WHERE codice_articolo = 'CRD-001'", $esito);
    deve_fallire($pdo, 'spesa d\'acquisto inesistente', "UPDATE materiale SET id_movimento_acquisto = 'nessuno' WHERE codice_articolo = 'CRD-001'", $esito);
    deve_riuscire($pdo, 'nota spese valida', "INSERT INTO note_spese (id_nota, nome_socio, data, stato, creata_il, modificata_il) VALUES ('n1', 'Rossi, Mario', '2026-02-01', 'presentata', NOW(), NOW())", $esito);
    deve_fallire($pdo, 'stato inesistente', "INSERT INTO note_spese (id_nota, nome_socio, data, stato, creata_il, modificata_il) VALUES ('n2', 'x', '2026-02-01', 'pagata', NOW(), NOW())", $esito);
    $spesa = "INSERT INTO note_spese_righe (id_riga, id_nota, posizione, data_spesa, descrizione, importo, codice_articolo, pezzi, id_movimento) VALUES ('%s', 'n1', %d, '2026-02-01', 'Corda', %s, %s, %s, 'm9')";
    deve_riuscire($pdo, 'spesa con articolo', sprintf($spesa, 's1', 0, '40', "'CRD-001'", '1'), $esito);
    deve_fallire($pdo, 'spesa a importo zero', sprintf($spesa, 's2', 1, '0', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'zero pezzi', sprintf($spesa, 's3', 2, '5', "'CRD-001'", '0'), $esito);
    deve_fallire($pdo, 'due spese nella stessa posizione', sprintf($spesa, 's4', 0, '5', 'NULL', 'NULL'), $esito);
    deve_riuscire($pdo, 'eliminata l\'uscita', "DELETE FROM contabilita_movimenti WHERE id_movimento = 'm9'", $esito);
    deve_valere($pdo, '...l\'articolo e la spesa perdono il legame, non i dati', "SELECT (SELECT COUNT(*) FROM materiale WHERE codice_articolo = 'CRD-001' AND id_movimento_acquisto IS NULL AND anno_acquisto = 2026) + (SELECT COUNT(*) FROM note_spese_righe WHERE id_riga = 's1' AND id_movimento IS NULL)", 2, $esito);
    deve_fallire($pdo, 'limite al giorno sopra i 10 €', 'UPDATE contabilita_impostazioni SET autocert_limite_giorno = 10.01', $esito);
    deve_fallire($pdo, 'limite al mese sopra i 150 €', 'UPDATE contabilita_impostazioni SET autocert_limite_mese = 151', $esito);
    deve_valere($pdo, 'limiti predefiniti: quelli di legge', "SELECT CONCAT(autocert_attive, '|', autocert_limite_giorno, '|', autocert_limite_mese) FROM contabilita_impostazioni", '0|10.00|150.00', $esito);
    deve_fallire($pdo, 'spesa autocertificata senza tipologia', sprintf(str_replace('id_movimento)', 'id_movimento, autocertificata)', str_replace(", 'm9')", ", NULL, 1)", $spesa)), 's5', 5, '5', 'NULL', 'NULL'), $esito);
    deve_riuscire($pdo, 'spesa autocertificata con tipologia', "INSERT INTO note_spese_righe (id_riga, id_nota, posizione, data_spesa, descrizione, importo, autocertificata, tipologia) VALUES ('s6', 'n1', 6, '2026-02-01', 'Benzina', 8, 1, 'Carburante')", $esito);
    deve_riuscire($pdo, 'eliminata la nota, via le sue spese', "DELETE FROM note_spese WHERE id_nota = 'n1'", $esito);
    deve_valere($pdo, '...tutte', 'SELECT COUNT(*) FROM note_spese_righe', 0, $esito);
    echo "\nOrgani e riunioni (005_organi.sql)\n";
    foreach (['005_organi.sql', '005_organi.sql'] as $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/' . $file));
        foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
            $pdo->query($istruzione)->fetchAll();
        }
    }
    deve_valere($pdo, '37 tabelle; lo script si può ripetere senza danni',
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 37, $esito);
    deve_valere($pdo, 'tre organi e nove ruoli iniziali, non duplicati', 'SELECT CONCAT((SELECT COUNT(*) FROM organi), \'|\', (SELECT COUNT(*) FROM organi_ruoli))', '3|9', $esito);
    deve_fallire($pdo, 'una seconda riga di impostazioni', 'INSERT INTO organi_impostazioni (id) VALUES (2)', $esito);
    deve_fallire($pdo, 'più di 20 deleghe', 'UPDATE organi_impostazioni SET deleghe_massime = 21', $esito);
    deve_fallire($pdo, 'regola del numero legale inesistente', "UPDATE organi_impostazioni SET quorum_organi = 'tutti'", $esito);
    deve_fallire($pdo, 'due ruoli con lo stesso nome nello stesso organo', "INSERT INTO organi_ruoli (id_organo, nome) VALUES (1, 'Presidente')", $esito);
    $riunione = "INSERT INTO riunioni (id_riunione, tipo, straordinaria, id_organo, libro, prima_convocazione, seconda_convocazione, luogo, anno, numero, creata_il, modificata_il)
                 VALUES ('%s', '%s', %d, %s, '%s', '2026-04-20 18:00', %s, 'Sede', %s, %s, NOW(), NOW())";
    deve_riuscire($pdo, 'assemblea valida', sprintf($riunione, 'a1', 'assemblea', 0, 'NULL', 'A', "'2026-04-21 18:00'", '2026', '1'), $esito);
    deve_fallire($pdo, 'assemblea con un organo', sprintf($riunione, 'a2', 'assemblea', 0, '1', 'A', 'NULL', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'riunione di organo senza organo', sprintf($riunione, 'a3', 'organo', 0, 'NULL', 'O1', 'NULL', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'riunione di organo straordinaria', sprintf($riunione, 'a4', 'organo', 1, '1', 'O1', 'NULL', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'seconda convocazione prima della prima', sprintf($riunione, 'a5', 'assemblea', 0, 'NULL', 'A', "'2026-04-19 18:00'", 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'due verbali con lo stesso numero nel libro e nell\'anno', sprintf($riunione, 'a6', 'assemblea', 0, 'NULL', 'A', 'NULL', '2026', '1'), $esito);
    deve_riuscire($pdo, 'stesso numero in un altro libro', sprintf($riunione, 'a7', 'organo', 0, '1', 'O1', 'NULL', '2026', '1'), $esito);
    deve_fallire($pdo, 'organo con riunioni: non si cancella', 'DELETE FROM organi WHERE id_organo = 1', $esito);
    deve_riuscire($pdo, 'punto all\'ordine del giorno', "INSERT INTO riunioni_punti (id_punto, id_riunione, posizione, titolo) VALUES ('p1', 'a1', 1, 'Rendiconto')", $esito);
    deve_fallire($pdo, 'due punti nella stessa posizione', "INSERT INTO riunioni_punti (id_punto, id_riunione, posizione, titolo) VALUES ('p2', 'a1', 1, 'Altro')", $esito);
    $delibera = "INSERT INTO delibere (id_delibera, id_riunione, id_punto, posizione, libro, anno, numero, testo, favorevoli, esito) VALUES ('%s', 'a1', 'p1', %d, 'A', 2026, %d, 'Approva', %s, '%s')";
    deve_riuscire($pdo, 'delibera valida', sprintf($delibera, 'd1', 1, 1, '10', 'approvata'), $esito);
    deve_fallire($pdo, 'due delibere con lo stesso numero', sprintf($delibera, 'd2', 2, 1, '10', 'approvata'), $esito);
    deve_fallire($pdo, 'voti negativi', sprintf($delibera, 'd3', 3, 2, '-1', 'approvata'), $esito);
    deve_fallire($pdo, 'esito inesistente', sprintf($delibera, 'd4', 4, 3, '1', 'rinviata'), $esito);
    deve_riuscire($pdo, 'presenza valida', "INSERT INTO presenze (id_presenza, id_riunione, id_socio, nome_socio, modo) VALUES ('x1', 'a1', 1, 'Rossi, Mario', 'presente')", $esito);
    deve_fallire($pdo, 'lo stesso socio due volte', "INSERT INTO presenze (id_presenza, id_riunione, id_socio, nome_socio, modo) VALUES ('x2', 'a1', 1, 'Rossi, Mario', 'delega')", $esito);
    $carica = "INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal, al, id_riunione) VALUES ('%s', 1, 1, 'Rossi, Mario', '%s', %s, 'a1')";
    deve_riuscire($pdo, 'carica valida', sprintf($carica, 'c1', '2026-04-20', 'NULL'), $esito);
    deve_fallire($pdo, 'carica che finisce prima di cominciare', sprintf($carica, 'c2', '2026-04-20', "'2026-04-19'"), $esito);
    deve_fallire($pdo, 'ruolo con cariche: non si cancella', 'DELETE FROM organi_ruoli WHERE id_ruolo = 1', $esito);
    echo "\nEmail (006_email.sql)\n";
    foreach (['006_email.sql', '006_email.sql'] as $file) {
        $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/' . $file));
        foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
            $pdo->query($istruzione)->fetchAll();
        }
    }
    deve_valere($pdo, '39 tabelle; lo script si può ripetere senza danni',
        "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 39, $esito);
    deve_valere($pdo, 'invio spento all\'inizio', 'SELECT CONCAT(COUNT(*), MAX(modo)) FROM email_impostazioni', '1spento', $esito);
    deve_fallire($pdo, 'una seconda riga di impostazioni', 'INSERT INTO email_impostazioni (id) VALUES (2)', $esito);
    deve_fallire($pdo, 'porta zero', 'UPDATE email_impostazioni SET smtp_porta = 0', $esito);
    deve_fallire($pdo, 'modo inesistente', "UPDATE email_impostazioni SET modo = 'piccione'", $esito);
    deve_riuscire($pdo, 'invio nel registro', "INSERT INTO email_invii (id_invio, tipo, id_riunione, id_socio, destinatario, oggetto, esito, inviata_il) VALUES ('e1', 'convocazione', 'a1', 1, 'mario@x.it', 'Convocazione', 'inviata', NOW())", $esito);
    deve_fallire($pdo, 'esito inesistente', "INSERT INTO email_invii (id_invio, tipo, destinatario, oggetto, esito, inviata_il) VALUES ('e2', 'prova', 'x@x.it', 'x', 'persa', NOW())", $esito);
    deve_riuscire($pdo, 'eliminata la riunione', "DELETE FROM riunioni WHERE id_riunione = 'a1'", $esito);
    echo "\nAnagrafica e tesseramenti (007_anagrafica.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/007_anagrafica.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, '41 tabelle; SSI e CAI già pronti', "SELECT CONCAT((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()), (SELECT GROUP_CONCAT(sigla ORDER BY posizione) FROM enti))", '41SSI,CAI', $esito);
    deve_riuscire($pdo, 'codice socio', "UPDATE soci SET codice_socio = '001' WHERE id_socio = 1", $esito);
    deve_fallire($pdo, 'lo stesso codice socio due volte', "UPDATE soci SET codice_socio = '001' WHERE id_socio <> 1 LIMIT 1", $esito);
    deve_riuscire($pdo, 'codice fiscale di 16', "INSERT INTO soci_riservati (id_socio, codice_fiscale) VALUES (1, 'RSSMRA85T10H501O') ON DUPLICATE KEY UPDATE codice_fiscale = VALUES(codice_fiscale)", $esito);
    deve_fallire($pdo, 'codice fiscale di 15', "UPDATE soci_riservati SET codice_fiscale = 'RSSMRA85T10H501' WHERE id_socio = 1", $esito);
    deve_riuscire($pdo, 'codice provvisorio di 11 cifre', "UPDATE soci_riservati SET codice_fiscale = '12345678903' WHERE id_socio = 1", $esito);
    $iscr = "INSERT INTO iscrizioni_enti (id_iscrizione, id_socio, id_ente, anno) VALUES ('%s', 1, 1, %d)";
    deve_riuscire($pdo, 'iscrizione SSI', sprintf($iscr, 'i1', 2026), $esito);
    deve_fallire($pdo, 'la stessa iscrizione due volte', sprintf($iscr, 'i2', 2026), $esito);
    deve_fallire($pdo, 'anno 1900', sprintf($iscr, 'i3', 1900), $esito);
    deve_fallire($pdo, 'ente con iscrizioni: non si cancella', 'DELETE FROM enti WHERE id_ente = 1', $esito);
    echo "\nMagazzino (008_magazzino.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/008_magazzino.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_riuscire($pdo, 'vita di 10 anni', "UPDATE tipologia_materiale SET vita_anni = 10 LIMIT 1", $esito);
    deve_fallire($pdo, 'vita di 0 anni', "UPDATE tipologia_materiale SET vita_anni = 0 LIMIT 1", $esito);
    deve_riuscire($pdo, 'scarico con motivo', "INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, pezzi_rottamati, motivo_scarico) VALUES ('m1', 'Scarico', 1, 'perso')", $esito);
    deve_fallire($pdo, 'motivo inesistente', "INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, pezzi_rottamati, motivo_scarico) VALUES ('m2', 'Scarico', 1, 'rubato')", $esito);
    deve_fallire($pdo, 'un carico con motivo', "INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, pezzi_nuovi, motivo_scarico) VALUES ('m3', 'Carico', 1, 'rotto')", $esito);
    echo "\nArchivio (009_archivio.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/009_archivio.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, '43 tabelle; 8 cartelle pronte', "SELECT CONCAT((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()), '-', (SELECT COUNT(*) FROM archivio_cartelle))", '43-8', $esito);
    deve_fallire($pdo, 'codice di cartella con maiuscole', "INSERT INTO archivio_cartelle (codice, nome) VALUES ('Verbali2', 'X')", $esito);
    deve_fallire($pdo, 'lo stesso codice due volte', "INSERT INTO archivio_cartelle (codice, nome) VALUES ('verbali', 'X')", $esito);
    $doc = "INSERT INTO documenti (id_documento, id_cartella, anno, titolo, file_percorso, collegamento, rif_tipo, rif_id) VALUES ('%s', 1, %d, 'T', %s, %s, %s, %s)";
    deve_riuscire($pdo, 'documento con file', sprintf($doc, 'd1', 2026, "'verbali/2026/t-1.pdf'", 'NULL', 'NULL', 'NULL'), $esito);
    deve_riuscire($pdo, 'documento con solo il collegamento, legato a un socio', sprintf($doc, 'd2', 2026, 'NULL', "'https://x.it'", "'socio'", "'1'"), $esito);
    deve_fallire($pdo, 'documento senza file né collegamento', sprintf($doc, 'd3', 2026, 'NULL', 'NULL', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'lo stesso file due volte', sprintf($doc, 'd4', 2026, "'verbali/2026/t-1.pdf'", 'NULL', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'collegamento a metà', sprintf($doc, 'd5', 2026, "'verbali/2026/t-5.pdf'", 'NULL', "'socio'", 'NULL'), $esito);
    deve_fallire($pdo, 'anno 1800', sprintf($doc, 'd6', 1800, "'verbali/1800/t-6.pdf'", 'NULL', 'NULL', 'NULL'), $esito);
    deve_fallire($pdo, 'cartella con documenti: non si cancella', 'DELETE FROM archivio_cartelle WHERE id_cartella = 1', $esito);
    deve_valere($pdo, '...via punti, delibere e presenze; la carica resta senza il legame', "SELECT CONCAT((SELECT COUNT(*) FROM riunioni_punti), (SELECT COUNT(*) FROM delibere), (SELECT COUNT(*) FROM presenze), (SELECT COUNT(*) FROM cariche WHERE id_riunione IS NULL), (SELECT COUNT(*) FROM email_invii WHERE id_riunione IS NULL))", '00011', $esito);
    echo "\nScuola (010_scuola.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/010_scuola.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, '52 tabelle', "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()", 52, $esito);
    deve_riuscire($pdo, 'qualifica con scadenza', "INSERT INTO scuola_qualifiche (id_qualifica, id_socio, titolo, conseguita, scadenza) VALUES ('q1', 1, 'IS', '2020-01-01', '2026-12-31')", $esito);
    deve_fallire($pdo, 'qualifica che scade prima di nascere', "INSERT INTO scuola_qualifiche (id_qualifica, id_socio, titolo, conseguita, scadenza) VALUES ('q2', 1, 'IS', '2020-01-01', '2019-12-31')", $esito);
    deve_riuscire($pdo, 'corso', "INSERT INTO corsi (id_corso, titolo, anno, data_inizio, data_fine, id_direttore, quota, posti) VALUES ('c1', 'Corso', 2026, '2026-03-01', '2026-05-31', 1, 150, 12)", $esito);
    deve_fallire($pdo, 'corso che finisce prima di cominciare', "INSERT INTO corsi (id_corso, titolo, anno, data_inizio, data_fine) VALUES ('c2', 'X', 2026, '2026-03-01', '2026-02-01')", $esito);
    deve_fallire($pdo, 'corso con stato inesistente', "INSERT INTO corsi (id_corso, titolo, anno, data_inizio, stato) VALUES ('c3', 'X', 2026, '2026-03-01', 'sospeso')", $esito);
    deve_fallire($pdo, 'frequenza minima oltre 100', "INSERT INTO corsi (id_corso, titolo, anno, data_inizio, presenze_minime) VALUES ('c4', 'X', 2026, '2026-03-01', 120)", $esito);
    deve_riuscire($pdo, 'istruttore del corso', "INSERT INTO corsi_istruttori (id_corso, id_socio, ruolo) VALUES ('c1', 2, 'istruttore')", $esito);
    deve_riuscire($pdo, 'allievo esterno', "INSERT INTO allievi (id_allievo, nome, cognome, codice_fiscale) VALUES ('a1', 'Luca', 'Verdi', 'VRDLCU90A01H501X')", $esito);
    deve_fallire($pdo, 'lo stesso codice fiscale due volte', "INSERT INTO allievi (id_allievo, nome, cognome, codice_fiscale) VALUES ('a2', 'L', 'V', 'VRDLCU90A01H501X')", $esito);
    deve_riuscire($pdo, 'iscritto esterno', "INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_allievo, data_iscrizione) VALUES ('i1', 'c1', 'a1', '2026-02-01')", $esito);
    deve_riuscire($pdo, 'iscritto socio', "INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_socio, data_iscrizione) VALUES ('i2', 'c1', 2, '2026-02-01')", $esito);
    deve_fallire($pdo, 'iscritto né socio né allievo', "INSERT INTO corsi_iscritti (id_iscritto, id_corso, data_iscrizione) VALUES ('i3', 'c1', '2026-02-01')", $esito);
    deve_fallire($pdo, 'iscritto socio e allievo insieme', "INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_allievo, id_socio, data_iscrizione) VALUES ('i4', 'c1', 'a1', 1, '2026-02-01')", $esito);
    deve_fallire($pdo, 'lo stesso allievo due volte nel corso', "INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_allievo, data_iscrizione) VALUES ('i5', 'c1', 'a1', '2026-02-02')", $esito);
    deve_riuscire($pdo, 'lezione e presenza', "INSERT INTO corsi_lezioni (id_lezione, id_corso, tipo, data, titolo) VALUES ('l1', 'c1', 'grotta', '2026-03-15', 'Grotta'); INSERT INTO corsi_presenze (id_lezione, id_iscritto) VALUES ('l1', 'i1')", $esito);
    deve_fallire($pdo, 'lezione di tipo inesistente', "INSERT INTO corsi_lezioni (id_lezione, id_corso, tipo, data, titolo) VALUES ('l2', 'c1', 'piscina', '2026-03-15', 'X')", $esito);
    deve_riuscire($pdo, 'pagamento con ricevuta', "INSERT INTO corsi_pagamenti (id_ricevuta, id_iscritto) VALUES ('r1', 'i1')", $esito);
    deve_fallire($pdo, 'un iscritto che ha pagato non si cancella', "DELETE FROM corsi_iscritti WHERE id_iscritto = 'i1'", $esito);
    deve_fallire($pdo, 'un socio istruttore non si cancella', "DELETE FROM soci WHERE id_socio = 2", $esito);
    deve_riuscire($pdo, 'documento collegato a un allievo', sprintf($doc, 'd7', 2026, "'soci/2026/cert.pdf'", 'NULL', "'allievo'", "'a1'"), $esito);
    deve_riuscire($pdo, 'il corso si cancella: via lezioni, presenze, istruttori, iscritti e pagamenti', "DELETE FROM corsi_pagamenti; DELETE FROM corsi WHERE id_corso = 'c1'", $esito);
    deve_valere($pdo, '...e l\'allievo resta', "SELECT CONCAT((SELECT COUNT(*) FROM corsi_lezioni), (SELECT COUNT(*) FROM corsi_presenze), (SELECT COUNT(*) FROM corsi_istruttori), (SELECT COUNT(*) FROM corsi_iscritti), (SELECT COUNT(*) FROM allievi))", '00001', $esito);
    echo "\nSpecchio su Drive (011_drive.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/011_drive.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, '56 tabelle; una riga di impostazioni', "SELECT CONCAT((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()), '-', (SELECT COUNT(*) FROM drive_impostazioni))", '56-1', $esito);
    deve_fallire($pdo, 'una seconda riga di impostazioni', 'INSERT INTO drive_impostazioni (id) VALUES (2)', $esito);
    deve_riuscire($pdo, 'cartella «verbali» e «Verbali» sono diverse', "INSERT INTO drive_cartelle VALUES ('archivio', 'verbali', 'x1'), ('archivio', 'Verbali', 'x2'), ('riservati', 'verbali', 'x3')", $esito);
    deve_fallire($pdo, 'radice inesistente', "INSERT INTO drive_cartelle VALUES ('pubblica', 'verbali', 'x4')", $esito);
    deve_riuscire($pdo, 'file inviato', "INSERT INTO drive_file VALUES ('d1', 'f1', 'x1', 'Verbale.pdf', REPEAT('a', 64), NOW())", $esito);
    deve_fallire($pdo, 'lo stesso file di Drive per due documenti', "INSERT INTO drive_file VALUES ('d2', 'f1', 'x1', 'Altro.pdf', REPEAT('b', 64), NOW())", $esito);
    deve_riuscire($pdo, 'in coda', "INSERT INTO drive_coda (id_documento, prossimo, accodato_il) VALUES ('d1', NOW(), NOW(6))", $esito);
    deve_fallire($pdo, 'byte inviati negativi', "UPDATE drive_coda SET inviati = -1", $esito);
    echo "\nChi modifica le relazioni (012_relazioni.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/012_relazioni.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'di serie ognuno modifica solo le proprie', 'SELECT relazioni_solo_proprie FROM configurazione_gruppo', '1', $esito);
    echo "\nTesoriere (013_tesoriere.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/013_tesoriere.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'gestisce la contabilità solo il ruolo Tesoriere', 'SELECT GROUP_CONCAT(nome) FROM organi_ruoli WHERE contabilita = 1', 'Tesoriere', $esito);
    echo "\nDati associativi (014_associazione.sql)\n";
    $sociPrima = (int) $pdo->query('SELECT COUNT(*) FROM soci')->fetchColumn();
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/014_associazione.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, '60 tabelle; tre tipologie', "SELECT CONCAT((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()), '-', (SELECT COUNT(*) FROM tipologie_socio))", '60-3', $esito);
    deve_valere($pdo, 'i soci che c\'erano diventano ordinari', 'SELECT COUNT(*) FROM soci WHERE id_tipologia = 1', (string) $sociPrima, $esito);
    deve_valere($pdo, 'le ricevute delle quote hanno l\'anno; le altre no', "SELECT COUNT(*) FROM ricevute WHERE (tipo = 'quota') <> (anno_quota <=> anno)", '0', $esito);
    deve_fallire($pdo, 'quota negativa', "INSERT INTO tipologie_socio (nome, quota) VALUES ('X', -1)", $esito);
    deve_fallire($pdo, 'una tipologia con dei soci non si cancella', 'DELETE FROM tipologie_socio WHERE id_tipologia = 1', $esito);
    deve_fallire($pdo, 'due affiliazioni allo stesso ente', "INSERT INTO affiliazioni (sigla, nome) VALUES ('SSI', 'A'), ('SSI', 'B')", $esito);
    echo "\nAdesioni (015_adesioni.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/015_adesioni.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'ancora 60 tabelle', 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()', '60', $esito);
    deve_riuscire($pdo, 'uscita con posti', "INSERT INTO pianificazione (id_pianificazione, topos, stato, posti_max) VALUES ('ade-1', 'X', 'da_pianificare', 5)", $esito);
    deve_fallire($pdo, 'zero posti', "UPDATE pianificazione SET posti_max = 0 WHERE id_pianificazione = 'ade-1'", $esito);
    deve_riuscire($pdo, 'un invito nel registro', "INSERT INTO email_invii (id_invio, tipo, destinatario, oggetto, esito, inviata_il) VALUES ('ade-i', 'invito', 'a@b.it', 'X', 'inviata', NOW())", $esito);
    echo "\nScheda di sicurezza (016_sicurezza.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/016_sicurezza.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'ancora 60 tabelle', 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()', '60', $esito);
    deve_riuscire($pdo, 'tre ore di margine', "UPDATE pianificazione SET allarme_ore = 3 WHERE id_pianificazione = 'ade-1'", $esito);
    deve_fallire($pdo, 'zero ore di margine', "UPDATE pianificazione SET allarme_ore = 0 WHERE id_pianificazione = 'ade-1'", $esito);
    echo "\nPromemoria (017_promemoria.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/017_promemoria.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'ancora 60 tabelle', 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()', '60', $esito);
    deve_valere($pdo, 'nascono spenti', 'SELECT pro_quota + pro_tessera + pro_scadenze + pro_riunioni FROM email_impostazioni', '0', $esito);
    deve_riuscire($pdo, 'un promemoria nel registro', "INSERT INTO email_invii (id_invio, tipo, destinatario, oggetto, esito, inviata_il, chiave) VALUES ('pro-i', 'promemoria', 'a@b.it', 'X', 'inviata', NOW(), 'quota:2027:1')", $esito);
    echo "\nCertificato medico (018_certificato.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/018_certificato.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'ancora 60 tabelle; di serie non è richiesto', "SELECT CONCAT((SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()), '-', (SELECT certificato_richiesto FROM configurazione_gruppo))", '60-0', $esito);
    deve_valere($pdo, 'nessun socio nasce con una scadenza', 'SELECT COUNT(*) FROM soci_riservati WHERE certificato_scadenza IS NOT NULL', '0', $esito);
    echo "\nDate di ammissione e cessazione (019_date_socio.sql)\n";
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(__DIR__ . '/../database/019_date_socio.sql'));
    foreach (array_filter(array_map('trim', preg_split('/;\s*\R/', $sql))) as $istruzione) {
        $pdo->query($istruzione)->fetchAll();
    }
    deve_valere($pdo, 'i soci di prima restano con il solo anno', 'SELECT COUNT(*) FROM soci WHERE data_associazione IS NOT NULL', '0', $esito);
    deve_riuscire($pdo, 'un socio con il giorno', "INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, data_associazione) VALUES (900, 'Data', 'Prova', 2015, '2015-03-12')", $esito);
    deve_fallire($pdo, 'giorno e anno discordi', 'UPDATE soci SET anno_di_associazione = 2014 WHERE id_socio = 900', $esito);
    deve_riuscire($pdo, 'un periodo con le date', "INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, data_inizio, anno_fine, data_fine) VALUES (900, 2015, '2015-03-12', 2015, '2015-10-01')", $esito);
    deve_fallire($pdo, 'fine prima dell\'inizio', "UPDATE soci_periodi_attivita SET data_fine = '2015-01-01' WHERE id_socio = 900", $esito);
    deve_fallire($pdo, 'data di fine senza anno', 'UPDATE soci_periodi_attivita SET anno_fine = NULL WHERE id_socio = 900', $esito);
} finally {
    $pdo->exec("DROP DATABASE IF EXISTS `$nomeDb`");
}

echo "\n{$esito['ok']} prove riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
