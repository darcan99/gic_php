<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-soci.php
 *  Descrizione ..: Prova via HTTP delle pagine dei soci: regole R-SOCI-1…6,
 *                  periodi di attività, chi vede i dati riservati (policy
 *                  40/41, F-05), ricerca, filtri ed esportazione CSV.
 *
 *                  Come prova-accesso.php: copia l'applicativo sotto la
 *                  radice web, lo installa su un database usa e getta e lo
 *                  usa via HTTP. Alla fine cancella tutto.
 *
 *                  Uso:
 *                    php prove/prova-soci.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.15.0 2026-12-17  D.Candela  Il CSV dei soci ha il codice socio e, per gli admin, codice fiscale e residenza.
 *  0.25.0 2026-12-23  D.Candela  Frecce della scheda e CSV delle attività del socio.
 *  0.33.0 2026-12-23  D.Candela  Socio nuovo con il suo accesso.
 *  0.40.0 2026-12-28  D.Candela  Data precisa di ammissione e cessazione.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-soci.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];
$anno = (int) date('Y');

/** Testo della pagina come lo legge una persona: senza tag e senza entità. */
function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** L'id del socio dal reindirizzamento alla scheda. */
function idDa(array $r): int
{
    return preg_match('/p=socio&id=(\d+)/', $r['location'], $m) ? (int) $m[1] : 0;
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    copia(dirname(__DIR__), $cartella);
    $admin = new Browser($base);
    $admin->get('installa.php');
    $r = $admin->post('installa.php', ['host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla, 'utente' => $dbUtente,
        'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Grotte Prova', 'email' => 'admin@prova.it',
        'password' => 'Admin-Prova-1', 'conferma' => 'Admin-Prova-1']);
    if (!str_contains($r['corpo'], 'Installazione completata')) {
        throw new RuntimeException('Installazione non riuscita: ' . substr(strip_tags($r['corpo']), 0, 300));
    }
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    echo "Istanza di prova: $base\n";

    // ------------------------------------------------------------------
    echo "\n1. Nuovo socio\n";
    $r = $admin->get('index.php?p=socio-modulo');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'Nuovo socio'), 'l\'admin apre il modulo del nuovo socio', $esito);
    $rossi = ['nome' => 'Mario', 'cognome' => 'Rossi', 'anno_di_associazione' => '2001', 'attivo' => '1',
              'email' => 'mario@prova.it', 'numero_telefono' => '+39 333 1234567', 'data_di_nascita' => '1980-05-17'];

    $r = $admin->post('index.php?p=socio-modulo', ['nome' => ''] + $rossi);
    verifica(str_contains(testo($r), 'Il nome è obbligatorio'), 'nome vuoto: rifiutato', $esito);
    $r = $admin->post('index.php?p=socio-modulo', ['cognome' => '  '] + $rossi);
    verifica(str_contains(testo($r), 'Il cognome è obbligatorio'), 'cognome di soli spazi: rifiutato', $esito);
    $r = $admin->post('index.php?p=socio-modulo', ['anno_di_associazione' => '1949'] + $rossi);
    verifica(str_contains(testo($r), 'dal 1950 in poi'), 'anno di associazione 1949: rifiutato', $esito);
    $r = $admin->post('index.php?p=socio-modulo', ['email' => 'non-email'] + $rossi);
    verifica(str_contains(testo($r), 'email non è valida'), 'email non valida: rifiutata', $esito);
    $r = $admin->post('index.php?p=socio-modulo', ['data_di_nascita' => '1980-02-30'] + $rossi);
    verifica(str_contains(testo($r), 'data di nascita non è valida'), 'data di nascita inesistente (30 febbraio): rifiutata', $esito);
    verifica((int) $uno('SELECT COUNT(*) FROM soci') === 0, '...e nessuno di questi tentativi ha scritto un socio', $esito);
    verifica(str_contains($r['corpo'], 'value="Mario"'), 'dopo un errore il modulo conserva quanto scritto', $esito);

    $r = $admin->post('index.php?p=socio-modulo', $rossi);
    $idRossi = idDa($r);
    verifica($r['stato'] === 302 && $idRossi > 0, 'socio creato, si va alla sua scheda', $esito);
    $per = $db->query("SELECT anno_inizio, anno_fine FROM soci_periodi_attivita WHERE id_socio = $idRossi")->fetchAll();
    verifica(count($per) === 1 && (int) $per[0]['anno_inizio'] === 2001 && $per[0]['anno_fine'] === null,
        'R-SOCI-2: attivo con anno → periodo aperto dal 2001', $esito, json_encode($per));
    $ris = $db->query("SELECT * FROM soci_riservati WHERE id_socio = $idRossi")->fetch();
    verifica($ris && $ris['email'] === 'mario@prova.it' && $ris['data_di_nascita'] === '1980-05-17', 'dati riservati salvati insieme', $esito);
    $r = $admin->get('index.php?p=socio&id=' . $idRossi);
    verifica(str_contains(testo($r), 'Socio creato') && str_contains(testo($r), 'Utenze'), 'messaggio che propone di creare l\'utenza', $esito);

    $r = $admin->post('index.php?p=socio-modulo', ['nome' => 'MARIO', 'cognome' => ' rossi '] + $rossi);
    verifica(str_contains(testo($r), 'Esiste già un socio'), 'stesso nome con maiuscole e spazi diversi: doppione rifiutato', $esito);

    $r = $admin->post('index.php?p=socio-modulo', ['nome' => 'Anna', 'cognome' => 'Bianchi', 'anno_di_associazione' => '',
        'attivo' => '1', 'email' => 'anna@prova.it', 'numero_telefono' => '', 'data_di_nascita' => '']);
    $idBianchi = idDa($r);
    verifica((int) $uno("SELECT attivo FROM soci WHERE id_socio = $idBianchi") === 0, 'R-SOCI-1: senza anno di associazione nasce non attivo, anche se si sceglie «Sì»', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM soci_periodi_attivita WHERE id_socio = $idBianchi") === 0, '...e senza periodo di attività', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Elenco, ricerca, CSV\n";
    $r = $admin->get('index.php?p=soci');
    verifica(str_contains($r['corpo'], 'Rossi, Mario') && !str_contains($r['corpo'], 'Bianchi, Anna'), 'di serie si vedono solo gli attivi', $esito);
    $r = $admin->get('index.php?p=soci&stato=tutti');
    verifica(str_contains($r['corpo'], 'Bianchi, Anna') && str_contains($r['corpo'], 'Rossi, Mario'), '«Tutti» mostra anche i non attivi', $esito);
    $r = $admin->get('index.php?p=soci&stato=non-attivi');
    verifica(str_contains($r['corpo'], 'Bianchi, Anna') && !str_contains($r['corpo'], 'Rossi, Mario'), '«Non attivi» mostra solo quelli', $esito);
    $r = $admin->get('index.php?p=soci&stato=tutti&testo=' . urlencode('anna@prova'));
    verifica(str_contains($r['corpo'], 'Bianchi, Anna') && !str_contains($r['corpo'], 'Rossi, Mario'), 'l\'admin cerca per email', $esito);
    $r = $admin->get('index.php?p=soci&testo=' . urlencode('333 123'));
    verifica(str_contains($r['corpo'], 'Rossi, Mario'), '...e per telefono', $esito);
    $r = $admin->get('index.php?p=soci&testo=ROSSI');
    verifica(str_contains($r['corpo'], 'Rossi, Mario'), 'ricerca senza distinguere maiuscole', $esito);
    $r = $admin->get('index.php?p=soci&testo=' . urlencode('%'));
    verifica(str_contains(testo($r), 'Nessun socio trovato'), 'un «%» cercato vale come testo, non come jolly', $esito);
    $r = $admin->get('index.php?p=soci&anno=2001');
    verifica(str_contains($r['corpo'], 'Rossi, Mario') && str_contains($r['corpo'], '<option value="2001" selected'), 'filtro per anno di associazione', $esito);
    $r = $admin->get('index.php?p=soci&testo=' . urlencode('<script>'));
    verifica(!str_contains($r['corpo'], 'value="<script>"') && str_contains($r['corpo'], '&lt;script&gt;'), 'il testo cercato torna nella pagina con l\'escape', $esito);

    $r = $admin->get('index.php?p=soci-csv&stato=tutti');
    verifica(str_contains($r['intestazioni'], 'Content-Type: text/csv') && str_contains($r['intestazioni'], 'filename="gic_soci_'),
        'CSV: tipo e nome del file', $esito);
    verifica(str_starts_with($r['corpo'], "\u{FEFF}Codice socio;Cognome;Nome;Anno di associazione;Attivo;Email;Telefono;Data di nascita;Codice fiscale;Comune;Provincia;Certificato medico fino al\r\n"),
        'CSV: BOM, punto e virgola, colonne riservate per l\'admin', $esito, substr($r['corpo'], 0, 120));
    verifica(str_contains($r['corpo'], "Rossi;Mario;2001;Sì;mario@prova.it;+39 333 1234567;17/05/1980"), 'CSV: riga di Rossi con data all\'italiana', $esito);
    verifica(str_contains($r['corpo'], "Bianchi;Anna;;No;anna@prova.it;;"), 'CSV: rispetta il filtro (qui «tutti»)', $esito);
    $r = $admin->get('index.php?p=soci-csv');
    verifica(!str_contains($r['corpo'], 'Bianchi'), 'CSV senza filtri: solo gli attivi, come la pagina', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Attivo / non attivo (R-SOCI-2, R-SOCI-5)\n";
    $db->exec("INSERT INTO magazzinieri (id_socio) VALUES ($idRossi)");
    $r = $admin->post("index.php?p=socio-modulo&id=$idRossi", ['attivo' => '0'] + $rossi);
    $r = $admin->get("index.php?p=socio&id=$idRossi");
    verifica(str_contains(testo($r), 'profilo da magazziniere è stato disattivato'), 'disattivato: avviso sul magazziniere', $esito);
    verifica((int) $uno("SELECT attivo FROM magazzinieri WHERE id_socio = $idRossi") === 0, 'R-SOCI-5: il magazziniere è disattivato', $esito);
    $per = $db->query("SELECT anno_inizio, anno_fine FROM soci_periodi_attivita WHERE id_socio = $idRossi")->fetchAll();
    verifica(count($per) === 1 && (int) $per[0]['anno_fine'] === $anno, "il periodo aperto si chiude al $anno", $esito, json_encode($per));

    $admin->post("index.php?p=socio-modulo&id=$idRossi", $rossi);
    $per = $db->query("SELECT anno_inizio, anno_fine FROM soci_periodi_attivita WHERE id_socio = $idRossi")->fetchAll();
    verifica(count($per) === 1 && $per[0]['anno_fine'] === null, 'riattivato nello stesso anno: si riapre lo stesso periodo, non se ne apre un altro', $esito, json_encode($per));
    verifica((int) $uno("SELECT attivo FROM magazzinieri WHERE id_socio = $idRossi") === 0, '...il magazziniere resta disattivato (si riattiva a mano, come prima)', $esito);

    $db->exec("UPDATE soci_periodi_attivita SET anno_fine = 2010 WHERE id_socio = $idRossi");
    $db->exec("UPDATE soci SET attivo = 0 WHERE id_socio = $idRossi");
    $admin->post("index.php?p=socio-modulo&id=$idRossi", $rossi);
    $per = $db->query("SELECT anno_inizio, anno_fine FROM soci_periodi_attivita WHERE id_socio = $idRossi ORDER BY anno_inizio")->fetchAll();
    verifica(count($per) === 2 && (int) $per[1]['anno_inizio'] === $anno && $per[1]['anno_fine'] === null,
        "riattivato dopo anni: nuovo periodo dal $anno", $esito, json_encode($per));

    $r = $admin->post("index.php?p=socio-modulo&id=$idRossi", ['anno_di_associazione' => '2005'] + $rossi);
    verifica(str_contains(testo($r), 'posteriore al primo anno di attività (2001)'), 'R-SOCI-3: anno di associazione dopo il primo periodo: rifiutato', $esito);
    verifica((int) $uno("SELECT anno_di_associazione FROM soci WHERE id_socio = $idRossi") === 2001, '...e niente è cambiato', $esito);

    // ------------------------------------------------------------------
    echo "\n4. Periodi di attività\n";
    $qui = "index.php?p=socio&id=$idRossi";
    $r = $admin->post($qui, ['azione' => 'periodo', 'anno_inizio' => '1999', 'anno_fine' => '2000']);
    verifica(str_contains(testo($r), "non può precedere l'anno di associazione (2001)"), 'R-SOCI-4: periodo prima dell\'associazione: rifiutato', $esito);
    $r = $admin->post($qui, ['azione' => 'periodo', 'anno_inizio' => '2008', 'anno_fine' => '2012']);
    verifica(str_contains(testo($r), 'Si sovrappone al periodo 2001 – 2010'), 'periodo sovrapposto: rifiutato, con il periodo in conflitto', $esito);
    $r = $admin->post($qui, ['azione' => 'periodo', 'anno_inizio' => '2015', 'anno_fine' => '2012']);
    verifica(str_contains(testo($r), 'fine del periodo non può precedere'), 'fine prima dell\'inizio: rifiutato', $esito);
    $r = $admin->post($qui, ['azione' => 'periodo', 'anno_inizio' => '2015', 'anno_fine' => '']);
    verifica(str_contains(testo($r), 'Si sovrappone al periodo ' . $anno . ' – in corso'), 'secondo periodo aperto: rifiutato (si sovrappone a quello in corso)', $esito);
    $r = $admin->post($qui, ['azione' => 'periodo', 'anno_inizio' => '2014', 'anno_fine' => '2016']);
    verifica($r['stato'] === 302, 'periodo 2014–2016 aggiunto', $esito);
    $idP = (int) $uno("SELECT id_periodo FROM soci_periodi_attivita WHERE id_socio = $idRossi AND anno_inizio = 2014");
    $r = $admin->post($qui, ['azione' => 'periodo', 'id_periodo' => (string) $idP, 'anno_inizio' => '2013', 'anno_fine' => '2016']);
    verifica((int) $uno("SELECT anno_inizio FROM soci_periodi_attivita WHERE id_periodo = $idP") === 2013, 'periodo modificato (2013–2016)', $esito);
    $r = $admin->post($qui, ['azione' => 'periodo', 'id_periodo' => (string) $idP, 'anno_inizio' => '2013', 'anno_fine' => '2017']);
    verifica($r['stato'] === 302, 'modificare un periodo non lo fa sovrapporre a sé stesso', $esito);
    $r = $admin->get($qui);
    verifica(preg_match('/2001 – 2010.*2013 – 2017.*' . $anno . ' – in corso/s', testo($r)) === 1, 'la scheda elenca i periodi in ordine', $esito);

    $aperto = (int) $uno("SELECT id_periodo FROM soci_periodi_attivita WHERE id_socio = $idRossi AND anno_fine IS NULL");
    $admin->post($qui, ['azione' => 'elimina-periodo', 'id_periodo' => (string) $aperto]);
    $r = $admin->get($qui);
    verifica(str_contains($r['corpo'], 'data-gic="incoerente"') && str_contains(testo($r), 'risulta attivo ma nessun periodo'),
        'eliminato il periodo in corso: la scheda segnala l\'incoerenza', $esito);
    $admin->post($qui, ['azione' => 'periodo', 'anno_inizio' => (string) $anno, 'anno_fine' => '']);

    $admin->post("index.php?p=socio&id=$idBianchi", ['azione' => 'elimina-periodo', 'id_periodo' => (string) $idP]);
    verifica((int) $uno("SELECT COUNT(*) FROM soci_periodi_attivita WHERE id_periodo = $idP") === 1, 'un periodo non si elimina passando dalla scheda di un altro socio', $esito);

    // ------------------------------------------------------------------
    echo "\n5. Storico nella scheda\n";
    $db->exec("INSERT INTO progetti (id_progetto, tipo_progetto, topos_progetto, data_inizio_progetto, organizzatore, descrizione_progetto)
               VALUES ('p1', 'Esplorazione', 'Grotta Alfa', '2024-03-01', ' rossi, MARIO ', NULL)");
    $db->exec("INSERT INTO attivita (id_attivita, data_attivita, tipo_attivita, topos_attivita, organizzatore)
               VALUES ('a1', '2025-06-01', 'Rilievo', 'Abisso Beta', 'Rossi, Mario'), ('a2', '2023-01-10', 'Corso', 'Palestra', 'Altri')");
    $db->exec("INSERT INTO uscite_di_progetto (id_uscita, progetto_padre, data_uscita, tipo_uscita, topos_uscita, organizzatore)
               VALUES ('u1', 'p1', '2024-04-02', 'Disostruzione', 'Grotta Alfa', 'Altri')");
    $db->exec("INSERT INTO partecipanti (id_attivita, id_socio) VALUES ('a1', $idRossi), ('a2', $idRossi)");
    $db->exec("INSERT INTO partecipanti (id_uscita, id_socio) VALUES ('u1', $idRossi)");
    $r = $admin->get($qui);
    $t = testo($r);
    verifica(str_contains($t, '2024/03/01 Esplorazione Grotta Alfa') && str_contains($t, 'Organizzatore'),
        'progetto organizzato (nome con spazi e maiuscole diversi), con l\'etichetta dell\'originale', $esito);
    verifica(str_contains($t, 'Partecipante e organizzatore'), 'attività in cui organizza e partecipa', $esito);
    verifica(str_contains($t, '2 attività, 1 uscite di progetto'), 'conteggio di attività e uscite', $esito);
    verifica(preg_match('/01\/06\/2025.*02\/04\/2024.*10\/01\/2023/s', $t) === 1, 'storico dal più recente', $esito);
    $r = $admin->get($qui . '&origine=' . urlencode('Uscita di progetto'));
    verifica(str_contains(testo($r), '0 attività, 1 uscite di progetto'), 'filtro «solo uscite»', $esito);
    $r = $admin->get($qui . '&anno=2023');
    verifica(str_contains(testo($r), '1 attività, 0 uscite di progetto'), 'filtro per anno', $esito);
    verifica(str_contains($r['corpo'], 'p=socio-csv&amp;id=' . $idRossi . '&amp;anno=2023'), 'il pulsante CSV porta con sé i filtri', $esito);
    $csvSocio = 'index.php?p=socio-csv&id=' . $idRossi;
    $r = $admin->get($csvSocio);
    verifica(str_starts_with($r['corpo'], "\u{FEFF}Socio;Data;Voce;Tipo;Luogo;Progetto;Ruolo\r\n") && substr_count($r['corpo'], "\r\n") === 3
          && str_contains($r['corpo'], 'Rossi, Mario;01/06/2025;Attività;Rilievo;Abisso Beta;;Partecipante e organizzatore'), 'CSV di attività e uscite del socio', $esito, $r['corpo']);
    $r = $admin->get($csvSocio . '&anno=2023');
    verifica(substr_count($r['corpo'], "\r\n") === 1 && str_contains($r['corpo'], '10/01/2023'), '...filtrato per anno', $esito);
    $r = $admin->get($csvSocio . '&origine=' . urlencode('Uscita di progetto'));
    verifica(substr_count($r['corpo'], "\r\n") === 1 && str_contains($r['corpo'], '02/04/2024'), '...e per voce', $esito);

    $db->exec("INSERT INTO soci (nome, cognome, attivo) VALUES ('Freccia', 'Aa', 1), ('Freccia', 'Zz', 1), ('Freccia', 'Mm', 0)");
    $attivi = array_map('intval', $db->query('SELECT id_socio FROM soci WHERE attivo = 1 ORDER BY label_socio')->fetchAll(PDO::FETCH_COLUMN));
    $giusto = count($attivi) > 2;
    foreach ($attivi as $i => $s) {
        $c = $admin->get('index.php?p=socio&id=' . $s)['corpo'];
        foreach (['prev' => $attivi[$i - 1] ?? null, 'next' => $attivi[$i + 1] ?? null] as $rel => $atteso) {
            $trovato = preg_match('/rel="' . $rel . '" href="index\.php\?p=socio&amp;id=(\d+)"/', $c, $m) === 1 ? (int) $m[1] : null;
            $giusto = $giusto && $trovato === $atteso;
        }
    }
    verifica($giusto, 'frecce: i soci attivi in ordine alfabetico, dal primo all\'ultimo', $esito);
    $db->exec("DELETE FROM soci WHERE nome = 'Freccia'");

    // ------------------------------------------------------------------
    echo "\n6. Eliminazione (R-SOCI-6)\n";
    $r = $admin->post($qui, ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'Il socio Rossi, Mario compare come partecipante in: attività, uscite di progetto'),
        'socio partecipante: non si elimina, e il messaggio dice dove compare', $esito);
    verifica(str_contains($r['corpo'], 'value="non-attivo"'), '...e propone «Segna come non attivo»', $esito);
    $admin->post($qui, ['azione' => 'non-attivo']);
    verifica((int) $uno("SELECT attivo FROM soci WHERE id_socio = $idRossi") === 0, '«Segna come non attivo» funziona', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM soci_periodi_attivita WHERE id_socio = $idRossi AND anno_fine IS NULL") === 0, '...e chiude il periodo', $esito);

    $r = $admin->post('index.php?p=socio-modulo', ['nome' => 'Luca', 'cognome' => 'Verdi', 'anno_di_associazione' => '2020',
        'attivo' => '1', 'email' => '', 'numero_telefono' => '', 'data_di_nascita' => '']);
    $idVerdi = idDa($r);
    $db->exec("INSERT INTO magazzinieri (id_socio) VALUES ($idVerdi)");
    $r = $admin->post("index.php?p=socio&id=$idVerdi", ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'ruolo di magazziniere'), 'socio magazziniere: la chiave esterna ferma l\'eliminazione, con messaggio leggibile', $esito);
    $db->exec("DELETE FROM magazzinieri WHERE id_socio = $idVerdi");
    $r = $admin->post("index.php?p=socio&id=$idVerdi", ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM soci WHERE id_socio = $idVerdi") === 0, 'socio senza legami: eliminato', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM soci_periodi_attivita WHERE id_socio = $idVerdi") === 0
          && (int) $uno("SELECT COUNT(*) FROM soci_riservati WHERE id_socio = $idVerdi") === 0, '...con i suoi periodi e dati riservati', $esito);

    // ------------------------------------------------------------------
    echo "\n7. Utente non admin\n";
    $admin->post("index.php?p=socio-modulo&id=$idRossi", $rossi);   // di nuovo attivo
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => (string) $idBianchi, 'email' => 'anna@prova.it', 'ruolo' => 'utente']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => Browser::passwordTemporanea($r['corpo'])]);
    $anna->get('index.php?p=cambia-password');
    $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Nuova-1', 'conferma' => 'Anna-Nuova-1']);

    $r = $anna->get('index.php?p=soci');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'Rossi, Mario'), 'vede l\'elenco dei soci (pagina_soci_utenti attivo)', $esito);
    verifica(!str_contains($r['corpo'], 'mario@prova.it') && !str_contains($r['corpo'], '<th>Email</th>'), '...senza email né colonne riservate', $esito);
    verifica(!str_contains($r['corpo'], 'Nuovo socio'), '...e senza il pulsante «Nuovo socio»', $esito);
    $r = $anna->get('index.php?p=soci&testo=' . urlencode('mario@prova'));
    verifica(str_contains(testo($r), 'Nessun socio trovato'), 'cercare un\'email non rivela di chi è', $esito);
    $r = $anna->get('index.php?p=soci-csv');
    verifica(str_starts_with($r['corpo'], "\u{FEFF}Codice socio;Cognome;Nome;Anno di associazione;Attivo\r\n") && !str_contains($r['corpo'], 'mario@'), 'CSV senza colonne riservate', $esito);

    $r = $anna->get($qui);
    verifica(str_contains(testo($r), 'li vedono solo gli amministratori') && !str_contains($r['corpo'], 'mario@prova.it'), 'scheda di un altro: contatti nascosti', $esito);
    verifica(!str_contains($r['corpo'], 'Aggiungi periodo') && !str_contains($r['corpo'], 'value="elimina"'), '...senza pulsanti da admin', $esito);
    $db->exec('UPDATE configurazione_gruppo SET contatti_soci_utenti = 1 WHERE id = 1');
    $r = $anna->get($qui);
    verifica(str_contains($r['corpo'], 'mario@prova.it') && str_contains($r['corpo'], '+39 333 1234567'), 'F-05: con i contatti condivisi vede email e telefono', $esito);
    verifica(!str_contains($r['corpo'], '17/05/1980') && !str_contains(testo($r), 'Data di nascita'), '...ma mai la data di nascita', $esito);

    $r = $anna->get("index.php?p=socio&id=$idBianchi");
    verifica(str_contains($r['corpo'], 'Modifica i miei dati'), 'nella propria scheda può modificare i propri dati', $esito);
    $anna->post("index.php?p=socio&id=$idBianchi", ['azione' => 'riservati', 'email' => 'anna.nuova@prova.it', 'numero_telefono' => '06 123', 'data_di_nascita' => '1990-01-02']);
    verifica($uno("SELECT email FROM soci_riservati WHERE id_socio = $idBianchi") === 'anna.nuova@prova.it', '...e li salva (policy 40)', $esito);

    $r = $anna->post($qui, ['azione' => 'riservati', 'email' => 'rubata@prova.it']);
    verifica($r['stato'] === 403 && $uno("SELECT email FROM soci_riservati WHERE id_socio = $idRossi") === 'mario@prova.it', 'POST sui dati di un altro: 403, niente cambiato', $esito, "stato {$r['stato']}");
    $r = $anna->post($qui, ['azione' => 'periodo', 'anno_inizio' => '2002', 'anno_fine' => '2003']);
    verifica($r['stato'] === 403, 'POST di un periodo: 403', $esito, "stato {$r['stato']}");
    $r = $anna->post($qui, ['azione' => 'elimina']);
    verifica($r['stato'] === 403 && (int) $uno("SELECT COUNT(*) FROM soci WHERE id_socio = $idRossi") === 1, 'POST di eliminazione: 403, il socio resta', $esito);
    $r = $anna->get("index.php?p=socio-modulo&id=$idRossi");
    verifica($r['stato'] === 403, 'il modulo del socio non si apre', $esito, "stato {$r['stato']}");
    $r = $anna->post('index.php?p=socio-modulo', ['nome' => 'X', 'cognome' => 'Y'] + $rossi);
    verifica($r['stato'] === 403 && (int) $uno("SELECT COUNT(*) FROM soci WHERE cognome = 'Y'") === 0, '...né crea soci con una POST diretta', $esito);

    $db->exec('UPDATE configurazione_gruppo SET pagina_soci_utenti = 0 WHERE id = 1');
    $r = $anna->get('index.php');
    verifica(!str_contains($r['corpo'], 'p=soci"'), 'pagina dei soci nascosta: sparisce dal menu', $esito);
    $r = $anna->get('index.php?p=soci');
    verifica($r['stato'] === 403, '...e l\'elenco risponde 403', $esito, "stato {$r['stato']}");
    $r = $anna->get('index.php?p=soci-csv');
    verifica($r['stato'] === 403, '...anche il CSV', $esito, "stato {$r['stato']}");
    $r = $anna->get($qui);
    verifica($r['stato'] === 403, '...e la scheda degli altri', $esito, "stato {$r['stato']}");
    $r = $anna->get("index.php?p=socio&id=$idBianchi");
    verifica($r['stato'] === 200, 'la propria scheda si apre sempre', $esito, "stato {$r['stato']}");
    verifica(!str_contains($r['corpo'], 'data-gic="vicini"'), '...senza frecce, che rivelerebbero gli altri nomi', $esito);
    verifica($anna->get('index.php?p=socio-csv&id=' . $idRossi)['stato'] === 403 && $anna->get('index.php?p=socio-csv&id=' . $idBianchi)['stato'] === 200, 'CSV: il proprio sì, quello di un altro 403', $esito);
    $r = $admin->get('index.php?p=soci');
    verifica($r['stato'] === 200, 'l\'admin vede sempre la pagina', $esito);

    // ------------------------------------------------------------------
    echo "\n8. L'admin e il proprio socio\n";
    $admin->post('index.php?p=utenze', ['azione' => 'collega', 'id_socio' => (string) $idRossi]);
    $r = $admin->get($qui);
    verifica(!str_contains($r['corpo'], 'value="elimina"'), 'nella propria scheda l\'admin non ha «Elimina»', $esito);
    $r = $admin->post($qui, ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'Non puoi eliminare il socio collegato alla tua utenza'), '...e la POST diretta è rifiutata', $esito);
    $r = $admin->get('index.php?p=socio&id=999999');
    verifica($r['stato'] === 404, 'socio inesistente: 404', $esito, "stato {$r['stato']}");
    // ------------------------------------------------------------------
    echo "\nSocio nuovo con il suo accesso\n";
    $r = $admin->get('index.php?p=socio-modulo');
    verifica(str_contains($r['corpo'], 'name="accesso"') && preg_match('/name="anno_di_associazione"[^>]*value="' . preg_quote(date('d/m/Y'), '/') . '"/s', $r['corpo']) === 1, 'il modulo propone l\'accesso e l\'anno in corso', $esito);
    $zeta = ['nome' => 'Zeno', 'cognome' => 'Zeta', 'anno_di_associazione' => date('Y'), 'attivo' => '1', 'email' => 'zeno@prova.it', 'numero_telefono' => '', 'data_di_nascita' => '', 'accesso' => '1', 'ruolo' => 'utente'];
    $quanti = static fn(): string => $uno("SELECT COUNT(*) FROM soci WHERE cognome = 'Zeta'") . ':' . $uno("SELECT COUNT(*) FROM utenti WHERE email = 'zeno@prova.it'");
    $r = $admin->post('index.php?p=socio-modulo', ['email' => ''] + $zeta);
    verifica(str_contains(testo($r), 'serve l\'email del socio') && $quanti() === '0:0' && preg_match('/name="accesso" value="1" checked/', $r['corpo']) === 1, 'accesso senza email: non si crea nemmeno il socio, la casella resta', $esito, $quanti());
    $r = $admin->post('index.php?p=socio-modulo', ['email' => 'admin@prova.it'] + $zeta);
    verifica(str_contains(testo($r), 'già usata da un\'altra utenza') && $quanti() === '0:0', 'email di un\'altra utenza: idem', $esito, $quanti());
    $r = $admin->post('index.php?p=socio-modulo', ['ruolo' => 'capo'] + $zeta);
    verifica(str_contains(testo($r), 'Ruolo non valido') && $quanti() === '0:0', 'ruolo inventato: idem', $esito, $quanti());
    $r = $admin->post('index.php?p=socio-modulo', $zeta);
    $password = Browser::passwordTemporanea($r['corpo']);
    verifica($r['stato'] === 200 && $password !== '' && $quanti() === '1:1' && $uno("SELECT u.ruolo FROM utenti u JOIN soci s ON s.id_socio = u.id_socio WHERE s.cognome = 'Zeta'") === 'utente', 'socio e accesso creati, con la password temporanea', $esito, $quanti());
    $zeno = new Browser($base);
    $zeno->get('index.php?p=login');
    $r = $zeno->post('index.php?p=login', ['email' => 'zeno@prova.it', 'password' => $password]);
    verifica($r['stato'] === 302 && str_contains($zeno->get('index.php?p=home')['location'], 'cambia-password'), 'Zeno entra e deve scegliere la sua password', $esito, $r['location']);
    $r = $admin->post('index.php?p=socio-modulo', $zeta);
    verifica($quanti() === '1:1' && Browser::passwordTemporanea($r['corpo']) === '', 'pagina ricaricata: nessun doppione', $esito, $quanti());
    $id = (int) $uno("SELECT id_socio FROM soci WHERE cognome = 'Zeta'");
    verifica(!str_contains($admin->get('index.php?p=socio-modulo&id=' . $id)['corpo'], 'name="accesso"'), 'in modifica la casella non c\'è', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
