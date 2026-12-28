<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: demo/dati-demo.php
 *  Descrizione ..: I dati inventati della demo: soci, magazzino, attività,
 *                  progetti, pianificazione, prima nota, ricevute, note
 *                  spese, organi e riunioni, archivio, scuola. Li usano
 *                  demo/index.php (dal browser) e strumenti/demo.php (da
 *                  riga di comando), su un GIC appena installato.
 *
 *                  Si include avendo a disposizione:
 *                    $base   indirizzo del sito, con la barra finale
 *                    $admin  Browser (prove/Browser.php) sul sito
 *                    $db     PDO sul database del sito
 *                  I dati passano dall'applicazione (via HTTP) dove contano
 *                  le regole: ricevute, rimborsi, iscrizioni, documenti.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.1 2026-12-17  D.Candela  Estratti da strumenti/demo.php (storia precedente: 0.11.0–0.20.0 là).
 *  0.24.0 2026-12-23  D.Candela  Utenza di Giulia, la tesoriera.
 *  0.28.0 2026-12-23  D.Candela  Dati dell'associazione, tipologie di socio e affiliazioni.
 *  0.29.0 2026-12-23  D.Candela  Tipologia a tutti i soci; una quota ancora da incassare.
 *  0.36.0 2026-12-28  D.Candela  Un'uscita con orari, posti e iscritti.
 *  0.37.0 2026-12-28  D.Candela  Contatto di emergenza e scheda di sicurezza.
 *  0.40.0 2026-12-28  D.Candela  Date di ammissione e cessazione, con i periodi di attività.
 * ============================================================================
 */
defined('GIC_DEMO') or exit;

$Y = (int) date('Y');
$P = $Y - 1;
$giorni = static fn(int $n): string => date('Y-m-d', strtotime("-$n days"));

// ------------------------------------------------------------------ soci
$db->exec("UPDATE configurazione_gruppo SET avvio_completato = 1");
$db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
  (1, 'Marco', 'Ferri', 1998, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 1),
  (4, 'Giulia', 'Neri', 2019, 1), (5, 'Paolo', 'Galli', 2005, 1), (6, 'Sara', 'Conti', 2022, 1),
  (7, 'Elena', 'Moretti', 2024, 1), (8, 'Franco', 'Rinaldi', 1985, 0)");
foreach ([1 => '1998-02-14', 2 => '2010-04-09', 3 => '2015-11-20', 4 => '2019-10-03', 5 => '2005-01-28', 6 => '2022-12-02', 7 => '2024-11-15', 8 => '1985-05-04'] as $idS => $dal) {
    $db->exec("UPDATE soci SET data_associazione = '$dal' WHERE id_socio = $idS");
    $db->exec("INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, data_inizio, anno_fine, data_fine) VALUES ($idS, YEAR('$dal'), '$dal', " . ($idS === 8 ? "2012, '2012-12-31'" : 'NULL, NULL') . ')');
}
$db->exec("INSERT INTO soci_riservati (id_socio, email, numero_telefono) VALUES
  (1, 'marco.ferri@example.org', '333 0000001'), (2, 'anna.bianchi@example.org', '333 0000002'), (3, 'luca.verdi@example.org', NULL),
  (4, 'giulia.neri@example.org', NULL), (5, 'paolo.galli@example.org', NULL), (6, 'sara.conti@example.org', NULL)");
// Codici socio, nascita, residenza e codici fiscali (inventati, ma con il carattere di controllo giusto).
require_once dirname(__DIR__) . '/app/lib/CodiceFiscale.php';
$anagrafe = [
    1 => ['Ferri', 'Marco', '1975-04-12', 'M', 'Roma', 'RM', 'H501', 'Via Appia Nuova 120', '00183', 'Roma', 'RM'],
    2 => ['Bianchi', 'Anna', '1990-03-15', 'F', 'Roma', 'RM', 'H501', 'Via dei Volsci 8', '00185', 'Roma', 'RM'],
    3 => ['Verdi', 'Luca', '1996-11-02', 'M', 'Tivoli', 'RM', 'L182', 'Via del Colle 3', '00019', 'Tivoli', 'RM'],
    4 => ['Neri', 'Giulia', '2001-07-21', 'F', 'Rieti', 'RI', 'H282', 'Piazza Vittorio Emanuele 5', '02100', 'Rieti', 'RI'],
    5 => ['Galli', 'Paolo', '1968-01-30', 'M', 'Frosinone', 'FR', 'D810', 'Via Marittima 44', '03100', 'Frosinone', 'FR'],
    6 => ['Conti', 'Sara', '2003-09-09', 'F', 'Roma', 'RM', 'H501', 'Via Tiburtina 900', '00156', 'Roma', 'RM'],
];
$mesi = 'ABCDEHLMPRST';
foreach ($anagrafe as $id => [$cognome, $nomeS, $nascita, $sesso, $luogo, $provN, $belfiore, $ind, $cap, $comune, $prov]) {
    [$a, $m, $g] = array_map('intval', explode('-', $nascita));
    $primi = CodiceFiscale::parte($cognome, false) . CodiceFiscale::parte($nomeS, true) . sprintf('%02d', $a % 100) . $mesi[$m - 1]
           . sprintf('%02d', $g + ($sesso === 'F' ? 40 : 0)) . $belfiore;
    $db->prepare('UPDATE soci_riservati SET data_di_nascita = ?, sesso = ?, luogo_nascita = ?, provincia_nascita = ?, codice_fiscale = ?, indirizzo = ?, cap = ?, comune = ?, provincia = ? WHERE id_socio = ?')
       ->execute([$nascita, $sesso, $luogo, $provN, $primi . CodiceFiscale::controllo($primi), $ind, $cap, $comune, $prov, $id]);
}
$db->exec("UPDATE soci SET codice_socio = LPAD(id_socio, 3, '0')");
// Tesseramenti: SSI l'anno scorso per quasi tutti, quest'anno ancora da rinnovare per alcuni; CAI per due soci.
foreach ([[1, 1, $P, 'SSI-4410'], [2, 1, $P, 'SSI-5521'], [3, 1, $P, 'SSI-6632'], [4, 1, $P, 'SSI-7743'], [5, 1, $P, 'SSI-3301'],
          [1, 1, $Y, 'SSI-4410'], [2, 1, $Y, 'SSI-5521'], [5, 1, $Y, 'SSI-3301'],
          [1, 2, $P, 'CAI-RM-118'], [1, 2, $Y, 'CAI-RM-118'], [4, 2, $P, 'CAI-RI-022']] as [$s, $e, $a, $t]) {
    $db->prepare('INSERT INTO iscrizioni_enti (id_iscrizione, id_socio, id_ente, anno, numero_tessera, categoria, data_rinnovo) VALUES (?, ?, ?, ?, ?, ?, ?)')
       ->execute([bin2hex(random_bytes(16)), $s, $e, $a, $t, $s === 6 ? 'giovane' : 'ordinario', min(date('Y-m-d'), "$a-02-" . sprintf('%02d', 1 + $s * 3))]);
}
$db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@demo.it'");
$hash = password_hash('Demo-Socio-1', PASSWORD_DEFAULT);
$db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES
  ('demo-anna', 'anna@demo.it', '$hash', 'utente', 2, 0), ('demo-luca', 'luca@demo.it', '$hash', 'utente', 3, 0),
  ('demo-giulia', 'giulia@demo.it', '$hash', 'utente', 4, 0)");
$db->exec("INSERT INTO magazzinieri (id_socio, attivo) VALUES (5, 1)");

// -------------------------------------------------------------- magazzino
$db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione, anno_acquisto, lunghezza_corda) VALUES
  ('CRDSTT0602022', 'CRDSTT', 'Beal', 'Spelenium 10', 2022, 2022, 60),
  ('CRDSTT0402019', 'CRDSTT', 'Edelrid', 'Rap Line II', 2019, 2020, 40),
  ('CRDSTT0202024', 'CRDSTT', 'Teufelberger', 'Patron Plus', 2024, NULL, 20),
  ('CRDSTT0402015', 'CRDSTT', 'Beal', 'Antipodes', " . ($Y - 11) . ", " . ($Y - 11) . ", 40), ('CRDSTT0302017', 'CRDSTT', 'Beal', 'Spelenium', " . ($Y - 9) . ", " . ($Y - 9) . ", 30)");
