<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-home.php
 *  Descrizione ..: Prova della pagina iniziale: ognuno vede le cose che può
 *                  fare, i suoi appuntamenti e la sua situazione (R-HOME-1…3).
 *  Versione .....: 0.29.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.29.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-associazione.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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

    $Y = (int) date('Y');
    $g = static fn(string $quando): string => date('Y-m-d', strtotime($quando));
    $home = static fn(Browser $b): string => $b->get('index.php?p=home')['corpo'];
    // La sezione con quel nome, senza tag; '' se non c'è.
    $sez = static function (string $corpo, string $nome): string {
        return preg_match('/<section[^>]*data-gic="' . $nome . '".*?<\/section>/s', $corpo, $m) === 1
            ? trim((string) preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($m[0]), ENT_QUOTES))) : '';
    };
    // Mario è admin, Anna tesoriera, Luca e Sara soci qualunque.
    $db->exec("INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal) SELECT 'c-t', id_ruolo, 2, 'Bianchi, Anna', '2020-01-01' FROM organi_ruoli WHERE nome = 'Tesoriere'");
    $db->exec('UPDATE soci SET id_tipologia = 1');
    $db->exec('UPDATE tipologie_socio SET quota = 40 WHERE id_tipologia = 1');

    echo "\n1. Gruppo appena nato\n";
    $a = $home($admin);
    $l = $home($luca);
    verifica(str_contains($sez($a, 'da-fare'), "4 quote $Y da incassare") && str_contains($sez($a, 'da-fare'), 'prima copia di sicurezza'), 'l\'admin ha quote e copia da fare', $esito, $sez($a, 'da-fare'));
    verifica($sez($l, 'da-fare') === '' && $sez($l, 'in-breve') === '', 'un socio senza niente da fare non vede il riquadro, né i conti', $esito);
    verifica(str_contains($sez($l, 'appuntamenti'), 'Nessun appuntamento') && str_contains($sez($l, 'ultime'), 'Ancora nessuna attività') && $sez($l, 'mio-materiale') === '', 'i riquadri vuoti lo dicono', $esito);
    verifica(str_contains($l, 'data-stato="da_pagare"') && str_contains($sez($l, 'mia'), 'Da pagare: € 40,00'), 'il socio legge quanto deve', $esito, $sez($l, 'mia'));

    echo "\n2. Azioni rapide\n";
    verifica(str_contains($a, 'p=quote"') && str_contains($a, 'p=socio-modulo"') && str_contains($a, 'p=attivita-modulo"'), 'admin: quote, nuovo socio, nuova attività', $esito);
    $n = $home($anna);
    verifica(str_contains($n, 'Incassa quote') && str_contains($n, 'Registra una spesa') && !str_contains($n, 'Nuovo socio'), 'tesoriera: la contabilità, non i soci', $esito);
    verifica(!str_contains($l, 'Incassa quote') && !str_contains($l, 'Nuovo socio') && str_contains($l, 'Chiedi un rimborso') && str_contains($l, 'Nuova attività'), 'socio: attività e rimborso', $esito);
    preg_match('/<nav[^>]*data-gic="azioni".*?<\/nav>/s', $a, $nav);
    preg_match_all('/href="([^"]+)"/', $nav[0] ?? '', $link);
    $rotti = array_filter($link[1], static fn(string $u): bool => $admin->get(html_entity_decode($u))['stato'] !== 200);
    verifica(count($link[1]) >= 5 && $rotti === [], 'tutti i pulsanti si aprono', $esito, implode(' ', $rotti));

    echo "\n3. Cose da fare\n";
    $db->exec("INSERT INTO note_spese (id_nota, id_socio, nome_socio, data, stato, creata_il, modificata_il) VALUES
               ('n1', 3, 'Verdi, Luca', '{$g('-3 days')}', 'presentata', NOW(), NOW()), ('n2', 4, 'Neri, Sara', '{$g('-4 days')}', 'approvata', NOW(), NOW())");
    $db->exec("INSERT INTO affiliazioni (sigla, nome, stato, costo) VALUES ('SSI', 'Società Speleologica Italiana', 'attiva', 120), ('FSL', 'Federazione', 'in_corso', 50)");
    $db->exec("INSERT INTO pianificazione (id_pianificazione, data_compilazione, id_socio, data_inizio, data_fine, tipo, topos, stato) VALUES
               ('p-ieri', CURDATE(), 3, '{$g('-2 days')}', NULL, 'Rilievo', 'Buca <b>Vecchia</b>', 'programmata'),
               ('p-futura', CURDATE(), 1, '{$g('+5 days')}', '{$g('+6 days')}', 'Esplorazione', 'Grotta Nuova', 'programmata'),
               ('p-idea', CURDATE(), 1, NULL, NULL, NULL, 'Solo un\\'idea', 'da_pianificare')");
    $t = $sez($home($anna), 'da-fare');
    verifica(str_contains($t, '1 rimborso da approvare') && str_contains($t, '1 rimborso da pagare') && str_contains($t, "Affiliazione SSI $Y da pagare") && !str_contains($t, 'FSL') && !str_contains($t, 'copia di sicurezza') && !str_contains($t, 'Buca'), 'tesoriera: rimborsi e affiliazioni; non le cose degli altri', $esito, $t);
    $l = $home($luca);
    verifica(str_contains($sez($l, 'da-fare'), 'uscita passata «Buca <b>Vecchia</b>»') && !str_contains($l, 'Buca <b>') && !str_contains($sez($l, 'da-fare'), 'rimborso'), 'chi ha programmato l\'uscita passata la trova da registrare (testo protetto)', $esito, $sez($l, 'da-fare'));
    verifica($sez($home($sara), 'da-fare') === '', '...gli altri soci no', $esito);
    $a = $home($admin);
    preg_match('/<section[^>]*data-gic="da-fare".*?<\/section>/s', $a, $m);
    preg_match_all('/href="([^"]+)"/', $m[0] ?? '', $link);
    $rotti = array_filter($link[1], static fn(string $u): bool => $admin->get(explode('#', html_entity_decode($u))[0])['stato'] !== 200);
    verifica(count($link[1]) === 6 && $rotti === [], 'admin: sei cose, ognuna porta a una pagina che si apre', $esito, count($link[1]) . ' ' . implode(' ', $rotti));

    echo "\n4. Appuntamenti\n";
    $consiglio = (int) $uno("SELECT id_organo FROM cariche c JOIN organi_ruoli r USING (id_ruolo) WHERE c.id_carica = 'c-t'");
    $db->exec("INSERT INTO riunioni (id_riunione, tipo, id_organo, libro, prima_convocazione, luogo, creata_il, modificata_il) VALUES
               ('r-ass', 'assemblea', NULL, 'assemblea', '{$g('+3 days')} 21:00:00', 'Sede sociale', NOW(), NOW()),
               ('r-cd', 'organo', $consiglio, 'organo', '{$g('+2 days')} 18:30:00', 'Saletta', NOW(), NOW())");
    $db->exec("INSERT INTO corsi (id_corso, titolo, anno, data_inizio, stato, id_direttore) VALUES ('k1', 'Corso base', $Y, '{$g('-1 day')}', 'in-corso', 1)");
    $db->exec("INSERT INTO corsi_lezioni (id_lezione, id_corso, tipo, data, ora, titolo) VALUES ('l0', 'k1', 'teoria', '{$g('-1 day')}', '20:00', 'Lezione passata'), ('l1', 'k1', 'teoria', '{$g('+1 day')}', '20:30', 'Carsismo')");
    $db->exec("INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_socio, data_iscrizione, certificato_scadenza) VALUES ('i1', 'k1', 4, CURDATE(), '{$g('-10 days')}')");
    $t = $sez($home($admin), 'appuntamenti');
    $pos = array_map(static fn(string $x) => strpos($t, $x), ['Carsismo', 'Saletta', 'Sede sociale', 'Grotta Nuova']);
    $ordinate = $pos;
    sort($ordinate);
    verifica(!in_array(false, $pos, true) && $pos === $ordinate && !str_contains($t, 'Lezione passata') && !str_contains($t, 'idea'), 'admin: lezione, consiglio, assemblea, uscita, in ordine di data', $esito, $t);
    $t = $sez($home($luca), 'appuntamenti');
    verifica(str_contains($t, 'Sede sociale') && str_contains($t, 'Grotta Nuova') && !str_contains($t, 'Saletta') && !str_contains($t, 'Carsismo'), 'socio: assemblea e uscita, non il consiglio né il corso altrui', $esito, $t);
    verifica(str_contains($sez($home($anna), 'appuntamenti'), 'Saletta') && str_contains($sez($home($sara), 'appuntamenti'), 'Carsismo'), 'chi è nel consiglio vede il consiglio, l\'allieva le sue lezioni', $esito);

    echo "\n5. La mia situazione, materiale, ultime attività\n";
    $db->exec("INSERT INTO iscrizioni_enti (id_iscrizione, id_socio, id_ente, anno, numero_tessera) SELECT CONCAT('x', id_ente), 4, id_ente, IF(sigla = 'SSI', $Y, $Y - 1), CONCAT('T-', sigla) FROM enti WHERE sigla IN ('SSI', 'CAI')");
    $t = $sez($home($sara), 'mia');
    verifica(str_contains($t, "Tessera SSI n. T-SSI $Y") && str_contains($t, 'Tessera CAI n. T-CAI ferma al ' . ($Y - 1)) && str_contains($t, 'scaduto il') && str_contains($t, 'approvato, da pagare'), 'tessere, certificato scaduto, rimborso in corso', $esito, $t);
    verifica(!str_contains($sez($home($luca), 'mia'), 'T-SSI') && str_contains($sez($home($luca), 'mia'), 'in attesa di approvazione'), 'ognuno vede solo il suo', $esito);
    $db->exec("INSERT INTO attivita (id_attivita, data_compilazione, data_attivita, tipo_attivita, topos_attivita, id_socio) VALUES ('a1', CURDATE(), '{$g('-1 day')}', 'Rilievo', 'Pozzo Alto', 1)");
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, anno_fabbricazione) VALUES ('CASCO-01', 'DPICSC', $Y), ('CASCO-99', 'DPICSC', 1980)");
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, codice_articolo, carico_scarico, pezzi_nuovi, data_carico) VALUES ('c1', 'CASCO-01', 'Carico', 10, CURDATE()), ('c2', 'CASCO-99', 'Carico', 1, CURDATE())");
    $db->exec("UPDATE tipologia_materiale SET vita_anni = 10 WHERE codice_tipologia = 'DPICSC'");
    $admin->get('index.php?p=trasferimento&tipo=attivita&dest=a1');
    $r = $admin->post('index.php?p=trasferimento&tipo=attivita&dest=a1', ['id_socio' => '3', 'id_magazziniere' => '', 'data' => $g('today'), 'pezzi' => ['CASCO-01' => '3'], 'completo' => '1']);
    $l = $home($luca);
    verifica(str_contains($sez($l, 'mio-materiale'), '3 × Casco') && str_contains($sez($l, 'mio-materiale'), 'Pozzo Alto') && $sez($home($sara), 'mio-materiale') === '', 'chi ha preso il materiale lo ritrova, gli altri no', $esito, $sez($l, 'mio-materiale') . errore($r));
    verifica(str_contains($sez($l, 'ultime'), 'Pozzo Alto'), 'ultime attività', $esito);
    $t = $sez($home($anna), 'in-breve');
    verifica(str_contains($t, 'Soci attivi4') || str_contains($t, 'Soci attivi 4'), 'in breve: soci attivi', $esito, $t);
    verifica(str_contains($t, '0 su 4') && preg_match('/in giro ?3/', $t) === 1 && preg_match('/scaduti ancora in magazzino ?1/', $t) === 1, '...quote, pezzi in giro, articoli scaduti', $esito, $t);
    $db->exec("UPDATE utenti SET id_socio = NULL WHERE id_utente = 'u-sara'");
    $r = $sara->get('index.php?p=home');
    verifica($r['stato'] === 200 && $sez($r['corpo'], 'mia') === '' && $sez($r['corpo'], 'ultime') !== '', 'un\'utenza senza socio apre la pagina lo stesso', $esito);

} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
