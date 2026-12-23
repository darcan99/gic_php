<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-tesoriere.php
 *  Descrizione ..: Prova del tesoriere (R-TES-1…5) su un'istanza vera: il
 *                  permesso nasce e finisce con la carica; prima nota,
 *                  ricevute, rimborsi anche propri, impostazioni, quote
 *                  dei corsi e spesa del materiale; niente di più.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.24.0 2026-12-23  D.Candela  Prima stesura.
 *  0.28.0 2026-12-23  D.Candela  Quote, dati dell'associazione e affiliazioni.
 * ============================================================================
 *
 *  Uso: php prove/prova-tesoriere.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-tesoriere.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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

    // Anna è la candidata tesoriera, Luca un socio qualunque, Sara iscritta a un corso.
    $oggi = date('Y-m-d');
    $ieri = date('Y-m-d', strtotime('-1 day'));
    $ruoloT = (int) $uno("SELECT id_ruolo FROM organi_ruoli WHERE nome = 'Tesoriere'");
    $stato = static fn(Browser $b, string $p): int => $b->get('index.php?p=' . $p)['stato'];
    $riservate = ['contabilita-movimento&tipo=entrata', 'contabilita-conti', 'ricevute-csv', 'ricevuta-modulo', 'contabilita-impostazioni', 'quote', 'associazione-modulo', 'affiliazione'];
    $tutteA = static fn(Browser $b, int $atteso): bool => array_filter($riservate, static fn(string $p): bool => $stato($b, $p) !== $atteso) === [];
    $mov = ['data' => $oggi, 'importo' => '100', 'voce' => 'E-A4', 'id_conto' => '1', 'descrizione' => 'Donazione', 'metodo' => 'contanti'];

    echo "\n1. Il permesso segue la carica\n";
    verifica((int) $uno("SELECT SUM(contabilita) FROM organi_ruoli") === 1 && (int) $uno("SELECT contabilita FROM organi_ruoli WHERE id_ruolo = $ruoloT") === 1, 'di serie lo ha solo il ruolo Tesoriere', $esito);
    verifica($tutteA($anna, 403), 'senza carica: 403 su tutte le pagine di gestione', $esito);
    $carica = static function (string $dal, ?string $al, int $ruolo) use ($db): void {
        $db->exec('DELETE FROM cariche');
        $db->prepare("INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal, al) VALUES ('c-t', ?, 2, 'Bianchi, Anna', ?, ?)")->execute([$ruolo, $dal, $al]);
    };
    $carica(date('Y-m-d', strtotime('+10 days')), null, $ruoloT);
    verifica($tutteA($anna, 403), 'carica che comincia fra dieci giorni: ancora no', $esito);
    $carica('2020-01-01', $ieri, $ruoloT);
    verifica($tutteA($anna, 403), 'carica finita ieri: non più', $esito);
    $carica('2020-01-01', $oggi, $ruoloT);
    verifica($tutteA($anna, 200), 'carica che finisce oggi: ancora sì', $esito);
    $db->exec('UPDATE organi SET attivo = 0 WHERE id_organo = 1');
    verifica($tutteA($anna, 403), 'organo disattivato: no', $esito);
    $db->exec('UPDATE organi SET attivo = 1 WHERE id_organo = 1');
    $db->exec('UPDATE soci SET attivo = 0 WHERE id_socio = 2');
    verifica($tutteA($anna, 403), 'socio non attivo: no', $esito);
    $db->exec('UPDATE soci SET attivo = 1 WHERE id_socio = 2');
    $ruoloP = (int) $uno("SELECT id_ruolo FROM organi_ruoli WHERE id_organo = 1 AND nome = 'Segretario'");
    $carica('2020-01-01', null, $ruoloP);
    verifica($tutteA($anna, 403), 'un altro ruolo: no', $esito);
    $admin->get('index.php?p=organi-configura');
    $admin->post('index.php?p=organi-configura', ['azione' => 'ruolo', 'id_ruolo' => (string) $ruoloP, 'nome' => 'Segretario', 'posizione' => '3', 'unico' => '1', 'contabilita' => '1']);
    verifica($tutteA($anna, 200), '...ma con la spunta «Contabilità» sì', $esito);
    $admin->post('index.php?p=organi-configura', ['azione' => 'ruolo', 'id_ruolo' => (string) $ruoloP, 'nome' => 'Segretario', 'posizione' => '3', 'unico' => '1']);
    verifica($tutteA($anna, 403), '...e senza, di nuovo no', $esito);
    $carica('2020-01-01', null, $ruoloT);
    verifica($tutteA($luca, 403) && $tutteA($admin, 200), 'un altro socio no, l\'admin sempre', $esito);
    verifica(str_contains(testo($anna->get('index.php?p=home')), 'gestisce la contabilità') && str_contains(testo($luca->get('index.php?p=organi')), 'Tesoriere · gestisce la contabilità'), 'si vede nella pagina iniziale e negli organi', $esito);

    echo "\n2. Prima nota, conti, ricevute\n";
    $anna->get('index.php?p=contabilita-movimento&tipo=entrata');
    $r = $anna->post('index.php?p=contabilita-movimento&tipo=entrata', $mov);
    $m1 = (string) $uno("SELECT id_movimento FROM contabilita_movimenti WHERE descrizione = 'Donazione'");
    verifica($r['stato'] === 302 && $m1 !== '', 'registra un\'entrata', $esito, errore($r));
    $r = $anna->get('index.php?p=contabilita');
    verifica(str_contains($r['corpo'], 'p=contabilita-conti') && str_contains($r['corpo'], 'p=contabilita-impostazioni') && !str_contains($r['corpo'], 'data-gic="sola-lettura"'), 'la contabilità ha i pulsanti di gestione', $esito);
    $anna->get('index.php?p=ricevuta-modulo');
    $r = $anna->post('index.php?p=ricevuta-modulo', ['tipo' => 'quota', 'id_socio' => '3', 'intestatario' => '', 'codice_fiscale' => '', 'indirizzo' => '', 'causale' => 'Quota', 'data' => $oggi, 'importo' => '40', 'id_conto' => '1', 'metodo' => 'contanti', 'voce' => '']);
    $r1 = (string) $uno("SELECT id_ricevuta FROM ricevute WHERE id_socio = 3");
    verifica($r['stato'] === 302 && $r1 !== '', 'emette la ricevuta di un altro socio', $esito, errore($r));
    verifica(str_contains($anna->get('index.php?p=ricevute')['corpo'], 'data-ricevuta=') && $stato($anna, 'ricevuta&id=' . $r1) === 200, '...e vede tutte le ricevute', $esito);
    $anna->post('index.php?p=ricevuta&id=' . $r1, ['motivo' => 'Prova']);
    verifica((int) $uno("SELECT annullata FROM ricevute WHERE id_ricevuta = '$r1'") === 1, '...e la annulla', $esito);

    echo "\n3. Impostazioni delle ricevute\n";
    $imp = ['firmatario' => 'La Tesoriera', 'regime_bollo' => 'esente',
            'dicitura_esenzione' => 'Esente', 'soglia_bollo' => '77,47', 'importo_bollo' => '2,00', 'bollo_virtuale' => '', 'testo_liberalita' => 'Testo', 'azione' => 'contabilita'];
    $r = $anna->get('index.php?p=contabilita-impostazioni');
    verifica(str_contains($r['corpo'], 'action="index.php?p=contabilita-impostazioni"') && str_contains($r['corpo'], 'name="regime_bollo"'), 'il modulo punta alla sua pagina', $esito);
    $r = $anna->post('index.php?p=contabilita-impostazioni', $imp);
    verifica($r['stato'] === 302 && $uno('SELECT firmatario FROM contabilita_impostazioni') === 'La Tesoriera', 'si salvano', $esito, errore($r));
    $r = $anna->post('index.php?p=contabilita-impostazioni', ['regime_bollo' => '', 'firmatario' => 'Un altro'] + $imp);
    verifica(errore($r) !== '' && str_contains($r['corpo'], 'value="Un altro"') && $uno('SELECT firmatario FROM contabilita_impostazioni') === 'La Tesoriera', 'un errore non salva e non fa perdere quanto scritto', $esito);
    $luca->get('index.php?p=home');
    verifica($luca->post('index.php?p=contabilita-impostazioni', $imp)['stato'] === 403, 'un socio: 403', $esito);

    echo "\n4. Rimborsi, anche i propri\n";
    $riga = [['data_spesa' => $ieri, 'descrizione' => 'Carburante', 'importo' => '30,00', 'documento' => 'Scontrino', 'codice_articolo' => '', 'pezzi' => '', 'voce' => 'U-A1']];
    $luca->get('index.php?p=rimborso-modulo');
    $r = $luca->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'descrizione' => 'Di Luca', 'righe' => $riga]);
    $n1 = (string) $uno("SELECT id_nota FROM note_spese WHERE descrizione = 'Di Luca'");
    $url = 'index.php?p=rimborso&id=' . $n1;
    verifica($n1 !== '' && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'presentata' && str_contains($anna->get($url)['corpo'], 'value="approva"'), 'la nota di un socio: il tesoriere la vede e può approvarla', $esito, errore($r));
    $anna->post($url, ['azione' => 'approva']);
    $paga = ['azione' => 'rimborsa', 'data' => $oggi, 'id_conto' => '1', 'metodo' => 'contanti'];
    $r = $anna->post($url, $paga);
    verifica($uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'rimborsata' && $uno("SELECT approvata_da FROM note_spese WHERE id_nota = '$n1'") === 'u-anna', 'approva e rimborsa; resta scritto chi ha approvato', $esito, errore($r));
    $anna->get('index.php?p=rimborso-modulo');
    $r = $anna->post('index.php?p=rimborso-modulo', ['id_socio' => '2', 'data' => $oggi, 'descrizione' => 'Di Anna', 'righe' => $riga]);
    $n2 = (string) $uno("SELECT id_nota FROM note_spese WHERE descrizione = 'Di Anna'");
    $anna->get('index.php?p=rimborso&id=' . $n2);
    $r = $anna->post('index.php?p=rimborso&id=' . $n2, $paga);
    verifica($uno("SELECT stato FROM note_spese WHERE id_nota = '$n2'") === 'rimborsata', 'la propria nota: già approvata, e se la rimborsa', $esito, errore($r));

    echo "\n5. Quote dei corsi\n";
    $db->exec("INSERT INTO corsi (id_corso, titolo, anno, data_inizio, quota, stato, presenze_minime) VALUES ('corso', 'Corso di prova', 2026, '2026-09-01', 150, 'iscrizioni', 75)");
    $db->exec("INSERT INTO allievi (id_allievo, nome, cognome, data_nascita, email, telefono, genitore, genitore_telefono) VALUES ('all', 'Giulio', 'Gialli', '2012-05-01', 'segreto@esempio.it', '333999', 'Paola Gialli', '333888')");
    $db->exec("INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_allievo, data_iscrizione, quota, note, certificato_scadenza) VALUES ('isc', 'corso', 'all', '2026-09-01', 150, 'Nota riservata', '2026-10-15')");
    $r = $anna->get('index.php?p=corso&id=corso');
    verifica(str_contains($r['corpo'], 'data-iscritto="isc"') && str_contains(testo($r), 'da pagare € 150,00') && !str_contains($r['corpo'], '<th>Requisiti</th>') && !str_contains($r['corpo'], '<th>Esito</th>'), 'il corso: iscritti con la quota, senza requisiti né esito', $esito);
    $r = $anna->get('index.php?p=iscritto&id=isc');
    $visto = $r['corpo'];
    verifica($r['stato'] === 200 && str_contains($visto, 'Gialli Giulio') && str_contains($visto, 'Paola Gialli') && array_filter(['segreto@', '333999', '333888', 'Nota riservata', '01/05/2012', 'certificato', 'data-gic="requisiti'], static fn(string $x): bool => str_contains($visto, $x)) === [],
        'l\'iscritto: nome e genitore, non recapiti, nascita, note e requisiti', $esito);
    $r = $anna->post('index.php?p=iscritto&id=isc', ['azione' => 'pagamento', 'data' => $oggi, 'importo' => '150', 'metodo' => 'contanti', 'id_conto' => '1', 'intestatario' => '', 'codice_fiscale' => '']);
    verifica($r['stato'] === 302 && $uno("SELECT intestatario FROM ricevute WHERE tipo = 'corso'") === 'Paola Gialli', 'registra il pagamento, ricevuta al genitore', $esito, errore($r));
    $anna->get('index.php?p=corsi');
    verifica($anna->post('index.php?p=iscritto&id=isc', ['azione' => 'salva', 'quota' => '1'])['stato'] === 403 && $uno("SELECT note FROM corsi_iscritti WHERE id_iscritto = 'isc'") === 'Nota riservata', 'non modifica l\'iscrizione', $esito);
    verifica($stato($anna, 'corso-registro&id=corso') === 403 && $stato($anna, 'attestato&corso=corso') === 403 && $stato($anna, 'allievo&id=all') === 403 && $stato($luca, 'iscritto&id=isc') === 403, 'né registro, attestati o scheda dell\'allievo; un socio nemmeno l\'iscrizione', $esito);

    echo "\n6. Spesa del materiale\n";
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione) SELECT 'TES-1', codice_tipologia, 'Prova', 2024 FROM tipologia_materiale LIMIT 1");
    $usc = (string) $uno("SELECT id_movimento FROM contabilita_movimenti WHERE tipo = 'uscita' LIMIT 1");
    $r = $anna->get('index.php?p=articolo&codice=TES-1');
    verifica(str_contains($r['corpo'], 'data-gic="collega-spesa"') && !str_contains($r['corpo'], 'Modifica articolo'), 'sull\'articolo c\'è solo il collegamento alla spesa', $esito);
    $anna->post('index.php?p=articolo&codice=TES-1', ['azione' => 'collega-spesa', 'id_movimento_acquisto' => $usc]);
    verifica($uno("SELECT id_movimento_acquisto FROM materiale WHERE codice_articolo = 'TES-1'") === $usc && str_contains($anna->get('index.php?p=articolo&codice=TES-1')['corpo'], 'data-gic="spesa-acquisto"'), 'la collega e la vede', $esito);
    $r = $anna->post('index.php?p=articolo&codice=TES-1', ['azione' => 'collega-spesa', 'id_movimento_acquisto' => $m1]);
    verifica(str_contains(errore($r), 'non è un\'uscita'), 'un\'entrata no', $esito, errore($r));
    $r = $luca->get('index.php?p=articolo&codice=TES-1');
    verifica(!str_contains($r['corpo'], 'collega-spesa') && !str_contains($r['corpo'], 'data-gic="spesa-acquisto"') && $luca->post('index.php?p=articolo&codice=TES-1', ['azione' => 'collega-spesa', 'id_movimento_acquisto' => ''])['stato'] === 403, 'un socio non la vede e non la cambia', $esito);

    echo "\n7. Niente di più\n";
    $no = array_filter(['configurazione', 'utenze', 'socio-modulo&id=3', 'tesseramenti', 'organi-configura', 'carica-modulo', 'riunione-modulo', 'pacchetto', 'backup-scarica', 'importa', 'archivio-zip', 'articolo-modulo'], static fn(string $p): bool => $stato($anna, $p) !== 403);
    verifica($no === [], 'le altre pagine da admin: 403', $esito, implode(' ', $no));
    $anna->get('index.php?p=home');
    verifica($anna->post('index.php?p=configurazione', ['azione' => 'autocertificazioni', 'autocert_attive' => ''])['stato'] === 403, 'le autocertificazioni restano all\'admin', $esito);
    $admin->get('index.php?p=organi');
    $admin->post('index.php?p=carica-modulo&id=c-t', ['id_ruolo' => (string) $ruoloT, 'id_socio' => '2', 'dal' => '2020-01-01', 'al' => $ieri]);
    verifica($uno("SELECT al FROM cariche WHERE id_carica = 'c-t'") === $ieri && $tutteA($anna, 403) && $stato($anna, 'ricevuta&id=' . $r1) === 404, 'finita la carica dalla pagina degli organi: subito un socio come gli altri', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