// Vita dal fabbricante: corde e caschi 10 anni (esempio).
$db->exec("UPDATE tipologia_materiale SET vita_anni = 10 WHERE codice_tipologia IN ('CRDSTT', 'DPICSC')");
$db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione, anno_acquisto, forma_moschettone, sicura_moschettone) VALUES
  ('MSCALLPSG2021', 'MSCALL', 'Petzl', 'Attache', 2021, 2021, 'HMS (Pera)', 1),
  ('MSCALLONG2018', 'MSCALL', 'Kong', 'Ovalone', 2018, 2018, 'simmetrico (ovale)', 0)");
$db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione, anno_acquisto, tipo_ancoraggio) VALUES
  ('NCRALLVRL2020', 'NCRALL', 'Raumer', 'Vrillée', 2020, 2020, 'vrillee')");
$db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione, anno_acquisto) VALUES
  ('DPICSCDPI2023', 'DPICSC', 'Kong', 'Scarab', 2023, 2023), ('DPICSCDPI2016', 'DPICSC', 'Petzl', 'Ecrin Roc', 2016, 2016)");
$db->exec("UPDATE materiale SET rottamato = 1, note = 'Calotta incrinata' WHERE codice_articolo = 'DPICSCDPI2016'");
$db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo, pezzi_nuovi, pezzi_rottamati, data_carico, data_scarico) VALUES
  ('dm-10', 'Carico', 'CRDSTT0402015', 2, NULL, '" . ($Y - 11) . "-04-01', NULL), ('dm-11', 'Carico', 'CRDSTT0302017', 2, NULL, '" . ($Y - 9) . "-04-01', NULL),
  ('dm-1', 'Carico', 'CRDSTT0602022', 4, NULL, '2022-03-10', NULL), ('dm-2', 'Carico', 'CRDSTT0402019', 3, NULL, '2020-02-01', NULL),
  ('dm-3', 'Scarico', 'CRDSTT0402019', NULL, 1, NULL, '$P-11-20'), ('dm-4', 'Carico', 'MSCALLPSG2021', 30, NULL, '2021-05-05', NULL),
  ('dm-5', 'Carico', 'MSCALLONG2018', 20, NULL, '2018-04-04', NULL), ('dm-6', 'Carico', 'NCRALLVRL2020', 40, NULL, '2020-06-06', NULL),
  ('dm-7', 'Carico', 'DPICSCDPI2023', 10, NULL, '2023-01-15', NULL), ('dm-8', 'Carico', 'DPICSCDPI2016', 6, NULL, '2016-01-15', NULL),
  ('dm-9', 'Scarico', 'DPICSCDPI2016', NULL, 6, NULL, '$P-09-01')");
$db->exec("UPDATE carico_scarico_magazzino SET motivo_scarico = 'rotto', nota_scarico = 'Guaina tagliata su uno spigolo' WHERE id_carico_scarico_materiale = 'dm-3'");
$db->exec("UPDATE carico_scarico_magazzino SET motivo_scarico = 'scaduto', nota_scarico = 'Calotta incrinata, fine vita' WHERE id_carico_scarico_materiale = 'dm-9'");

