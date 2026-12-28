<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-scuola.php
 *  Descrizione ..: Prova della scuola di speleologia (R-SCU-1…11) su
 *                  un'istanza vera: l'admin crea il corso e nomina il
 *                  direttore, il direttore iscrive soci e allievi esterni,
 *                  gli istruttori segnano le presenze, l'admin registra le
 *                  quote con ricevuta; requisiti, esito, attestato,
 *                  qualifiche, allievo che diventa socio, copia e ripristino.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.32.0 2026-12-23  D.Candela  Esiti di fine corso in blocco (R-SCU-12).
 *  0.34.0 2026-12-23  D.Candela  Attività creata dalla lezione (R-SCU-13).
 *  0.37.0 2026-12-28  D.Candela  Il genitore dell'allievo come contatto di emergenza.
 * ============================================================================
 *
 *  Uso: php prove/prova-scuola.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-scuola.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function errore(array $r): string
{
    return preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    copia(dirname(__DIR__), $cartella);
    $admin = new Browser($base);
    $admin->get('installa.php');
    $r = $admin->post('installa.php', ['host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla, 'utente' => $dbUtente,
        'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Grotte Prova', 'email' => 'admin@prova.it',
        'password' => 'Admin-Prova-1', 'conferma' => 'Admin-Prova-1']);
    if (!str_contains($r['corpo'], 'Installazione completata')) {
        throw new RuntimeException('Installazione non riuscita');
    }
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    echo "Istanza di prova: $base\n";
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 1');
    $db->exec("INSERT INTO soci (id_socio, codice_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, '001', 'Mario', 'Rossi', 2000, 1), (2, '002', 'Anna', 'Bianchi', 2010, 1), (3, '003', 'Luca', 'Verdi', 2015, 1), (4, '004', 'Sara', 'Neri', 2024, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $utenti = [];
    foreach ([['u-anna', 'anna', 2], ['u-luca', 'luca', 3], ['u-sara', 'sara', 4]] as [$idU, $nome, $socio]) {
        $hash = password_hash('Socio-Prova-1', PASSWORD_DEFAULT);
        $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('$idU', '$nome@prova.it', '$hash', 'utente', $socio, 0)");
    }
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    foreach (['anna', 'luca', 'sara'] as $nome) {
        $$nome = new Browser($base);
        $$nome->get('index.php?p=login');
        $$nome->post('index.php?p=login', ['email' => "$nome@prova.it", 'password' => 'Socio-Prova-1']);
    }

    // ------------------------------------------------------------------
    echo "\n1. Il corso: lo crea l'admin, lo gestisce il direttore\n";
    $r = $sara->get('index.php?p=corsi');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'href="index.php?p=corsi"') && !str_contains($r['corpo'], 'href="index.php?p=allievi"') && str_contains($r['corpo'], 'data-gic="nessun-corso"'),
        'ogni socio apre i corsi dal menu; la voce Allievi no', $esito);
    verifica($anna->get('index.php?p=corso-modulo')['stato'] === 403, 'un socio non crea un corso', $esito);
    $corsoDati = ['titolo' => '30° Corso di introduzione alla speleologia', 'livello' => 'Corso di introduzione alla speleologia', 'id_ente' => '',
                  'data_inizio' => '2026-09-01', 'data_fine' => '2026-11-30', 'luogo' => 'Sede del gruppo', 'id_direttore' => '2', 'quota' => '150',
                  'posti' => '3', 'presenze_minime' => '75', 'stato' => 'iscrizioni', 'descrizione' => 'Sei lezioni e quattro uscite.'];
    $admin->get('index.php?p=corso-modulo');
    $r = $admin->post('index.php?p=corso-modulo', ['data_fine' => '2026-08-01'] + $corsoDati);
    verifica(str_contains(errore($r), 'finire prima di cominciare'), 'un corso che finisce prima di cominciare: respinto', $esito, errore($r));
    $r = $admin->post('index.php?p=corso-modulo', $corsoDati);
    $c = (string) $uno('SELECT id_corso FROM corsi');
    verifica($r['stato'] === 302 && $c !== '' && (int) $uno('SELECT anno FROM corsi') === 2026 && (int) $uno('SELECT id_direttore FROM corsi') === 2, 'l\'admin crea il corso e nomina Anna direttrice', $esito, errore($r));
    $anna->get('index.php?p=corso-modulo&id=' . $c);
    $r = $anna->post('index.php?p=corso-modulo&id=' . $c, ['id_direttore' => '3', 'luogo' => 'Palestra comunale'] + $corsoDati);
    verifica($r['stato'] === 302 && (int) $uno('SELECT id_direttore FROM corsi') === 2 && $uno('SELECT luogo FROM corsi') === 'Palestra comunale', 'la direttrice modifica il corso, ma non cambia il direttore', $esito, errore($r));
    verifica($luca->get('index.php?p=corso-modulo&id=' . $c)['stato'] === 403, 'un altro socio non modifica il corso', $esito);
    $anna->get('index.php?p=corso&id=' . $c);
    $r = $anna->post('index.php?p=corso&id=' . $c, ['azione' => 'istruttore', 'id_socio' => '3', 'ruolo' => 'istruttore']);
    verifica($r['stato'] === 302 && (int) $uno('SELECT COUNT(*) FROM corsi_istruttori WHERE id_socio = 3') === 1, 'la direttrice nomina Luca istruttore', $esito, errore($r));
    $r = $anna->post('index.php?p=corso&id=' . $c, ['azione' => 'istruttore', 'id_socio' => '2', 'ruolo' => 'aiuto']);
    verifica(str_contains(errore($r), 'già il direttore'), '...non sé stessa', $esito, errore($r));
    $r = $luca->get('index.php?p=corsi');
    verifica(str_contains($r['corpo'], 'href="index.php?p=allievi"'), 'all\'istruttore compare la voce Allievi', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Allievi e iscrizioni\n";
    $allievo = ['nome' => 'Giulio', 'cognome' => 'Gialli', 'sesso' => 'M', 'data_nascita' => '2012-05-01', 'luogo_nascita' => 'Roma', 'codice_fiscale' => 'ABCDEF12G34H567I',
                'email' => 'genitori@esempio.it', 'telefono' => '', 'indirizzo' => '', 'cap' => '', 'comune' => 'Roma', 'provincia' => 'RM',
                'genitore' => 'Paola Gialli', 'genitore_telefono' => '333 1234567', 'note' => 'Allergico alle api'];
    $anna->get('index.php?p=allievo-modulo&corso=' . $c);
    $r = $anna->post('index.php?p=allievo-modulo&corso=' . $c, $allievo);
    verifica(errore($r) !== '' && (int) $uno('SELECT COUNT(*) FROM allievi') === 0, 'codice fiscale sbagliato: respinto', $esito, errore($r));
    $r = $anna->post('index.php?p=allievo-modulo&corso=' . $c, ['codice_fiscale' => ''] + $allievo);
    $a1 = (string) $uno("SELECT id_allievo FROM allievi WHERE cognome = 'Gialli'");
    $i1 = (string) $uno("SELECT id_iscritto FROM corsi_iscritti WHERE id_allievo = " . $db->quote($a1));
    verifica($r['stato'] === 302 && $i1 !== '' && str_contains($r['location'], 'p=iscritto') && $uno("SELECT quota FROM corsi_iscritti WHERE id_iscritto = '$i1'") === '150.00',
        'la direttrice registra un allievo e lo iscrive: quota del corso', $esito, errore($r));
    $anna->get('index.php?p=corso&id=' . $c);
    $r = $anna->post('index.php?p=corso&id=' . $c, ['azione' => 'iscrivi', 'tipo' => 'socio', 'id_socio' => '4']);
    $i2 = (string) $uno('SELECT id_iscritto FROM corsi_iscritti WHERE id_socio = 4');
    verifica($r['stato'] === 302 && $i2 !== '', 'iscrive la socia Sara', $esito, errore($r));
    $r = $anna->post('index.php?p=corso&id=' . $c, ['azione' => 'iscrivi', 'tipo' => 'socio', 'id_socio' => '4']);
    verifica(str_contains(errore($r), 'già iscritto'), '...una volta sola', $esito, errore($r));
    $anna->get('index.php?p=allievo-modulo&corso=' . $c);
    $r = $anna->post('index.php?p=allievo-modulo&corso=' . $c, ['nome' => 'Elena', 'cognome' => 'Blu', 'data_nascita' => '1995-02-03', 'codice_fiscale' => '', 'genitore' => ''] + $allievo);
    $a2 = (string) $uno("SELECT id_allievo FROM allievi WHERE cognome = 'Blu'");
    $anna->get('index.php?p=allievo-modulo&corso=' . $c);
    $r = $anna->post('index.php?p=allievo-modulo&corso=' . $c, ['nome' => 'Pietro', 'cognome' => 'Rosa', 'data_nascita' => '1990-01-01', 'codice_fiscale' => ''] + $allievo);
    verifica(str_contains(errore($r), 'pieno') && (int) $uno("SELECT COUNT(*) FROM allievi WHERE cognome = 'Rosa'") === 0, 'tre posti: il quarto non entra, e l\'allievo non resta a metà', $esito, errore($r));
    $r = $luca->get('index.php?p=corso&id=' . $c);
    verifica(substr_count($r['corpo'], 'data-iscritto=') === 3 && str_contains($r['corpo'], 'minore') && str_contains($r['corpo'], 'data-gic="requisiti-mancanti"'),
        'l\'istruttore vede gli iscritti, il minore e i requisiti mancanti', $esito);
    $r = $sara->get('index.php?p=corso&id=' . $c);
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'data-iscritto=') && str_contains($r['corpo'], 'data-gic="mia-iscrizione"') && str_contains($r['corpo'], 'data-gic="calendario"'),
        'la socia iscritta vede il calendario e la sua iscrizione, non gli altri', $esito);
    verifica($sara->get('index.php?p=iscritto&id=' . $i1)['stato'] === 403 && $sara->get('index.php?p=allievo&id=' . $a1)['stato'] === 403 && $sara->get('index.php?p=allievi')['stato'] === 403,
        '...né dall\'indirizzo: 403', $esito);
    $r = $luca->get('index.php?p=allievi');
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'data-allievo=') === 2, 'l\'istruttore vede gli allievi del suo corso', $esito);
    verifica($luca->get('index.php?p=allievo-modulo&id=' . $a1)['stato'] === 403, '...ma non li modifica', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Calendario e presenze\n";
    $db->exec("INSERT INTO attivita (id_attivita, data_attivita, id_socio, tipo_attivita, topos_attivita) VALUES ('att-1', '2026-10-05', 2, 'Corso', 'Grotta del Cervo')");
    verifica($luca->get('index.php?p=lezione&corso=' . $c)['stato'] === 403, 'l\'istruttore non aggiunge lezioni', $esito);
    $anna->get('index.php?p=lezione&corso=' . $c);
    $r = $anna->post('index.php?p=lezione&corso=' . $c, ['azione' => 'salva', 'tipo' => 'teoria', 'data' => '2026-09-10', 'ora' => '21:00', 'titolo' => 'Geologia e carsismo', 'luogo' => '', 'id_attivita' => '', 'note' => '']);
    $l1 = (string) $uno("SELECT id_lezione FROM corsi_lezioni WHERE tipo = 'teoria'");
    $r2 = $anna->post('index.php?p=lezione&corso=' . $c, ['azione' => 'salva', 'tipo' => 'grotta', 'data' => '2026-10-05', 'ora' => '25:00', 'titolo' => 'Grotta del Cervo', 'luogo' => 'Pietrasecca', 'id_attivita' => 'att-1', 'note' => '']);
    verifica($l1 !== '' && str_contains(errore($r2), 'ora'), 'lezione teorica in calendario; un\'ora impossibile no', $esito, errore($r) . errore($r2));
    $r = $anna->post('index.php?p=lezione&corso=' . $c, ['azione' => 'salva', 'tipo' => 'grotta', 'data' => '2026-10-05', 'ora' => '08:30', 'titolo' => 'Grotta del Cervo', 'luogo' => 'Pietrasecca', 'id_attivita' => 'att-1', 'note' => '']);
    $l2 = (string) $uno("SELECT id_lezione FROM corsi_lezioni WHERE tipo = 'grotta'");
    verifica($r['stato'] === 302 && $uno("SELECT id_attivita FROM corsi_lezioni WHERE id_lezione = '$l2'") === 'att-1', 'l\'uscita in grotta, collegata all\'attività del giorno', $esito, errore($r));
    $i3 = (string) $uno("SELECT id_iscritto FROM corsi_iscritti WHERE id_allievo = " . $db->quote($a2));
    $r = $luca->get('index.php?p=lezione&id=' . $l1);
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="presenze"') && !str_contains($r['corpo'], 'name="tipo"'), 'l\'istruttore apre la lezione per le presenze, senza poterla modificare', $esito);
    $r = $luca->post('index.php?p=lezione&id=' . $l1, ['azione' => 'presenze', 'presenti' => [$i1, $i2, 'inventato'], 'istruttori' => ['3', '2', '1']]);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM corsi_presenze WHERE id_lezione = '$l1'") === 2 && $uno("SELECT GROUP_CONCAT(id_socio ORDER BY id_socio) FROM corsi_lezioni_istruttori WHERE id_lezione = '$l1'") === '2,3',
        'l\'istruttore segna le presenze: allievi del corso e istruttori del corso, il resto si ignora', $esito, errore($r));
    $luca->get('index.php?p=lezione&id=' . $l2);
    $luca->post('index.php?p=lezione&id=' . $l2, ['azione' => 'presenze', 'presenti' => [$i1, $i3], 'istruttori' => ['3']]);
    $r = $anna->get('index.php?p=iscritto&id=' . $i2);
    verifica(str_contains($r['corpo'], 'data-gic="frequenza">50%'), 'frequenza: Sara 1 su 2', $esito);
    $r = $sara->get('index.php?p=corso&id=' . $c);
    verifica(str_contains(testo($r), 'Presenze 1 su 2 lezioni svolte'), '...e lo vede anche lei', $esito);

    // ------------------------------------------------------------------
    echo "\n4. Requisiti ed esito\n";
    $r = $anna->get('index.php?p=iscritto&id=' . $i1);
    verifica(str_contains(testo($r), 'Consenso del genitore') && str_contains(testo($r), 'Certificato medico') && str_contains($r['corpo'], 'data-gic="frequenza">100%'), 'al minore mancano anche il consenso del genitore', $esito);
    $req = ['certificato_scadenza' => '2026-10-31', 'assicurazione_il' => '2026-08-20', 'privacy_il' => '2026-08-20', 'liberatoria_il' => '2026-08-20', 'genitore_il' => '2026-08-20',
            'quota' => '150', 'ritirato_il' => '', 'esito' => 'idoneo', 'note' => ''];
    $r = $anna->post('index.php?p=iscritto&id=' . $i1, $req);
    verifica(str_contains(errore($r), 'scade il 31/10/2026'), 'certificato che scade prima della fine del corso: niente idoneità', $esito, errore($r));
    $r = $anna->post('index.php?p=iscritto&id=' . $i1, ['certificato_scadenza' => '2027-08-31'] + $req);
    verifica($r['stato'] === 302 && $uno("SELECT esito FROM corsi_iscritti WHERE id_iscritto = '$i1'") === 'idoneo', 'requisiti completi: idoneo', $esito, errore($r));
    $r = $anna->post('index.php?p=iscritto&id=' . $i2, ['certificato_scadenza' => '', 'esito' => 'idoneo', 'forza' => '1'] + $req);
    verifica($r['stato'] === 302 && $uno("SELECT esito FROM corsi_iscritti WHERE id_iscritto = '$i2'") === 'idoneo', '...o forzato dalla direttrice', $esito, errore($r));
    $r = $anna->post('index.php?p=iscritto&id=' . $i3, ['ritirato_il' => '2026-10-10', 'esito' => 'idoneo'] + $req);
    verifica(str_contains(errore($r), 'ritirato'), 'chi si ritira non è idoneo', $esito, errore($r));
    $r = $luca->post('index.php?p=iscritto&id=' . $i3, ['esito' => 'non-idoneo'] + $req);
    verifica($r['stato'] === 403, 'l\'istruttore non cambia l\'esito', $esito, (string) $r['stato']);

    // ------------------------------------------------------------------
    echo "\n5. Quote con ricevuta\n";
    $cassa = (string) $uno("SELECT id_conto FROM contabilita_conti WHERE nome = 'Cassa'");
    $oggi = date('Y-m-d');
    $r = $anna->post('index.php?p=iscritto&id=' . $i1, ['azione' => 'pagamento', 'data' => $oggi, 'importo' => '100', 'metodo' => 'contanti', 'id_conto' => $cassa]);
    verifica($r['stato'] === 403 && (int) $uno('SELECT COUNT(*) FROM ricevute') === 0, 'la direttrice non registra pagamenti (prima nota: solo admin)', $esito, (string) $r['stato']);
    $admin->get('index.php?p=iscritto&id=' . $i1);
    $r = $admin->post('index.php?p=iscritto&id=' . $i1, ['azione' => 'pagamento', 'data' => $oggi, 'importo' => '100', 'metodo' => 'contanti', 'id_conto' => $cassa, 'intestatario' => '', 'codice_fiscale' => '']);
    $ric = $db->query('SELECT * FROM ricevute')->fetch();
    $mov = $ric ? $db->query("SELECT * FROM contabilita_movimenti WHERE id_movimento = " . $db->quote((string) $ric['id_movimento']))->fetch() : null;
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=ricevuta') && $ric && $ric['tipo'] === 'corso' && $ric['intestatario'] === 'Paola Gialli'
          && str_contains($ric['causale'], 'per Gialli Giulio') && $ric['id_socio'] === null, 'l\'admin registra 100 €: ricevuta «corso» intestata alla madre del minore', $esito, errore($r));
    verifica($mov && $mov['tipo'] === 'entrata' && $mov['voce'] === 'E-A7' && $mov['importo'] === '100.00', '...e l\'entrata in prima nota, tra le entrate da terzi', $esito);
    $r = $admin->get('index.php?p=iscritto&id=' . $i1);
    verifica(str_contains(testo($r), 'da pagare € 50,00'), 'restano 50 €', $esito);
    $admin->post('index.php?p=iscritto&id=' . $i1, ['azione' => 'pagamento', 'data' => $oggi, 'importo' => '50', 'metodo' => 'bonifico', 'id_conto' => $cassa]);
    $admin->get('index.php?p=iscritto&id=' . $i2);
    $r = $admin->post('index.php?p=iscritto&id=' . $i2, ['azione' => 'pagamento', 'data' => $oggi, 'importo' => '150', 'metodo' => 'carta', 'id_conto' => $cassa]);
    verifica((int) $uno("SELECT id_socio FROM ricevute WHERE metodo = 'carta'") === 4 && $uno("SELECT m.voce FROM ricevute r JOIN contabilita_movimenti m ON m.id_movimento = r.id_movimento WHERE r.metodo = 'carta'") === 'E-A3',
        'la quota della socia: ricevuta a suo nome, entrata dagli associati', $esito, errore($r));
    $r = $anna->get('index.php?p=corso&id=' . $c);
    verifica(substr_count($r['corpo'], '>pagata<') === 2 && str_contains(testo($r), 'da pagare € 150,00'), 'nel corso: due quote pagate, una da pagare', $esito);
    $r = $anna->post('index.php?p=iscritto&id=' . $i1, ['azione' => 'togli']);
    verifica(str_contains(errore($r), 'ha pagato'), 'chi ha pagato non si toglie dal corso', $esito, errore($r));
    $idRic = (string) $uno("SELECT id_ricevuta FROM ricevute WHERE importo = 50");
    $db->exec("UPDATE ricevute SET annullata = 1 WHERE id_ricevuta = '$idRic'");
    $r = $anna->get('index.php?p=iscritto&id=' . $i1);
    verifica(str_contains(testo($r), 'da pagare € 50,00') && str_contains($r['corpo'], 'text-decoration-line-through'), 'una ricevuta annullata non conta come pagata', $esito);

    // ------------------------------------------------------------------
    echo "\n6. Attestati e registro\n";
    $r = $anna->get('index.php?p=attestato&corso=' . $c);
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'class="attestato"') === 2 && str_contains($r['corpo'], 'Gialli Giulio') && !str_contains($r['corpo'], 'Blu Elena'),
        'attestati per gli idonei, non per chi si è ritirato', $esito);
    verifica($luca->get('index.php?p=attestato&corso=' . $c)['stato'] === 403 && $sara->get('index.php?p=attestato&iscritto=' . $i2)['stato'] === 403, 'li stampano solo admin e direttore', $esito);
    $r = $luca->get('index.php?p=corso-registro&id=' . $c);
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="registro"') && substr_count($r['corpo'], '<td class="num">●') === 4, 'il registro delle presenze per gli istruttori', $esito);
    verifica($sara->get('index.php?p=corso-registro&id=' . $c)['stato'] === 403, '...non per gli allievi', $esito);

    // ------------------------------------------------------------------
    echo "\n7. Documenti degli allievi\n";
    $cert = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% certificato\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    $soci = (string) $uno("SELECT id_cartella FROM archivio_cartelle WHERE codice = 'soci'");
    $anna->get('index.php?p=documento-modulo&rif_tipo=allievo&rif_id=' . $a1);
    $r = $anna->postFile('index.php?p=documento-modulo&rif_tipo=allievo&rif_id=' . $a1, ['titolo' => 'Certificato medico Gialli', 'id_cartella' => $soci, 'anno' => '2026',
        'data_documento' => '', 'descrizione' => '', 'visibilita' => 'soci', 'collegamento' => '', 'rif_tipo' => 'allievo', 'rif_id' => $a1], 'file', 'cert.pdf', $cert, 'application/pdf');
    $doc = $db->query("SELECT * FROM documenti WHERE titolo = 'Certificato medico Gialli'")->fetch();
    verifica($r['stato'] === 302 && $doc && $doc['rif_tipo'] === 'allievo' && $doc['visibilita'] === 'admin', 'la direttrice carica il certificato sull\'allievo: riservato', $esito, errore($r));
    verifica($doc && $luca->get('index.php?p=documento-file&id=' . $doc['id_documento'])['stato'] === 200 && str_contains($luca->get('index.php?p=allievo&id=' . $a1)['corpo'], 'Certificato medico Gialli'),
        'l\'istruttore del corso lo apre', $esito);
    verifica($doc && $sara->get('index.php?p=documento-file&id=' . $doc['id_documento'])['stato'] !== 200 && !str_contains($sara->get('index.php?p=archivio')['corpo'], 'Certificato medico Gialli'),
        'gli altri soci no', $esito);
    $r = $anna->post('index.php?p=allievo&id=' . $a1, ['azione' => 'elimina']);
    verifica($r['stato'] === 403 && (int) $uno("SELECT COUNT(*) FROM allievi WHERE id_allievo = " . $db->quote($a1)) === 1, 'la direttrice non elimina allievi', $esito);

    // ------------------------------------------------------------------
    echo "\n8. Qualifiche degli istruttori\n";
    $admin->get('index.php?p=istruttori');
    $r = $admin->post('index.php?p=istruttori', ['id_socio' => '3', 'id_ente' => '', 'titolo' => 'IS — Istruttore di speleologia', 'conseguita' => '2020-05-01', 'scadenza' => date('Y-m-d', strtotime('+30 days')), 'note' => '']);
    $admin->post('index.php?p=istruttori', ['id_socio' => '2', 'id_ente' => '', 'titolo' => 'INS — Istruttore nazionale', 'conseguita' => '2015-05-01', 'scadenza' => '2025-12-31', 'note' => '']);
    $r2 = $admin->post('index.php?p=istruttori', ['id_socio' => '2', 'id_ente' => '', 'titolo' => 'AI', 'conseguita' => '2015-05-01', 'scadenza' => '2014-12-31', 'note' => '']);
    verifica((int) $uno('SELECT COUNT(*) FROM scuola_qualifiche') === 2 && str_contains(errore($r2), 'scadere prima'), 'l\'admin registra le qualifiche; scadenza prima del conseguimento: respinta', $esito, errore($r) . errore($r2));
    $r = $sara->get('index.php?p=istruttori');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="scaduta"') && str_contains($r['corpo'], 'data-gic="in-scadenza"') && !str_contains($r['corpo'], 'id="qualifica"'),
        'il registro lo leggono tutti: scadute e in scadenza segnate', $esito);
    $r = $sara->post('index.php?p=istruttori', ['id_socio' => '4', 'titolo' => 'IS']);
    verifica($r['stato'] === 403, '...ma lo aggiorna solo l\'admin', $esito, (string) $r['stato']);
    verifica(str_contains($admin->get('index.php?p=home')['corpo'], 'data-gic="avviso-qualifiche"') && !str_contains($sara->get('index.php?p=home')['corpo'], 'data-gic="avviso-qualifiche"'),
        'avviso agli admin nella pagina iniziale', $esito);
    $r = $anna->get('index.php?p=corso&id=' . $c);
    verifica(str_contains(testo($r), 'IS — Istruttore di speleologia'), 'nel corso, accanto all\'istruttore, le qualifiche valide', $esito);

    // ------------------------------------------------------------------
    echo "\n9. L'allievo diventa socio; cosa non si elimina\n";
    $admin->get('index.php?p=allievo&id=' . $a2);
    $r = $admin->post('index.php?p=allievo&id=' . $a2, ['azione' => 'socio']);
    $nuovo = (int) $uno("SELECT id_socio FROM allievi WHERE id_allievo = " . $db->quote($a2));
    verifica($r['stato'] === 302 && $nuovo > 4 && $uno("SELECT CONCAT(cognome, ' ', nome, ' ', codice_socio) FROM soci WHERE id_socio = $nuovo") === 'Blu Elena 005'
          && $uno("SELECT data_di_nascita FROM soci_riservati WHERE id_socio = $nuovo") === '1995-02-03', 'Elena diventa socia con il codice successivo e i suoi dati', $esito, errore($r));
    $r = $admin->get('index.php?p=allievi');
    verifica(str_contains($r['corpo'], 'data-gic="diventato-socio"'), '...e la scheda di allieva resta, con il legame', $esito);
    $emergenza = static fn(string $chi): string => (string) $uno("SELECT CONCAT_WS('|', r.emergenza_nome, r.emergenza_telefono) FROM soci_riservati r JOIN soci s USING (id_socio) WHERE s.id_socio = $chi");
    $db->exec("INSERT INTO allievi (id_allievo, nome, cognome, genitore, genitore_telefono) VALUES ('al-min', 'Pia', 'Prova', 'Rosa Prova', '333 555'), ('al-sen', 'Ugo', 'Prova', 'Rosa Prova', NULL)");
    foreach (['al-min' => 'Rosa Prova|333 555', 'al-sen' => ''] as $al => $atteso) {
        $admin->get("index.php?p=allievo&id=$al");
        $r = $admin->post("index.php?p=allievo&id=$al", ['azione' => 'socio']);
        $idS = (string) $uno("SELECT id_socio FROM allievi WHERE id_allievo = '$al'");
        verifica($idS !== '' && $emergenza($idS) === $atteso, $atteso !== '' ? 'il genitore diventa il contatto di emergenza' : '...ma senza il suo telefono si diventa soci lo stesso', $esito, errore($r));
        $db->exec("UPDATE allievi SET id_socio = NULL WHERE id_allievo = '$al'");
        $db->exec("DELETE FROM allievi WHERE id_allievo = '$al'");
        $idS !== '' && $db->exec("DELETE FROM soci WHERE id_socio = $idS");
    }
    $admin->get('index.php?p=corso&id=' . $c);
    verifica(str_contains(errore($admin->post('index.php?p=allievo&id=' . $a2, ['azione' => 'socio'])), 'già socio'), 'non due volte', $esito);
    $admin->get('index.php?p=socio&id=3');
    $r = $admin->post('index.php?p=socio&id=3', ['azione' => 'elimina']);
    verifica(str_contains(errore($r), 'scuola') && (int) $uno('SELECT COUNT(*) FROM soci WHERE id_socio = 3') === 1, 'un istruttore non si elimina', $esito, errore($r));
    $admin->get('index.php?p=corso-modulo&id=' . $c);
    $r = $admin->post('index.php?p=corso-modulo&id=' . $c, ['azione' => 'elimina']);
    verifica(str_contains(errore($r), 'iscritti'), 'un corso con iscritti non si elimina', $esito, errore($r));

    // ------------------------------------------------------------------
    echo "\n10. Copia e ripristino\n";
    $conta = static fn() => $uno("SELECT CONCAT_WS('-', (SELECT COUNT(*) FROM corsi), (SELECT COUNT(*) FROM corsi_istruttori), (SELECT COUNT(*) FROM allievi), (SELECT COUNT(*) FROM corsi_iscritti),
                                   (SELECT COUNT(*) FROM corsi_lezioni), (SELECT COUNT(*) FROM corsi_presenze), (SELECT COUNT(*) FROM corsi_lezioni_istruttori), (SELECT COUNT(*) FROM corsi_pagamenti), (SELECT COUNT(*) FROM scuola_qualifiche))");
    $prima = $conta();
    $admin->get('index.php?p=configurazione');
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copiaGic = $admin->get($r['location'])['corpo'];
    $importa = static function (string $json) use ($admin): array {
        $admin->get('index.php?p=importa');
        $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $json, 'application/json');
        $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
        $anteprima = $admin->get('index.php?p=importa&file=' . rawurlencode($file));
        return [$anteprima, $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1'])];
    };
    $db->exec("DELETE FROM corsi_presenze WHERE id_lezione = '$l2'");
    [, $r] = $importa($copiaGic);
    verifica(str_contains(testo($r), 'Importazione completata') && $conta() === $prima, 'ripristino della copia: la scuola torna com\'era', $esito, $prima . ' / ' . $conta() . ' ' . mb_substr(testo($r), 0, 200));
    $senza = json_decode($copiaGic, true);
    $tab = isset($senza['tabelle']) ? 'tabelle' : null;
    foreach (['scuola_qualifiche', 'corsi', 'corsi_istruttori', 'allievi', 'corsi_iscritti', 'corsi_lezioni', 'corsi_presenze', 'corsi_lezioni_istruttori', 'corsi_pagamenti'] as $t) {
        if ($tab !== null) {
            unset($senza[$tab][$t]);
        } else {
            unset($senza[$t]);
        }
    }
    [$anteprima, $r] = $importa(json_encode($senza, JSON_UNESCAPED_UNICODE));
    verifica(str_contains(testo($anteprima), 'non contiene la scuola di speleologia'), 'un file senza la scuola: l\'anteprima avvisa', $esito);
    verifica(str_contains(testo($r), 'Importazione completata') && $conta() === $prima, '...e la scuola resta, legata agli stessi soci', $esito, $prima . ' / ' . $conta());
    // ------------------------------------------------------------------
    echo "\n11. Esiti di fine corso in un solo elenco (R-SCU-12)\n";
    $ieri = date('Y-m-d', strtotime('-1 day'));
    $db->exec("INSERT INTO corsi (id_corso, titolo, anno, data_inizio, data_fine, stato, id_direttore, presenze_minime) VALUES ('k9', 'Corso esiti', 2026, '2026-01-10', '$ieri', 'in-corso', 2, 75)");
    $db->exec("INSERT INTO allievi (id_allievo, nome, cognome, data_nascita) VALUES ('q1', 'Uno', 'Alfa', '1990-01-01'), ('q2', 'Due', 'Beta', '1990-01-01'), ('q3', 'Tre', 'Gamma', '1990-01-01'), ('q4', 'Quattro', 'Delta', '1990-01-01')");
    $ok = "'2027-12-31', '2026-01-01', '2026-01-01', '2026-01-01'";
    $db->exec("INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_allievo, data_iscrizione, certificato_scadenza, assicurazione_il, privacy_il, liberatoria_il, ritirato_il, esito) VALUES
               ('e1', 'k9', 'q1', '2026-01-01', $ok, NULL, NULL), ('e2', 'k9', 'q2', '2026-01-01', $ok, NULL, NULL),
               ('e3', 'k9', 'q3', '2026-01-01', NULL, '2026-01-01', '2026-01-01', '2026-01-01', NULL, NULL), ('e4', 'k9', 'q4', '2026-01-01', $ok, '2026-02-01', 'ritirato')");
    $db->exec("INSERT INTO corsi_lezioni (id_lezione, id_corso, tipo, data, titolo, presenze_segnate) VALUES ('z1', 'k9', 'teoria', '2026-01-10', 'A', 1), ('z2', 'k9', 'teoria', '2026-01-11', 'B', 1)");
    $db->exec("INSERT INTO corsi_presenze (id_lezione, id_iscritto) VALUES ('z1', 'e1'), ('z2', 'e1'), ('z1', 'e2'), ('z1', 'e3'), ('z2', 'e3')");
    $u = 'index.php?p=corso-esiti&id=k9';
    $es = static fn(): string => (string) $uno("SELECT GROUP_CONCAT(COALESCE(esito, '-') ORDER BY id_iscritto) FROM corsi_iscritti WHERE id_corso = 'k9'");
    verifica(str_contains($anna->get('index.php?p=home')['corpo'], 'p=corso-esiti&amp;id=k9') && !str_contains($luca->get('index.php?p=home')['corpo'], 'p=corso-esiti'), 'corso finito senza esiti: la direttrice lo trova tra le cose da fare, gli altri no', $esito);
    verifica(str_contains($anna->get('index.php?p=corso&id=k9')['corpo'], 'data-gic="esiti"') && $luca->get($u)['stato'] === 403, 'il pulsante nel corso; a chi non lo gestisce 403', $esito);
    $luca->get('index.php?p=corsi');
    verifica($luca->post($u, ['esito' => ['e1' => 'idoneo'], 'completo' => '1'])['stato'] === 403 && $es() === '-,-,-,ritirato', '...anche inviando il modulo', $esito, $es());
    $r = $anna->get($u);
    $sel = static function (array $r, string $c): string {
        preg_match('/name="esito\[' . $c . '\]".*?<\/select>/s', $r['corpo'], $m);
        return preg_match('/value="([^"]*)" selected/', $m[0] ?? '', $x) ? $x[1] : '';
    };
    verifica($sel($r, 'e1') === 'idoneo' && $sel($r, 'e2') === 'frequenza' && $sel($r, 'e3') === '' && str_contains(testo($r), 'Mancano: Certificato medico'), 'esiti proposti da frequenza e requisiti; dove manca un documento no', $esito);
    verifica(!str_contains($r['corpo'], 'esito[e4]') && str_contains(testo($r), 'Ritirati: ') && $es() === '-,-,-,ritirato' && str_contains($r['corpo'], 'name="concludi" value="1" checked'), 'il ritirato non si valuta; niente è ancora salvato; il corso si può concludere', $esito);
    $tutti = ['esito' => ['e1' => 'idoneo', 'e2' => 'non-idoneo', 'e3' => 'idoneo', 'e4' => 'idoneo', $i1 => 'non-idoneo'], 'concludi' => '1', 'completo' => '1'];
    $r = $anna->post($u, $tutti);
    verifica(str_contains(errore($r), 'Gamma') && $es() === '-,-,-,ritirato' && $uno("SELECT stato FROM corsi WHERE id_corso = 'k9'") === 'in-corso' && $sel($r, 'e2') === 'non-idoneo', 'idoneo senza certificato: dice chi, non salva niente, le scelte restano', $esito, errore($r) . $es());
    verifica(str_contains(errore($anna->post($u, ['completo' => ''] + $tutti)), 'incompleto'), 'modulo arrivato a metà: niente', $esito);
    $prima1 = $uno("SELECT esito FROM corsi_iscritti WHERE id_iscritto = '$i1'");
    $r = $anna->post($u, $tutti + ['forza' => ['e3' => '1']]);
    verifica($r['stato'] === 302 && $es() === 'idoneo,non-idoneo,idoneo,ritirato' && $uno("SELECT stato FROM corsi WHERE id_corso = 'k9'") === 'concluso', 'con la conferma: tutti salvati, corso concluso', $esito, errore($r) . $es());
    verifica($uno("SELECT esito FROM corsi_iscritti WHERE id_iscritto = '$i1'") === $prima1, '...e l\'iscritto di un altro corso non si tocca', $esito);
    $r = $anna->post($u, ['esito' => ['e1' => 'idoneo', 'e2' => '', 'e3' => 'idoneo'], 'completo' => '1']);
    verifica($r['stato'] === 302 && $es() === 'idoneo,-,idoneo,ritirato', 'si corregge un solo esito, senza riconfermare gli altri', $esito, errore($r) . $es());
    // ------------------------------------------------------------------
    echo "\n12. L'attività creata dalla lezione (R-SCU-13)\n";
    $db->exec("UPDATE corsi SET stato = 'in-corso' WHERE id_corso = 'k9'");
    $db->exec("INSERT INTO corsi_istruttori (id_corso, id_socio, ruolo) VALUES ('k9', 3, 'istruttore')");
    $db->exec("UPDATE allievi SET id_socio = 4 WHERE id_allievo = 'q2'");
    $db->exec("INSERT INTO corsi_lezioni (id_lezione, id_corso, tipo, data, titolo, luogo, presenze_segnate) VALUES ('w1', 'k9', 'grotta', '2026-02-07', 'Prima uscita', 'Grotta <Nuova>', 1), ('w2', 'k9', 'palestra', '2026-02-08', 'Rocca', NULL, 0)");
    $db->exec("INSERT INTO corsi_presenze (id_lezione, id_iscritto) VALUES ('w1', 'e1'), ('w1', 'e2')");
    $db->exec("INSERT INTO corsi_lezioni_istruttori (id_lezione, id_socio) VALUES ('w1', 3)");
    $am = 'index.php?p=attivita-modulo&lezione=';
    $spuntati = static function (array $r): string {
        preg_match_all('/name="partecipanti\[\]" value="(\d+)"[^>]* checked/', $r['corpo'], $m);
        sort($m[1]);
        return implode(',', $m[1]);
    };
    $ospiti = static fn(array $r): string => preg_match('/<textarea[^>]*name="ospiti"[^>]*>(.*?)<\/textarea>/s', $r['corpo'], $m) ? str_replace("\n", ',', trim($m[1])) : '?';
    $att = static fn(string $l): ?string => $uno("SELECT id_attivita FROM corsi_lezioni WHERE id_lezione = '$l'") ?: null;
    verifica(str_contains($anna->get('index.php?p=lezione&id=w1')['corpo'], 'data-gic="crea-attivita"') && str_contains($anna->get('index.php?p=corso&id=k9')['corpo'], 'lezione=w1') && !str_contains($anna->get('index.php?p=corso&id=k9')['corpo'], 'lezione=z1'),
        'il pulsante nella lezione e nel calendario (non per le lezioni teoriche)', $esito);
    verifica($luca->get($am . 'w1')['stato'] === 403 && !str_contains($luca->get('index.php?p=lezione&id=w1')['corpo'], 'crea-attivita'), 'l\'istruttore che non gestisce il corso: no', $esito);
    $r = $anna->get($am . 'w1');
    verifica(str_contains($r['corpo'], 'value="2026-02-07"') && str_contains($r['corpo'], 'Grotta &lt;Nuova&gt;') && str_contains($r['corpo'], 'Prima uscita — Corso esiti') && str_contains($r['corpo'], 'Corso"') && str_contains(testo($r), 'compresi i nomi degli allievi'),
        'data, luogo e descrizione già compilati; avviso sui nomi', $esito);
    verifica($spuntati($r) === '3,4' && $ospiti($r) === 'Uno Alfa', 'presenti: istruttore, l\'allievo diventato socio, l\'allievo esterno come ospite', $esito, $spuntati($r) . ' / ' . $ospiti($r));
    $r = $anna->get($am . 'w2');
    verifica($spuntati($r) === '2,3,4' && $ospiti($r) === 'Uno Alfa,Tre Gamma' && str_contains($r['corpo'], 'value="Rocca"'), 'senza presenze: iscritti non ritirati, direttrice e istruttore', $esito, $spuntati($r) . ' / ' . $ospiti($r));
    $dati = ['data_attivita' => '2026-02-07', 'tipo_attivita' => 'Corso', 'topos_attivita' => 'Grotta Nuova', 'descrizione_attivita' => '', 'organizzatore' => '', 'note' => '', 'link_allegati' => '', 'partecipanti' => ['3', '4'], 'ospiti' => 'Uno Alfa'];
    $quante = (int) $uno('SELECT COUNT(*) FROM attivita');
    $r = $anna->post($am . 'w1', ['data_attivita' => ''] + $dati);
    verifica(str_contains(errore($r), 'data') && $att('w1') === null && (int) $uno('SELECT COUNT(*) FROM attivita') === $quante, 'senza data: niente attività, niente collegamento', $esito, errore($r));
    $r = $luca->post($am . 'w1', $dati);
    verifica($r['stato'] === 403 && $att('w1') === null, 'un altro socio non la crea nemmeno inviando il modulo', $esito, (string) $r['stato']);
    $r = $anna->post($am . 'w1', $dati);
    $a = $att('w1');
    verifica($a !== null && str_contains($r['location'], $a) && (int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_attivita = '$a'") === 3, 'attività creata e collegata, si apre la sua scheda', $esito, errore($r) . $r['location']);
    $r = $anna->post($am . 'w1', $dati);
    verifica($r['stato'] === 302 && str_contains($r['location'], (string) $a) && (int) $uno('SELECT COUNT(*) FROM attivita') === $quante + 1, 'inviata due volte: resta una sola', $esito);
    $db->exec("UPDATE attivita SET data_attivita = '2026-02-09' WHERE id_attivita = '$a'");
    $r = $anna->get('index.php?p=lezione&id=w1');
    verifica(preg_match('/<option value="' . $a . '" selected/', $r['corpo']) === 1 && !str_contains($r['corpo'], 'crea-attivita'), 'attività spostata di giorno: la lezione la tiene collegata', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
