<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-promemoria.php
 *  Descrizione ..: Promemoria automatici via email, con un server SMTP finto.
 *  Versione .....: 0.38.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.38.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-promemoria.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];
$posta = sys_get_temp_dir() . '/' . $sigla . '-posta';
$portaSmtp = 2600 + random_int(0, 300);

function testo(array $r): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function errore(array $r): string
{
    return preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

/** @return list<array{busta:string,intestazioni:string,corpo:string}> i messaggi arrivati, in ordine */
function arrivati(string $cartella): array
{
    $esito = [];
    foreach (glob("$cartella/messaggio-*.eml") ?: [] as $f) {
        [$busta, $dati] = explode("\n\n", file_get_contents($f), 2);
        [$int, $corpo] = explode("\r\n\r\n", $dati, 2);
        $esito[] = ['busta' => $busta, 'intestazioni' => $int, 'testo' => (string) base64_decode(str_replace("\r\n", '', $corpo))];
    }
    return $esito;
}

function svuota(string $cartella): void
{
    array_map('unlink', glob("$cartella/messaggio-*.eml") ?: []);
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mkdir($posta);
$smtp = proc_open([PHP_BINARY, __DIR__ . '/finto-smtp.php', (string) $portaSmtp, $posta, 'segreteria', 'Pw-Smtp-1'], [], $tubi);
for ($i = 0; $i < 50 && !is_file("$posta/pronto"); $i++) {
    usleep(100000);
}

try {
    if (!is_file("$posta/pronto")) {
        throw new RuntimeException('Il server SMTP finto non parte');
    }
    copia(dirname(__DIR__), $cartella);
    $admin = new Browser($base);
    $admin->get('installa.php');
    $r = $admin->post('installa.php', ['host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla, 'utente' => $dbUtente,
        'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Grotte Prova', 'email' => 'admin@prova.it',
        'password' => 'Admin-Prova-1', 'conferma' => 'Admin-Prova-1']);
    if (!str_contains($r['corpo'], 'Installazione completata')) {
        throw new RuntimeException('Installazione non riuscita');
    }
    // A qualunque ora, e prima della risposta: così le verifiche li trovano partiti.
    $config = require "$cartella/config.php";
    $config['promemoria'] = ['sempre' => true];
    $scriviConfig = static fn(array $c) => file_put_contents("$cartella/config.php", '<?php return ' . var_export($c, true) . ";\n");
    $scriviConfig($config);
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    echo "Istanza di prova: $base (SMTP finto sulla porta $portaSmtp)\n";
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 1');
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 1), (4, 'Sara', 'Neri', 2016, 1), (5, 'Niccolò', 'Gialli', 2018, 1), (6, 'Ugo', 'Viola', 1990, 0)");
    $db->exec("INSERT INTO soci_riservati (id_socio, email) VALUES (1, 'mario@prova.it'), (2, 'anna@prova.it'), (3, 'rifiuta@prova.it'), (5, 'niccolo@prova.it'), (6, 'ugo@prova.it')");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $hash = password_hash('Anna-Prova-1', PASSWORD_DEFAULT);
    $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('u-anna', 'anna@prova.it', '$hash', 'utente', 2, 0)");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Anna-Prova-1']);
    $imp = ['azione' => 'email', 'modo' => 'smtp', 'mittente_email' => 'segreteria@prova.it', 'mittente_nome' => "Segreteria GGP\r\nBcc: spia@altrove.it",
        'rispondi_a' => 'presidente@prova.it', 'indirizzo_app' => 'https://gic.prova.it/', 'smtp_host' => '127.0.0.1', 'smtp_porta' => (string) $portaSmtp,
        'smtp_sicurezza' => 'nessuna', 'smtp_utente' => 'segreteria', 'smtp_password' => 'Pw-Smtp-1'];

    $admin->get('index.php?p=configurazione');
    $admin->post('index.php?p=configurazione', $imp);
    $pag = 'index.php?p=configurazione';
    $fra = static fn(int $g): string => date('Y-m-d', strtotime(($g >= 0 ? '+' : '') . "$g days"));
    $anno = (int) date('Y');
    $chiunque = new Browser($base);
    /** Come se fosse un nuovo giorno: una pagina aperta da chi non è nemmeno entrato. */
    $giro = static function () use ($db, $chiunque, $posta): array {
        svuota($posta);
        $db->exec('UPDATE email_impostazioni SET pro_ultimo = CURDATE() - INTERVAL 2 DAY');
        $chiunque->get('index.php?p=login');
        $r = [];
        foreach (arrivati($posta) as $m) {
            preg_match('/RCPT TO:<([^>]+)>/i', $m['busta'], $x);
            preg_match('/^Subject: (.*(?:\r\n .*)*)/m', $m['intestazioni'], $y);
            $r[] = ['a' => $x[1] ?? $m['busta'], 'oggetto' => iconv_mime_decode(trim($y[1] ?? ''), 0, 'UTF-8'), 'testo' => str_replace("\r\n", "\n", $m['testo'])];
        }
        return $r;
    };
    $chi = static function (array $m): string { $a = array_column($m, 'a'); sort($a); return implode(',', $a); };
    $accendi = static function (array $x) use ($admin, $pag): array {
        $admin->get($pag);
        return $admin->post($pag, $x + ['azione' => 'promemoria', 'pro_giorno' => '1', 'pro_mese' => '1']);
    };

    echo "\n1. Accenderli\n";
    verifica($giro() === [], 'nascono spenti', $esito);
    $r = $accendi(['pro_quota' => '1', 'pro_giorno' => '29', 'pro_mese' => '2']);
    verifica(str_contains(errore($r), 'non è valido'), '29 febbraio respinto', $esito, errore($r));
    $r = $anna->post($pag, ['azione' => 'promemoria', 'pro_quota' => '1', 'pro_giorno' => '1', 'pro_mese' => '1']);
    verifica($r['stato'] === 403, 'solo gli amministratori', $esito, (string) $r['stato']);
    $db->exec("UPDATE tipologie_socio SET quota = 50");
    $db->exec("UPDATE soci SET id_tipologia = (SELECT MIN(id_tipologia) FROM tipologie_socio)");
    $db->exec("INSERT INTO ricevute (id_ricevuta, numero, anno, data, tipo, id_socio, intestatario, causale, importo, metodo, anno_quota, bollo, dati_ente, creata_il) SELECT 'ric-1', 1, $anno, CURDATE(), 'quota', 1, 'Rossi, Mario', 'Quota', 50, 'contanti', $anno, 'esente', '{}', NOW()");
    $r = $accendi(['pro_quota' => '1']);
    $chiunque->get('index.php?p=login');
    verifica($r['stato'] === 302 && arrivati($posta) === [], 'accesi oggi, non parte niente fino a domani', $esito, errore($r));
    $t = testo($admin->get($pag));
    verifica(str_contains($t, 'partono 3 promemoria') && str_contains($t, "Bianchi, Anna: Quota associativa $anno") && str_contains($t, 'da avvisare a voce: Neri, Sara') && !str_contains($t, "Rossi, Mario: Quota"), 'l\'elenco di domani: chi, che cosa e chi non ha l\'email', $esito);

    echo "\n2. Quote\n";
    $m = $giro();
    verifica($chi($m) === 'anna@prova.it,niccolo@prova.it', 'partono da soli, senza che nessuno sia entrato: né a chi ha pagato né ai soci non attivi', $esito, $chi($m));
    verifica(str_contains($m[0]['testo'], 'Ciao Anna') && str_contains($m[0]['testo'], '50,00 euro') && str_contains($m[0]['testo'], "Se l'hai già pagata"), 'importo, e che cosa fare se è già pagata', $esito, $m[0]['testo'] ?? '');
    verifica($uno("SELECT CONCAT_WS('|', tipo, inviata_da, chiave) FROM email_invii WHERE id_socio = 2") === "promemoria|automatico|quota:$anno:2", 'nel registro come «automatico»', $esito);
    $chiunque->get('index.php?p=login');
    verifica(count(arrivati($posta)) === 2, 'una volta al giorno: la pagina dopo non manda altro', $esito);
    verifica(str_contains((string) $uno('SELECT pro_esito FROM email_impostazioni'), 'Verdi, Luca') && str_contains($admin->get('index.php?p=home')['corpo'], 'configurazione#promemoria'), 'un indirizzo rifiuta: gli altri partono, e l\'amministratore lo trova tra le cose da fare', $esito);
    verifica($giro() === [], 'il giorno dopo non si ripete', $esito);
    $giro();
    $giro();
    verifica((int) $uno("SELECT COUNT(*) FROM email_invii WHERE id_socio = 3") === 3, 'chi rifiuta si riprova tre volte, poi basta', $esito);
    $db->exec("UPDATE email_invii SET inviata_il = inviata_il - INTERVAL 31 DAY");
    verifica($chi($giro()) === 'anna@prova.it,niccolo@prova.it', 'dopo un mese si sollecita di nuovo', $esito);
    $db->exec("UPDATE email_invii SET inviata_il = inviata_il - INTERVAL 31 DAY");
    $giro();
    $db->exec("UPDATE email_invii SET inviata_il = inviata_il - INTERVAL 31 DAY");
    verifica($giro() === [], '...ma tre volte in tutto', $esito);
    $db->exec('DELETE FROM email_invii');
    $dopo = strtotime('+3 days');
    if ((int) date('Y', $dopo) === $anno) {
        $accendi(['pro_quota' => '1', 'pro_giorno' => date('j', $dopo), 'pro_mese' => date('n', $dopo)]);
        verifica($giro() === [], 'prima del giorno scelto non partono', $esito);
    }

    echo "\n3. Tessere e scadenze\n";
    $ente = (int) $uno("SELECT id_ente FROM enti WHERE sigla = 'SSI'");
    $db->exec("INSERT INTO iscrizioni_enti (id_iscrizione, id_socio, id_ente, anno) VALUES ('t1', 2, $ente, " . ($anno - 1) . "), ('t2', 1, $ente, " . ($anno - 1) . "), ('t3', 1, $ente, $anno), ('t4', 5, $ente, " . ($anno - 2) . ")");
    $accendi(['pro_tessera' => '1']);
    $m = $giro();
    verifica($chi($m) === 'anna@prova.it' && $m[0]['oggetto'] === "Tessera SSI $anno da rinnovare", 'tessera: a chi c\'era l\'anno scorso e non ha rinnovato', $esito, $chi($m));
    verifica($giro() === [], '...una volta sola', $esito);
    $accendi(['pro_scadenze' => '1']);
    $db->exec("INSERT INTO corsi (id_corso, titolo, stato, anno, data_inizio) VALUES ('c1', 'Corso', 'in-corso', $anno, CURDATE()), ('c0', 'Vecchio', 'concluso', $anno, CURDATE())");
    $db->exec("INSERT INTO allievi (id_allievo, nome, cognome, email) VALUES ('a1', 'Pia', 'Prova', 'pia@prova.it'), ('a2', 'Ugo', 'Vecchio', 'vecchio@prova.it')");
    $db->exec("INSERT INTO corsi_iscritti (id_iscritto, id_corso, id_socio, id_allievo, data_iscrizione, certificato_scadenza) VALUES
        ('i1', 'c1', 2, NULL, CURDATE(), '{$fra(20)}'), ('i2', 'c0', 5, NULL, CURDATE(), '{$fra(10)}'), ('i3', 'c1', 5, NULL, CURDATE(), '{$fra(300)}'),
        ('i4', 'c1', NULL, 'a1', CURDATE(), '{$fra(5)}'), ('i5', 'c0', NULL, 'a2', CURDATE(), '{$fra(5)}'), ('i6', 'c1', 1, NULL, CURDATE(), '{$fra(-3)}')");
    $db->exec("INSERT INTO scuola_qualifiche (id_qualifica, id_socio, titolo, scadenza) VALUES ('q1', 1, 'Istruttore', '{$fra(80)}'), ('q2', 5, 'Aiuto', '{$fra(120)}')");
    $m = $giro();
    verifica($chi($m) === 'anna@prova.it,mario@prova.it,pia@prova.it', 'certificati entro 30 giorni e qualifiche entro 90; non a chi ne ha uno più recente, né agli allievi di corsi finiti', $esito, $chi($m));
    verifica(str_contains(implode('', array_column($m, 'testo')), date('d/m/Y', strtotime($fra(20)))) && $giro() === [], 'con la data, e una volta sola', $esito);

    echo "\n4. Riunioni\n";
    $accendi(['pro_riunioni' => '1']);
    $db->exec("INSERT INTO riunioni (id_riunione, tipo, libro, prima_convocazione, seconda_convocazione, luogo, stato, creata_il, modificata_il) VALUES
        ('r1', 'assemblea', 'A', '{$fra(2)} 20:30:00', '{$fra(2)} 21:30:00', 'Sede', 'convocata', NOW(), NOW()), ('r2', 'assemblea', 'A', '{$fra(9)} 20:30:00', NULL, 'Lontana', 'convocata', NOW(), NOW()),
        ('r3', 'assemblea', 'A', '{$fra(1)} 20:30:00', NULL, 'Saltata', 'annullata', NOW(), NOW())");
    $db->exec("UPDATE organi_impostazioni SET voto_solo_quota = 0");
    $db->exec("INSERT INTO email_invii (id_invio, tipo, id_riunione, id_socio, destinatario, oggetto, esito, inviata_il) VALUES ('e1', 'convocazione', 'r1', 2, 'anna@prova.it', 'X', 'inviata', UTC_TIMESTAMP())");
    $m = $giro();
    verifica($chi($m) === 'mario@prova.it,niccolo@prova.it' && str_contains($m[0]['testo'], 'alle ore 20:30') && str_contains($m[0]['testo'], 'seconda convocazione') && str_contains($m[0]['testo'], 'p=riunione&id=r1'),
        'a chi ha diritto, tranne chi ha appena ricevuto la convocazione; non le annullate né le lontane', $esito, $chi($m));
    verifica($giro() === [], '...una volta sola', $esito);
    $r = $admin->get('index.php?p=riunione&id=r1');
    $admin->post('index.php?p=riunione&id=r1', ['azione' => 'email']);
    verifica($uno("SELECT GROUP_CONCAT(id_socio ORDER BY id_socio) FROM email_invii WHERE id_riunione = 'r1' AND tipo = 'convocazione' AND esito = 'inviata'") === '1,2,5', 'chi ha avuto solo il promemoria riceve ancora la convocazione', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM email_invii WHERE id_riunione = 'r1' AND tipo = 'promemoria' AND esito = 'inviata'") === 2, 'il promemoria è legato alla riunione', $esito);
    $db->exec("UPDATE riunioni SET prima_convocazione = '{$fra(1)} 20:30:00' WHERE id_riunione = 'r1'");
    $db->exec("DELETE FROM email_invii WHERE tipo = 'convocazione'");
    verifica($chi($giro()) === 'anna@prova.it,mario@prova.it,niccolo@prova.it', 'riunione spostata: si ricorda la data nuova', $esito);

    echo "\n5. Limiti e guasti\n";
    $db->exec('DELETE FROM email_invii');
    $db->exec("INSERT INTO soci (nome, cognome, attivo) SELECT 'Socio', CONCAT('Numero', LPAD(n.i, 3, '0')), 1 FROM (WITH RECURSIVE x AS (SELECT 1 AS i UNION ALL SELECT i + 1 FROM x WHERE i < 50) SELECT i FROM x) n");
    $db->exec("INSERT INTO soci_riservati (id_socio, email) SELECT id_socio, CONCAT('s', id_socio, '@prova.it') FROM soci WHERE cognome LIKE 'Numero%'");
    $accendi(['pro_riunioni' => '1']);
    verifica(str_contains(testo($admin->get($pag)), 'nei giorni dopo'), 'troppi per un giorno: l\'elenco lo dice', $esito);
    $primo = $giro();
    $secondo = $giro();
    verifica(count($primo) + 1 >= 39 && count($primo) <= 40 && count($secondo) > 0 && array_intersect(array_column($primo, 'a'), array_column($secondo, 'a')) === [], 'al massimo 40 al giorno, gli altri il giorno dopo', $esito, count($primo) . '/' . count($secondo));
    $db->exec('DELETE FROM email_invii');
    $porta = (int) $uno('SELECT smtp_porta FROM email_impostazioni');
    $db->exec('UPDATE email_impostazioni SET smtp_porta = 1');
    $giro();
    verifica(str_contains((string) $uno('SELECT pro_esito FROM email_impostazioni'), 'non risponde') && (int) $uno('SELECT COUNT(*) FROM email_invii') === 0, 'server di posta spento: la pagina si apre lo stesso, e resta scritto', $esito);
    $db->exec("UPDATE email_impostazioni SET smtp_porta = $porta");
    verifica(count($giro()) > 0 && $uno('SELECT pro_esito FROM email_impostazioni') === null, '...il giorno dopo si recupera, e l\'avviso sparisce', $esito);
    $db->exec('DELETE FROM email_invii');
    $db->exec("UPDATE email_impostazioni SET pro_cartella = 'C:/altrove'");
    verifica($giro() === [] && str_contains($admin->get($pag)['corpo'], 'data-gic="promemoria-fermi"'), 'copia ripristinata altrove: non scrive a nessuno, e lo spiega', $esito);
    $accendi(['pro_riunioni' => '1']);
    verifica(count($giro()) > 0, '...finché non si preme «Salva»', $esito);
    $db->exec('DELETE FROM email_invii');
    unset($config['promemoria']);
    $scriviConfig($config);
    $ora = (int) date('G');
    $m = $giro();
    for ($i = 0; $i < 100 && $ora >= 8 && $ora < 20 && count(arrivati($posta)) < 39; $i++) {
        usleep(100000);
    }
    $n = count(arrivati($posta));
    verifica($ora >= 8 && $ora < 20 ? $n >= 39 : $n === 0, 'senza la modalità di prova: di giorno partono dopo la risposta, di notte no', $esito, (string) $n);
} finally {
    @file_put_contents("$posta/ferma", '1');
    proc_close($smtp);
    array_map('unlink', glob("$posta/*") ?: []);
    @rmdir($posta);
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