// ---------------------------------------------------- attività e progetti
$db->exec("INSERT INTO attivita (id_attivita, data_compilazione, data_attivita, tipo_attivita, topos_attivita, descrizione_attivita, id_socio, organizzatore) VALUES
  ('da-1', '$P-04-12', '$P-04-12', 'Rilievo', 'Grotta del Vento Freddo', 'Rilievo del ramo nord fino al sifone', 1, 'Ferri, Marco'),
  ('da-2', '$P-10-05', '$P-10-05', 'Palestra', 'Palestra di roccia di Sasso Bianco', 'Ripasso delle manovre di progressione', 2, 'Bianchi, Anna'),
  ('da-3', '$Y-03-22', '$Y-03-22', 'Corso', 'Grotta Scuola', 'Uscita del corso di primo livello', 2, 'Bianchi, Anna'),
  ('da-4', '{$giorni(20)}', '{$giorni(20)}', 'Esplorazione', 'Abisso della Faggeta', 'Disostruzione al meandro terminale', 3, 'Verdi, Luca')");
foreach (['da-1' => [1, 3, 5], 'da-2' => [2, 4, 6, 7], 'da-3' => [2, 4, 6, 7, 1], 'da-4' => [3, 5, 1]] as $a => $soci) {
    foreach ($soci as $i => $s) {
        $db->exec("INSERT INTO partecipanti (id_attivita, posizione, id_socio) VALUES ('$a', $i, $s)");
    }
}
$db->exec("INSERT INTO partecipanti (id_attivita, posizione, nome_ospite) VALUES ('da-3', 5, 'Corsista esterno')");
$db->exec("INSERT INTO progetti (id_progetto, data_compilazione, tipo_progetto, topos_progetto, descrizione_progetto, id_socio, organizzatore, data_inizio_progetto, chiuso) VALUES
  ('dp-1', '$Y-04-01', 'Esplorazione/scavo', 'Altopiano della Faggeta', 'Campagna di esplorazione $Y', 3, 'Verdi, Luca', '$Y-04-01', 0),
  ('dp-2', '$P-02-01', 'Rilievo', 'Grotta del Vento Freddo', 'Nuovo rilievo topografico', 1, 'Ferri, Marco', '$P-02-01', 1)");
$db->exec("INSERT INTO partecipanti (id_progetto, posizione, id_socio) VALUES ('dp-1', 0, 3), ('dp-1', 1, 5), ('dp-1', 2, 1), ('dp-2', 0, 1), ('dp-2', 1, 3)");
$db->exec("INSERT INTO uscite_di_progetto (id_uscita, data_compilazione, progetto_padre, data_uscita, tipo_uscita, topos_uscita, id_socio, organizzatore) VALUES
  ('du-1', '$Y-05-10', 'dp-1', '$Y-05-10', 'Esplorazione/scavo', 'Abisso della Faggeta', 3, 'Verdi, Luca'),
  ('du-2', '$Y-09-14', 'dp-1', '$Y-09-14', 'Esplorazione/scavo', 'Pozzo delle Felci', 5, 'Galli, Paolo')");
$db->exec("INSERT INTO partecipanti (id_uscita, posizione, id_socio) VALUES ('du-1', 0, 3), ('du-1', 1, 5), ('du-2', 0, 5), ('du-2', 1, 1)");
$mag = (int) $db->query('SELECT id_magazziniere FROM magazzinieri')->fetchColumn();
$db->exec("INSERT INTO trasferimento_materiale_attivita VALUES ('dt-1', 'da-4', $mag, 3)");
$db->exec("INSERT INTO dettaglio_trasferimento_attivita (id_dettaglio_attivita, id_trasferimento_materiale_attivita, data_trasferimento_materiale, ingresso_uscita, codice_articolo, pezzi_consegnati, pezzi_restituiti) VALUES
  ('dd-1', 'dt-1', '{$giorni(21)}', 'Consegna', 'CRDSTT0602022', 2, 0), ('dd-2', 'dt-1', '{$giorni(21)}', 'Consegna', 'MSCALLPSG2021', 10, 0),
  ('dd-3', 'dt-1', '{$giorni(19)}', 'Riconsegna', 'MSCALLPSG2021', 0, 10)");
$db->exec("INSERT INTO pianificazione (id_pianificazione, data_compilazione, id_socio, data_inizio, tipo, topos, descrizione, stato, priorita, perche_interessante, id_progetto) VALUES
  ('dpi-1', CURDATE(), 3, DATE_ADD(CURDATE(), INTERVAL 10 DAY), 'Esplorazione/scavo', 'Abisso della Faggeta', 'Armo del pozzo nuovo', 'programmata', 'alta', 'Forte corrente d''aria oltre la strettoia', 'dp-1'),
  ('dpi-2', CURDATE(), 2, DATE_ADD(CURDATE(), INTERVAL 40 DAY), 'Corso', 'Grotta Scuola', 'Uscita del corso di secondo livello', 'programmata', 'media', NULL, NULL),
  ('dpi-3', CURDATE(), 1, NULL, 'Ricerca', 'Valle dei Lupi', 'Battuta in superficie', 'da_pianificare', 'bassa', 'Segnalazione di un pastore', NULL)");
$db->exec("UPDATE pianificazione SET ora_inizio = '08:00', ora_fine = '19:30', ritrovo = 'Parcheggio della sede', posti_max = 6, referente = 'Elena Moretti, 333 0000007', allarme_ore = 3, organizzatore = 'Verdi, Luca' WHERE id_pianificazione = 'dpi-1'");
$db->exec("INSERT INTO partecipanti (id_pianificazione, posizione, id_socio, nota) VALUES ('dpi-1', 0, 3, 'Ho 3 posti in auto'), ('dpi-1', 1, 5, NULL)");
$db->exec("UPDATE soci_riservati SET emergenza_nome = 'Marta, sorella', emergenza_telefono = '333 0000013' WHERE id_socio = 3");
$db->exec("INSERT INTO pianificazione_materiale VALUES ('dpm-1', 'dpi-1', 'CRDSTT0602022', 2), ('dpm-2', 'dpi-1', 'NCRALLVRL2020', 12)");

// ------------------------------------------------------------ contabilità
$db->exec("UPDATE contabilita_conti SET saldo_iniziale = 350, data_saldo_iniziale = '$P-01-01' WHERE id_conto = 1");
$db->exec("UPDATE contabilita_conti SET saldo_iniziale = 2400, data_saldo_iniziale = '$P-01-01' WHERE id_conto = 2");
$admin->get('index.php?p=login');
$admin->post('index.php?p=login', ['email' => 'admin@demo.it', 'password' => 'Demo-Admin-1']);
$admin->get('index.php?p=configurazione');
$admin->post('index.php?p=configurazione', ['azione' => 'contabilita', 'firmatario' => 'Il Tesoriere',
    'regime_bollo' => 'esente', 'dicitura_esenzione' => 'Esente da imposta di bollo ai sensi dell\'art. 82, comma 5, del D.Lgs. 117/2017.',
    'soglia_bollo' => '77,47', 'importo_bollo' => '2,00', 'bollo_virtuale' => '', 'testo_liberalita' => 'Erogazione liberale senza controprestazione, a sostegno delle attività istituzionali.']);
$admin->post('index.php?p=configurazione', ['azione' => 'autocertificazioni', 'autocert_attive' => '1', 'autocert_delibera' => "delibera del Consiglio direttivo del 15/01/$Y",
    'autocert_tipologie' => "Carburante per le uscite in grotta\nPedaggi e parcheggi per le uscite\nCarburo per le esplorazioni", 'autocert_limite_giorno' => '10,00', 'autocert_limite_mese' => '150,00']);
$admin->get('index.php?p=associazione-modulo');
$admin->post('index.php?p=associazione-modulo', ['denominazione' => 'Gruppo Speleologico Demo APS', 'codice_fiscale' => '90000000000', 'sede' => 'Via delle Grotte 1, 00100 Roma',
    'iscrizione_runts' => 'RUNTS, sezione APS, rep. n. 0000', 'data_costituzione' => '1985-05-04', 'email' => 'info@example.org', 'pec' => 'pec@example.org', 'telefono' => '06 0000000', 'sito' => 'example.org']);
// Tipologie di socio e affiliazioni: Sara è giovane, Elena onoraria; la SSI è pagata, la federazione è una domanda in corso.
foreach ([[1, 'Ordinario', '40'], [2, 'Giovane', '20'], [3, 'Onorario', '0']] as [$idT, $nomeT, $quotaT]) {
    $admin->post('index.php?p=associazione', ['azione' => 'tipologia', 'id_tipologia' => (string) $idT, 'nome' => $nomeT, 'quota' => $quotaT]);
}
$db->exec('UPDATE soci SET id_tipologia = 1');
$db->exec('UPDATE soci SET id_tipologia = 2 WHERE id_socio = 6');
$db->exec('UPDATE soci SET id_tipologia = 3 WHERE id_socio = 7');
foreach ([['SSI', 'Società Speleologica Italiana', 'attiva', 'D-001', '1998', '120'], ['FSL', 'Federazione Speleologica del Lazio', 'in_corso', '', '', '50']] as [$sigla, $nome, $stato, $codice, $dal, $costo]) {
    $admin->post('index.php?p=affiliazione', ['azione' => 'salva', 'sigla' => $sigla, 'nome' => $nome, 'stato' => $stato, 'codice' => $codice, 'dal_anno' => $dal, 'costo' => $costo, 'note' => '']);
}
$admin->post('index.php?p=affiliazione&id=1', ['azione' => 'paga', 'anno' => (string) $Y, 'importo' => '120', 'data' => "$Y-01-20", 'id_conto' => '2', 'metodo' => 'bonifico']);
$mov = static function (string $tipo, array $d) use ($admin): void {
    $admin->get("index.php?p=contabilita-movimento&tipo=$tipo");
    $admin->post("index.php?p=contabilita-movimento&tipo=$tipo", $d + ['dopo' => 'scheda']);
};
$ric = static function (array $d) use ($admin): void {
    $admin->get('index.php?p=ricevuta-modulo');
    $admin->post('index.php?p=ricevuta-modulo', $d);
};
// Anno precedente, per il confronto nel Modello D.
foreach ([1, 2, 3, 4, 5, 6] as $i => $s) {
    $ric(['tipo' => 'quota', 'id_socio' => (string) $s, 'causale' => "Quota associativa $P", 'data' => "$P-01-" . sprintf('%02d', 10 + $i), 'importo' => $s === 6 ? '20' : '40', 'id_conto' => '1', 'metodo' => 'contanti']);
}
$mov('uscita', ['data' => "$P-02-15", 'importo' => '310', 'voce' => 'U-A2', 'id_conto' => '2', 'metodo' => 'bonifico', 'controparte' => 'Compagnia assicurativa', 'descrizione' => "Assicurazione soci $P"]);
$mov('uscita', ['data' => "$P-03-01", 'importo' => '600', 'voce' => 'U-A3', 'id_conto' => '2', 'metodo' => 'bonifico', 'controparte' => 'Comune', 'descrizione' => "Affitto della sede $P"]);
$ric(['tipo' => 'corso', 'id_socio' => '', 'intestatario' => 'Corsista esterno', 'causale' => 'Iscrizione al corso di primo livello', 'data' => "$P-09-20", 'importo' => '150', 'id_conto' => '2', 'metodo' => 'bonifico']);
$mov('giroconto', ['data' => "$P-12-10", 'importo' => '200', 'id_conto' => '1', 'id_conto_destinazione' => '2', 'descrizione' => 'Versamento contanti in banca']);
// Anno in corso: Paolo (5) deve ancora pagare, Elena (7) è onoraria.
foreach ([1, 2, 3, 4, 6] as $i => $s) {
    $ric(['tipo' => 'quota', 'id_socio' => (string) $s, 'causale' => "Quota associativa $Y", 'data' => "$Y-01-" . sprintf('%02d', 8 + $i), 'importo' => $s === 6 ? '20' : '40', 'id_conto' => '1', 'metodo' => 'contanti']);
}
$mov('uscita', ['data' => "$Y-02-14", 'importo' => '330', 'voce' => 'U-A2', 'id_conto' => '2', 'metodo' => 'bonifico', 'controparte' => 'Compagnia assicurativa', 'descrizione' => "Assicurazione soci $Y"]);
$mov('uscita', ['data' => "$Y-03-01", 'importo' => '600', 'voce' => 'U-A3', 'id_conto' => '2', 'metodo' => 'bonifico', 'controparte' => 'Comune', 'descrizione' => "Affitto della sede $Y"]);
$ric(['tipo' => 'corso', 'id_socio' => '7', 'causale' => 'Iscrizione al corso di primo livello', 'data' => "$Y-03-05", 'importo' => '120', 'id_conto' => '2', 'metodo' => 'bonifico']);
$ric(['tipo' => 'liberalita', 'id_socio' => '', 'intestatario' => 'Rossi Mario', 'codice_fiscale' => 'RSSMRA80A01H501U', 'causale' => 'Contributo per il nuovo rilievo',
      'data' => "$Y-06-18", 'importo' => '250', 'id_conto' => '2', 'metodo' => 'bonifico']);
$mov('entrata', ['data' => "$Y-07-30", 'importo' => '500', 'voce' => 'E-A6', 'id_conto' => '2', 'metodo' => 'bonifico', 'controparte' => 'Regione', 'descrizione' => 'Contributo per la campagna di esplorazione']);
$mov('giroconto', ['data' => "$Y-04-02", 'importo' => '150', 'id_conto' => '1', 'id_conto_destinazione' => '2', 'descrizione' => 'Versamento contanti in banca']);

// ------------------------------------------------------------- note spese
// Rimborsata, con la corda caricata in magazzino.
$admin->get('index.php?p=rimborso-modulo');
$r = $admin->post('index.php?p=rimborso-modulo', ['id_socio' => '3', 'data' => $giorni(30), 'descrizione' => 'Materiale per la campagna di esplorazione', 'righe' => [
    ['data_spesa' => $giorni(32), 'descrizione' => 'Corda statica 20 m', 'importo' => '58,00', 'documento' => 'Fattura 118', 'voce' => 'U-A1', 'codice_articolo' => 'CRDSTT0202024', 'pezzi' => '2'],
    ['data_spesa' => $giorni(31), 'descrizione' => 'Carburo e batterie', 'importo' => '23,50', 'documento' => 'Scontrino 77', 'voce' => 'U-A1'],
]]);
preg_match('/[?&]id=([^&#]+)/', $r['location'], $m);
$admin->get($r['location']);
$admin->post($r['location'], ['azione' => 'rimborsa', 'data' => $giorni(25), 'id_conto' => '2', 'metodo' => 'bonifico']);
// Da approvare e respinta, presentate dai soci.
$anna = new Browser($base);
$anna->get('index.php?p=login');
$anna->post('index.php?p=login', ['email' => 'anna@demo.it', 'password' => 'Demo-Socio-1']);
$anna->get('index.php?p=rimborso-modulo');
$anna->post('index.php?p=rimborso-modulo', ['data' => $giorni(3), 'descrizione' => 'Materiale per il corso', 'righe' => [
    ['data_spesa' => $giorni(4), 'descrizione' => 'Moschettoni con ghiera (5)', 'importo' => '64,50', 'documento' => 'Scontrino 2210', 'codice_articolo' => 'MSCALLPSG2021', 'pezzi' => '5'],
    ['data_spesa' => $giorni(4), 'descrizione' => 'Fotocopie dispense', 'importo' => '18,00', 'documento' => 'Ricevuta 45'],
    ['data_spesa' => $giorni(5), 'descrizione' => 'Benzina per l\'uscita del corso', 'importo' => '9,50', 'tipologia' => 'Carburante per le uscite in grotta'],
    ['data_spesa' => $giorni(6), 'descrizione' => 'Parcheggio alla Grotta Scuola', 'importo' => '4,00', 'tipologia' => 'Pedaggi e parcheggi per le uscite'],
]]);
$luca = new Browser($base);
$luca->get('index.php?p=login');
$luca->post('index.php?p=login', ['email' => 'luca@demo.it', 'password' => 'Demo-Socio-1']);
$luca->get('index.php?p=rimborso-modulo');
$r = $luca->post('index.php?p=rimborso-modulo', ['data' => $giorni(8), 'descrizione' => 'Viaggio', 'righe' => [
    ['data_spesa' => $giorni(9), 'descrizione' => 'Pranzo', 'importo' => '15,00', 'documento' => ''],
]]);
$admin->get($r['location']);
$admin->post($r['location'], ['azione' => 'respingi', 'motivo' => 'Il pranzo non rientra nelle spese rimborsabili']);

// ----------------------------------------------------- organi e riunioni
$ruolo = static fn(int $o, string $n): string => (string) $db->query("SELECT id_ruolo FROM organi_ruoli WHERE id_organo = $o AND nome = '$n'")->fetchColumn();
foreach ([['Presidente', 1], ['Segretario', 2], ['Tesoriere', 4], ['Consigliere', 3], ['Consigliere', 5]] as [$n, $s]) {
    $admin->get('index.php?p=carica-modulo');
    $admin->post('index.php?p=carica-modulo', ['id_ruolo' => $ruolo(1, $n), 'id_socio' => (string) $s, 'dal' => ($Y - 3) . '-04-20', 'al' => '']);
}
$verbalizza = static function (string $id, array $presenze, array $deleghe, array $testi, array $delibere, string $presidente, string $segretario) use ($admin, $db): void {
    $url = 'index.php?p=riunione&id=' . rawurlencode($id);
    $admin->get($url);
    $admin->post($url, ['azione' => 'presenze', 'modo' => array_fill_keys($presenze, 'presente') + array_fill_keys(array_keys($deleghe), 'delega'), 'delegato' => $deleghe]);
    $punti = $db->query("SELECT id_punto FROM riunioni_punti WHERE id_riunione = '$id' ORDER BY posizione")->fetchAll(PDO::FETCH_COLUMN);
    $admin->post($url, ['azione' => 'verbale', 'tenuta_in' => 'prima', 'ora_inizio' => '18:15', 'ora_fine' => '20:30', 'presidente' => $presidente, 'segretario' => $segretario,
        'verbale' => array_combine($punti, $testi), 'delibere' => array_combine($punti, $delibere)]);
};
// Assemblea di aprile: rendiconto ed elezione del direttivo.
$admin->get('index.php?p=riunione-modulo');
$r = $admin->post('index.php?p=riunione-modulo', ['chi' => 'assemblea', 'prima_data' => "$Y-04-17", 'prima_ora' => '18:00', 'seconda_data' => "$Y-04-18", 'seconda_ora' => '18:00',
    'luogo' => 'Sede sociale, via delle Grotte 1', 'punti' => "Approvazione del rendiconto $P\nElezione del Consiglio direttivo e del Collegio dei probiviri\nVarie ed eventuali",
    'note_convocazione' => "Il rendiconto è consultabile in sede dal 1° aprile."]);
preg_match('/[?&]id=([^&#]+)/', $r['location'], $m);
$a1 = rawurldecode($m[1]);
$verbalizza($a1, [1, 2, 3, 4, 5], [6 => '4'], [
    "Il tesoriere illustra il rendiconto $P, chiuso con un avanzo; segue la discussione.",
    'Si procede all\'elezione per alzata di mano sui candidati presentati.',
    'Nessun altro argomento.',
], [
    [['testo' => "Approva il rendiconto $P.", 'favorevoli' => '6', 'contrari' => '0', 'astenuti' => '0', 'esito' => 'approvata']],
    [['testo' => 'Elegge il Consiglio direttivo per il triennio: Bianchi Anna, Ferri Marco, Verdi Luca, Neri Giulia, Galli Paolo; e il Collegio dei probiviri.', 'favorevoli' => '5', 'contrari' => '0', 'astenuti' => '1', 'esito' => 'approvata']],
    [],
], 'Ferri, Marco', 'Bianchi, Anna');
$admin->post('index.php?p=riunione&id=' . rawurlencode($a1), ['azione' => 'elezione', 'id_organo' => '1', 'rinnovo' => '1', 'eletti' => [
    $ruolo(1, 'Presidente') => ['2'], $ruolo(1, 'Vicepresidente') => ['1'], $ruolo(1, 'Segretario') => ['3'], $ruolo(1, 'Tesoriere') => ['4'], $ruolo(1, 'Consigliere') => ['5']]]);
$admin->post('index.php?p=riunione&id=' . rawurlencode($a1), ['azione' => 'elezione', 'id_organo' => '3', 'rinnovo' => '1', 'eletti' => [
    $ruolo(3, 'Presidente') => ['6'], $ruolo(3, 'Proboviro') => ['7']]]);
$admin->post('index.php?p=riunione&id=' . rawurlencode($a1), ['azione' => 'chiudi']);
// Riunione del direttivo, tre settimane fa.
$admin->get('index.php?p=riunione-modulo');
$r = $admin->post('index.php?p=riunione-modulo', ['chi' => 'O1', 'prima_data' => $giorni(21), 'prima_ora' => '21:00', 'luogo' => 'Sede sociale',
    'collegamento' => 'https://meet.example.org/gsdemo', 'punti' => "Programma del corso di introduzione " . ($Y + 1) . "\nAcquisto di nuove corde"]);
preg_match('/[?&]id=([^&#]+)/', $r['location'], $m);
$o1 = rawurldecode($m[1]);
$verbalizza($o1, [1, 2, 3, 4], [], [
    'Si discute il calendario delle lezioni e delle uscite.',
    'Il magazziniere segnala due corde da sostituire.',
], [
    [['testo' => 'Approva il programma del corso, dal 15 marzo, con quota di iscrizione di 150 euro.', 'favorevoli' => '4', 'contrari' => '0', 'astenuti' => '0', 'esito' => 'approvata']],
    [['testo' => 'Autorizza l\'acquisto di due corde statiche da 50 m, fino a 250 euro.', 'favorevoli' => '3', 'contrari' => '0', 'astenuti' => '1', 'esito' => 'approvata']],
], 'Bianchi, Anna', 'Verdi, Luca');
$admin->post('index.php?p=riunione&id=' . rawurlencode($o1), ['azione' => 'chiudi']);
// Prossima assemblea, ancora da tenere.
$admin->get('index.php?p=riunione-modulo');
$admin->post('index.php?p=riunione-modulo', ['chi' => 'assemblea', 'prima_data' => date('Y-m-d', strtotime('+30 days')), 'prima_ora' => '20:00',
    'seconda_data' => date('Y-m-d', strtotime('+31 days')), 'seconda_ora' => '20:30', 'luogo' => 'Sede sociale, via delle Grotte 1',
    'punti' => "Programma delle attività " . ($Y + 1) . "\nQuota associativa " . ($Y + 1) . "\nVarie ed eventuali"]);

// --------------------------------------------------------------- scuola
// Il corso d'autunno dell'anno scorso è concluso (con la palestra del 5 ottobre già tra le attività); quello dell'anno prossimo raccoglie le iscrizioni.
$admin->get('index.php?p=istruttori');
foreach ([[2, 'INS — Istruttore nazionale di speleologia', '2012-06-10', date('Y-m-d', strtotime('+60 days'))], [3, 'IS — Istruttore di speleologia', '2021-05-16', ($Y + 4) . '-05-16'],
          [5, 'IS — Istruttore di speleologia', '2008-05-18', ($Y - 1) . '-12-31'], [5, 'Operatore di soccorso speleologico', '2010-03-01', '']] as [$s, $t, $da, $a]) {
    $admin->post('index.php?p=istruttori', ['id_socio' => (string) $s, 'id_ente' => '1', 'titolo' => $t, 'conseguita' => $da, 'scadenza' => $a, 'note' => '']);
}
$admin->get('index.php?p=corso-modulo');
$r = $admin->post('index.php?p=corso-modulo', ['titolo' => "28° Corso di introduzione alla speleologia", 'livello' => 'Corso di introduzione alla speleologia', 'id_ente' => '1',
    'data_inizio' => "$P-10-01", 'data_fine' => "$P-10-31", 'luogo' => 'Sede sociale, via delle Grotte 1', 'id_direttore' => '2', 'quota' => '180', 'posti' => '12',
    'presenze_minime' => '75', 'stato' => 'in-corso', 'descrizione' => "Sei lezioni teoriche, una palestra e due uscite in grotta.\nAttrezzatura personale fornita dal gruppo."]);
$corso1 = preg_match('/id=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
$admin->get('index.php?p=corso&id=' . rawurlencode($corso1));
foreach ([[3, 'vicedirettore'], [5, 'istruttore'], [4, 'aiuto']] as [$s, $ruolo]) {
    $admin->post('index.php?p=corso&id=' . rawurlencode($corso1), ['azione' => 'istruttore', 'id_socio' => (string) $s, 'ruolo' => $ruolo]);
}
$allieviDemo = [
    ['Davide', 'Russo', 'M', ($P - 15) . '-06-14', 'Roma', 'Marta Russo', '339 1112223', 'idoneo'],
    ['Chiara', 'Marini', 'F', '1999-02-08', 'Viterbo', '', '', 'idoneo'],
    ['Stefano', 'Fabbri', 'M', '1987-10-30', 'Latina', '', '', 'idoneo'],
    ['Matteo', 'Costa', 'M', '2002-12-01', 'Roma', '', '', 'ritirato'],
];
$iscrittiDemo = [];
foreach ($allieviDemo as [$nomeA, $cognomeA, $sessoA, $nascitaA, $luogoA, $genitore, $telGenitore, $esitoA]) {
    $url = 'index.php?p=allievo-modulo&corso=' . rawurlencode($corso1);
    $admin->get($url);
    $r = $admin->post($url, ['nome' => $nomeA, 'cognome' => $cognomeA, 'sesso' => $sessoA, 'data_nascita' => $nascitaA, 'luogo_nascita' => $luogoA, 'codice_fiscale' => '',
        'email' => strtolower("$nomeA.$cognomeA@example.org"), 'telefono' => '347 ' . random_int(1000000, 9999999), 'indirizzo' => '', 'cap' => '', 'comune' => $luogoA, 'provincia' => '',
        'genitore' => $genitore, 'genitore_telefono' => $telGenitore, 'note' => $cognomeA === 'Russo' ? 'Prima esperienza; soffre un po\' il freddo.' : '']);
    $iscrittiDemo[] = [preg_match('/id=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '', $esitoA, $genitore !== ''];
}
$admin->get('index.php?p=corso&id=' . rawurlencode($corso1));
$admin->post('index.php?p=corso&id=' . rawurlencode($corso1), ['azione' => 'iscrivi', 'tipo' => 'socio', 'id_socio' => '7']);
$iscrittiDemo[] = [(string) $db->query("SELECT id_iscritto FROM corsi_iscritti WHERE id_socio = 7")->fetchColumn(), 'idoneo', false];
$lezioniDemo = [
    ['teoria', "$P-10-01", '21:00', 'Presentazione del corso e storia della speleologia', '', ''], ['teoria', "$P-10-03", '21:00', 'Geologia e carsismo', '', ''],
    ['palestra', "$P-10-05", '09:00', 'Progressione su corda in palestra', 'Palestra di Sasso Bianco', 'da-2'], ['teoria', "$P-10-08", '21:00', 'Materiali e tecniche di progressione', '', ''],
    ['grotta', "$P-10-12", '08:00', 'Prima uscita: Grotta Scuola', 'Grotta Scuola', ''], ['teoria', "$P-10-15", '21:00', 'Topografia e rilievo', '', ''],
    ['teoria', "$P-10-22", '21:00', 'Biospeleologia e tutela delle grotte', '', ''], ['grotta', "$P-10-26", '07:30', 'Uscita finale: Abisso della Faggeta', 'Abisso della Faggeta', ''],
];
$assenze = [[], [3], [], [0], [], [3], [1, 3], [3]];
foreach ($lezioniDemo as $n => [$tipo, $data, $ora, $titolo, $luogo, $att]) {
    $url = 'index.php?p=lezione&corso=' . rawurlencode($corso1);
    $admin->get($url);
    $admin->post($url, ['azione' => 'salva', 'tipo' => $tipo, 'data' => $data, 'ora' => $ora, 'titolo' => $titolo, 'luogo' => $luogo, 'id_attivita' => $att, 'note' => '']);
    $lez = (string) $db->query("SELECT id_lezione FROM corsi_lezioni WHERE titolo = " . $db->quote($titolo))->fetchColumn();
    $presenti = [];
    foreach ($iscrittiDemo as $k => [$idI]) {
        if (!in_array($k, $assenze[$n], true) && !($k === 3 && $n >= 4)) {
            $presenti[] = $idI;
        }
    }
    $admin->get('index.php?p=lezione&id=' . rawurlencode($lez));
    $admin->post('index.php?p=lezione&id=' . rawurlencode($lez), ['azione' => 'presenze', 'presenti' => $presenti, 'istruttori' => $tipo === 'teoria' ? ['2', '3'] : ['2', '3', '5', '4']]);
}
foreach ($iscrittiDemo as $k => [$idI, $esitoA, $minore]) {
    $url = 'index.php?p=iscritto&id=' . rawurlencode($idI);
    $admin->get($url);
    $admin->post($url, ['certificato_scadenza' => "$Y-09-30", 'assicurazione_il' => "$P-09-28", 'privacy_il' => "$P-09-28", 'liberatoria_il' => "$P-09-28",
        'genitore_il' => $minore ? "$P-09-28" : '', 'quota' => '180', 'ritirato_il' => $esitoA === 'ritirato' ? "$P-10-14" : '', 'esito' => $esitoA, 'note' => '']);
    if ($k !== 2) {
        $admin->post($url, ['azione' => 'pagamento', 'data' => "$P-10-0" . (1 + $k), 'importo' => $k === 1 ? '100' : '180', 'metodo' => $k % 2 ? 'bonifico' : 'contanti', 'id_conto' => $k % 2 ? '2' : '1']);
    }
}
$db->exec("UPDATE corsi SET stato = 'concluso' WHERE id_corso = " . $db->quote($corso1));
$db->exec("UPDATE corsi_iscritti SET data_iscrizione = '$P-09-20' WHERE id_corso = " . $db->quote($corso1));
$admin->get('index.php?p=corso-modulo');
$r = $admin->post('index.php?p=corso-modulo', ['titolo' => '5° Corso di progressione su corda', 'livello' => 'Corso di progressione su corda', 'id_ente' => '1',
    'data_inizio' => ($Y + 1) . '-03-04', 'data_fine' => ($Y + 1) . '-04-19', 'luogo' => 'Palestra di Sasso Bianco', 'id_direttore' => '3', 'quota' => '120', 'posti' => '8',
    'presenze_minime' => '80', 'stato' => 'iscrizioni', 'descrizione' => 'Per chi ha già frequentato il corso di introduzione.']);
$corso2 = preg_match('/id=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
$admin->get('index.php?p=corso&id=' . rawurlencode($corso2));
$admin->post('index.php?p=corso&id=' . rawurlencode($corso2), ['azione' => 'istruttore', 'id_socio' => '5', 'ruolo' => 'istruttore']);
$admin->post('index.php?p=corso&id=' . rawurlencode($corso2), ['azione' => 'iscrivi', 'tipo' => 'allievo', 'id_allievo' => (string) $db->query("SELECT id_allievo FROM allievi WHERE cognome = 'Marini'")->fetchColumn()]);
$admin->post('index.php?p=corso&id=' . rawurlencode($corso2), ['azione' => 'iscrivi', 'tipo' => 'socio', 'id_socio' => '6']);

// ------------------------------------------------------------- archivio
$pdfDemo = static fn(string $t): string => "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
    . "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj\n"
    . "4 0 obj<</Length " . (strlen($t) + 40) . ">>stream\nBT /F1 18 Tf 60 760 Td (" . $t . ") Tj ET\nendstream endobj\n5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj\n"
    . "trailer<</Root 1 0 R>>\n%%EOF\n";
$cartellaDemo = static fn(string $c): string => (string) $db->query("SELECT id_cartella FROM archivio_cartelle WHERE codice = '$c'")->fetchColumn();
$carica = static function (array $campi, string $nome, string $contenuto, string $tipo = 'application/pdf', string $dove = '') use ($admin): void {
    $url = 'index.php?p=documento-modulo' . $dove;
    $admin->get($url);
    $admin->postFile($url, $campi + ['azione' => 'salva', 'anno' => '', 'data_documento' => '', 'descrizione' => '', 'visibilita' => '', 'collegamento' => '', 'rif_tipo' => '', 'rif_id' => ''],
        'file', $nome, $contenuto, $tipo);
};
$carica(['titolo' => "Verbale firmato assemblea aprile $Y", 'id_cartella' => $cartellaDemo('verbali'), 'data_documento' => "$Y-04-17", 'rif_tipo' => 'riunione', 'rif_id' => $a1,
    'descrizione' => 'Scansione del verbale con le firme di presidente e segretario.'], 'verbale-firmato.pdf', $pdfDemo("Verbale assemblea $Y - firmato"), 'application/pdf', '&rif_tipo=riunione&rif_id=' . rawurlencode($a1));
$carica(['titolo' => 'Statuto sociale', 'id_cartella' => $cartellaDemo('statuto'), 'data_documento' => '2019-05-11',
    'descrizione' => 'Testo approvato dall\'assemblea straordinaria; registrato all\'Agenzia delle Entrate.'], 'statuto.pdf', $pdfDemo('Statuto del Gruppo Speleologico Demo'));
$carica(['titolo' => 'Regolamento della scuola di speleologia', 'id_cartella' => $cartellaDemo('statuto'), 'anno' => (string) ($Y - 1),
    'collegamento' => 'https://drive.google.com/file/d/esempio/view'], 'regolamento.pdf', $pdfDemo('Regolamento della scuola'));
$carica(['titolo' => "Rendiconto $P firmato", 'id_cartella' => $cartellaDemo('contabilita'), 'data_documento' => "$Y-04-17"], 'rendiconto.pdf', $pdfDemo("Rendiconto $P"));
$carica(['titolo' => 'Scheda tecnica Patron Plus', 'id_cartella' => $cartellaDemo('materiale'), 'anno' => '2024', 'rif_tipo' => 'articolo', 'rif_id' => 'CRDSTT0202024'],
    'scheda-patron.pdf', $pdfDemo('Teufelberger Patron Plus - istruzioni'), 'application/pdf', '&rif_tipo=articolo&rif_id=CRDSTT0202024');
$carica(['titolo' => "Certificato medico $Y", 'id_cartella' => $cartellaDemo('soci'), 'data_documento' => "$Y-01-20", 'rif_tipo' => 'socio', 'rif_id' => '2'],
    'certificato.pdf', $pdfDemo('Certificato di idoneita - Bianchi Anna'), 'application/pdf', '&rif_tipo=socio&rif_id=2');
$russo = (string) $db->query("SELECT id_allievo FROM allievi WHERE cognome = 'Russo'")->fetchColumn();
$carica(['titolo' => 'Consenso dei genitori - Russo Davide', 'id_cartella' => $cartellaDemo('soci'), 'data_documento' => "$P-09-28", 'rif_tipo' => 'allievo', 'rif_id' => $russo],
    'consenso.pdf', $pdfDemo('Consenso dei genitori - Russo Davide'), 'application/pdf', '&rif_tipo=allievo&rif_id=' . rawurlencode($russo));
$carica(['titolo' => 'Rilievo Grotta del Cervo', 'id_cartella' => $cartellaDemo('attivita'), 'anno' => (string) $P, 'descrizione' => 'Poligonale Therion del ramo nuovo.'],
    'cervo.th', "encoding utf-8\nsurvey cervo -title \"Grotta del Cervo\"\n  centreline\n    data normal from to length compass clino\n    1 2 5.20 120 -10\n    2 3 7.85 95 -35\n  endcentreline\nendsurvey\n", 'text/plain');

