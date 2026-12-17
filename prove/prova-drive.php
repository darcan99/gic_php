<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-drive.php
 *  Descrizione ..: Prova dello specchio dell'archivio su Google Drive
 *                  (R-DRV-1…7) contro un Drive finto (prove/finto-drive.php):
 *                  collegamento OAuth, cartelle Archivio e Riservati, invio,
 *                  spostamento, rinomina, sostituzione e cestino, guasti con
 *                  la coda, invio a pezzi che riprende, token scaduto, file
 *                  e cartelle cancellati a mano, scollegamento.
 *  Versione .....: 0.21.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.21.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 *
 *  Uso: php prove/prova-drive.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-drive.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];
$dirDrive = sys_get_temp_dir() . '/gic-drive-' . bin2hex(random_bytes(3));
$porta = random_int(20000, 40000);
$drive = "http://127.0.0.1:$porta";

function testo(array $r): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function errore(array $r): string
{
    return preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

function pdf(string $testo, int $riempi = 0): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% $testo\n" . str_repeat("% riempitivo\n", $riempi) . "trailer<</Root 1 0 R>>\n%%EOF\n";
}

/** Lo stato del Drive finto. */
function drive(): array
{
    global $dirDrive;
    return json_decode((string) @file_get_contents("$dirDrive/stato.json"), true) ?: ['file' => []];
}

/** Il percorso di un file su Drive, dalla radice: «Gruppo — Archivio (GIC)/verbali/2026/Titolo.pdf». */
function dove(string $id): string
{
    $f = drive()['file'];
    $nomi = [];
    while ($id !== 'root' && isset($f[$id])) {
        array_unshift($nomi, $f[$id]['name']);
        $id = $f[$id]['parents'][0];
    }
    return implode('/', $nomi);
}

/** L'id su Drive del file non cestinato con questo percorso, o ''. */
function cerca(string $percorso): string
{
    foreach (drive()['file'] as $id => $x) {
        if (!$x['trashed'] && dove((string) $id) === $percorso) {
            return (string) $id;
        }
    }
    return '';
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mkdir($dirDrive);
$finto = proc_open([PHP_BINARY, '-S', "127.0.0.1:$porta", __DIR__ . '/finto-drive.php'], [1 => ['file', "$dirDrive/server.log", 'a'], 2 => ['file', "$dirDrive/server.log", 'a']], $tubi, null, ['DRIVE_DIR' => $dirDrive] + getenv());

try {
    for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $porta) === false; $i++) {
        usleep(100000);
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
    // Google → il Drive finto; il lavoro sulla coda prima della risposta, così le verifiche lo trovano fatto.
    $config = require "$cartella/config.php";
    $config['drive'] = ['accesso' => $drive, 'token' => $drive, 'api' => $drive, 'attendi' => true, 'pezzo' => 262144];
    file_put_contents("$cartella/config.php", '<?php return ' . var_export($config, true) . ";\n");
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    echo "Istanza di prova: $base (Drive finto su $drive)\n";
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 1');
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $hash = password_hash('Socio-Prova-1', PASSWORD_DEFAULT);
    $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('u-anna', 'anna@prova.it', '$hash', 'utente', 2, 0)");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Socio-Prova-1']);
    $cart = static fn(string $codice) => (string) $uno("SELECT id_cartella FROM archivio_cartelle WHERE codice = " . $db->quote($codice));
    $doc = static fn(string $titolo) => (string) $uno("SELECT id_documento FROM documenti WHERE titolo = " . $db->quote($titolo));
    $carica = static function (Browser $b, array $campi, string $nome, string $contenuto, string $id = '') use ($cart): array {
        $url = 'index.php?p=documento-modulo' . ($id !== '' ? '&id=' . $id : '');
        $b->get($url);
        return $b->postFile($url, $campi + ['azione' => 'salva', 'id_cartella' => $cart('verbali'), 'anno' => '2026', 'data_documento' => '', 'descrizione' => '',
            'visibilita' => 'soci', 'collegamento' => '', 'rif_tipo' => '', 'rif_id' => ''], 'file', $nome, $contenuto, 'application/pdf');
    };
    $A = 'Gruppo Grotte Prova — Archivio (GIC)';
    $R = 'Gruppo Grotte Prova — Riservati (GIC)';

    // Un documento caricato prima del collegamento: arriva con il primo allineamento.
    $carica($admin, ['titolo' => 'Statuto sociale', 'id_cartella' => $cart('statuto'), 'anno' => '2019'], 'statuto.pdf', pdf('statuto'));

    // ------------------------------------------------------------------
    echo "\n1. Collegamento\n";
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], 'id="drive"') && str_contains($r['corpo'], 'data-gic="drive-credenziali"') && str_contains($r['corpo'], $base . 'drive-ritorno.php'),
        'Configurazione: sezione Google Drive con le istruzioni e l\'indirizzo di ritorno da registrare', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-credenziali', 'client_id' => 'non-va-bene', 'client_secret' => 'segreto-di-prova']);
    verifica(str_contains(errore($r), 'googleusercontent'), 'un ID client sbagliato: respinto', $esito, errore($r));
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-credenziali', 'client_id' => 'prova-123456.apps.googleusercontent.com', 'client_secret' => 'segreto-di-prova']);
    $segreto = (string) $uno('SELECT client_secret_cifrato FROM drive_impostazioni');
    verifica($r['stato'] === 302 && $segreto !== '' && !str_contains($segreto, 'segreto-di-prova'), 'credenziali salvate, il segreto cifrato', $esito, errore($r));
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-collega']);
    parse_str((string) parse_url($r['location'], PHP_URL_QUERY), $verso);
    verifica(str_starts_with($r['location'], "$drive/o/oauth2/v2/auth?") && ($verso['scope'] ?? '') === 'https://www.googleapis.com/auth/drive.file'
          && ($verso['access_type'] ?? '') === 'offline' && ($verso['redirect_uri'] ?? '') === $base . 'drive-ritorno.php' && strlen($verso['state'] ?? '') === 32,
        '«Collega Drive» porta a Google: solo i file creati da GIC, permesso permanente, stato contro le richieste altrui', $esito, $r['location']);
    $r = $admin->get('drive-ritorno.php?code=codice-buono&state=sbagliato');
    $admin->get($r['location']);
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains(testo($r), 'non corrisponde') && (int) $uno('SELECT refresh_token_cifrato IS NULL FROM drive_impostazioni') === 1, 'ritorno con uno stato diverso: niente collegamento', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-collega']);
    parse_str((string) parse_url($r['location'], PHP_URL_QUERY), $verso);
    verifica($anna->get('index.php?p=drive-ritorno&code=codice-buono&state=' . $verso['state'])['stato'] === 403, 'un socio non completa il collegamento: 403', $esito);
    $r = $admin->get('drive-ritorno.php?code=codice-buono&state=' . $verso['state'] . '&altro=ignorato');
    verifica(str_contains($r['location'], 'p=drive-ritorno') && !str_contains($r['location'], 'altro'), 'drive-ritorno.php passa solo codice e stato alla pagina vera', $esito, $r['location']);
    $r = $admin->get($r['location']);
    $conf = $admin->get('index.php?p=configurazione');
    verifica(str_contains(testo($conf), 'Drive collegato all\'account gruppo.grotte@gmail.com') && str_contains($conf['corpo'], 'data-gic="drive-collegato"'), 'collegato all\'account del gruppo', $esito, mb_substr(testo($conf), 0, 200));
    verifica(cerca($A) !== '' && cerca($R) !== '' && drive()['file'][cerca($A)]['parents'] === ['root'], 'su Drive le due cartelle radice, Archivio e Riservati', $esito);
    verifica(cerca("$A/statuto/2019/Statuto sociale.pdf") !== '' && (int) $uno('SELECT COUNT(*) FROM drive_coda') === 0,
        'il documento che c\'era già è arrivato: cartella, anno, titolo come nome', $esito, json_encode(array_map('dove', array_keys(drive()['file']))));
    $id = cerca("$A/statuto/2019/Statuto sociale.pdf");
    verifica($id !== '' && file_get_contents("$dirDrive/contenuti/$id") === pdf('statuto') && drive()['file'][$id]['mimeType'] === 'application/pdf', '...con lo stesso contenuto', $esito);
    verifica(str_contains($admin->get('index.php?p=archivio')['corpo'], 'data-gic="su-drive"') && !str_contains($anna->get('index.php?p=archivio')['corpo'], 'data-gic="su-drive"'),
        'nell\'archivio l\'admin ha il collegamento alla copia su Drive, il socio no', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Lo specchio segue l'archivio\n";
    $r = $carica($admin, ['titolo' => 'Verbale assemblea'], 'verbale.pdf', pdf('verbale'));
    $v = $doc('Verbale assemblea');
    $idV = cerca("$A/verbali/2026/Verbale assemblea.pdf");
    verifica($r['stato'] === 302 && $idV !== '', 'un documento nuovo arriva subito', $esito, errore($r));
    $carica($admin, ['titolo' => 'Verbale assemblea di marzo'], 'v.pdf', pdf('verbale'), $v);
    verifica(cerca("$A/verbali/2026/Verbale assemblea di marzo.pdf") === $idV, 'titolo cambiato: rinominato, stesso file', $esito);
    $carica($admin, ['titolo' => 'Verbale assemblea di marzo', 'id_cartella' => $cart('corrispondenza'), 'anno' => '2025'], 'v.pdf', pdf('verbale'), $v);
    verifica(cerca("$A/corrispondenza/2025/Verbale assemblea di marzo.pdf") === $idV, 'cartella e anno cambiati: spostato', $esito, dove($idV));
    $carica($admin, ['titolo' => 'Verbale assemblea di marzo', 'id_cartella' => $cart('corrispondenza'), 'anno' => '2025'], 'firmato.pdf', pdf('verbale firmato'), $v);
    verifica(file_get_contents("$dirDrive/contenuti/$idV") === pdf('verbale firmato') && cerca("$A/corrispondenza/2025/Verbale assemblea di marzo.pdf") === $idV, 'file sostituito: contenuto nuovo, stesso file su Drive', $esito);
    $carica($admin, ['titolo' => 'Verbale assemblea di marzo', 'id_cartella' => $cart('corrispondenza'), 'anno' => '2025', 'visibilita' => 'admin'], '', '', $v);
    verifica(cerca("$R/corrispondenza/2025/Verbale assemblea di marzo.pdf") === $idV, 'diventato «solo admin»: passa nei Riservati', $esito, dove($idV));
    $carica($anna, ['titolo' => 'Certificato medico Anna', 'id_cartella' => $cart('soci')], 'cert.pdf', pdf('certificato'));
    verifica(cerca("$R/soci/2026/Certificato medico Anna.pdf") !== '' && cerca("$A/soci/2026/Certificato medico Anna.pdf") === '', 'il certificato caricato dalla socia va nei Riservati', $esito);
    $admin->get('index.php?p=documento-modulo&id=' . $v);
    $admin->post('index.php?p=documento-modulo&id=' . $v, ['azione' => 'elimina']);
    verifica(drive()['file'][$idV]['trashed'] === true && (int) $uno("SELECT COUNT(*) FROM drive_file WHERE id_documento = '$v'") === 0, 'documento eliminato: la copia va nel cestino di Drive', $esito);
    $admin->get('index.php?p=documento-modulo');
    $admin->post('index.php?p=documento-modulo', ['azione' => 'salva', 'titolo' => 'Regolamento su Drive', 'id_cartella' => $cart('statuto'), 'anno' => '2026', 'data_documento' => '', 'descrizione' => '',
        'visibilita' => 'soci', 'collegamento' => 'https://drive.google.com/file/d/xyz/view', 'rif_tipo' => '', 'rif_id' => '']);
    verifica($doc('Regolamento su Drive') !== '' && cerca("$A/statuto/2026/Regolamento su Drive.") === '' && (int) $uno('SELECT COUNT(*) FROM drive_coda') === 0, 'un documento con il solo collegamento non ha niente da copiare', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Quando Google non risponde\n";
    touch("$dirDrive/guasto");
    $r = $carica($admin, ['titolo' => 'Bilancio 2026'], 'bil.pdf', pdf('bilancio'));
    $b = $doc('Bilancio 2026');
    verifica($r['stato'] === 302 && $b !== '' && (int) $uno("SELECT tentativi FROM drive_coda WHERE id_documento = '$b'") === 1, 'Drive guasto: il documento si salva lo stesso e resta in coda', $esito, errore($r));
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], 'data-gic="drive-errori"') && str_contains(testo($r), 'Bilancio 2026') && str_contains(testo($r), 'HTTP 503'), 'Configurazione mostra cosa non è partito e perché', $esito);
    $r = $anna->get('index.php?p=home');
    verifica($r['stato'] === 200 && (int) $uno("SELECT tentativi FROM drive_coda WHERE id_documento = '$b'") === 1, 'prima della nuova prova, le pagine non ritentano', $esito);
    unlink("$dirDrive/guasto");
    $db->exec("UPDATE drive_coda SET prossimo = prossimo - INTERVAL 2 MINUTE");
    $db->exec("UPDATE drive_impostazioni SET ultimo_giro = ultimo_giro - INTERVAL 1 MINUTE");
    $anna->get('index.php?p=home');
    verifica(cerca("$A/verbali/2026/Bilancio 2026.pdf") !== '' && (int) $uno('SELECT COUNT(*) FROM drive_coda') === 0, 'scaduta l\'attesa, la pagina di un socio qualunque svuota la coda (niente cron)', $esito, json_encode($db->query('SELECT * FROM drive_coda')->fetchAll()) . json_encode($db->query('SELECT ultimo_giro, NOW() FROM drive_impostazioni')->fetch()));

    // ------------------------------------------------------------------
    echo "\n4. File grossi a pezzi, che riprendono\n";
    touch("$dirDrive/interrompi");
    $grosso = pdf('rilievo', 60000);
    $carica($admin, ['titolo' => 'Rilievo grande', 'id_cartella' => $cart('attivita')], 'rilievo.pdf', $grosso);
    $g = $doc('Rilievo grande');
    $c = $db->query("SELECT * FROM drive_coda WHERE id_documento = '$g'")->fetch();
    verifica($c && (int) $c['inviati'] === 262144 && $c['sessione'] !== null && str_contains((string) $c['errore'], '503'), 'interrotto al secondo pezzo: la coda ricorda sessione e byte inviati', $esito, json_encode($c));
    $pezziPrima = (int) drive()['pezzi'];
    $admin->get('index.php?p=configurazione');
    $admin->post('index.php?p=configurazione', ['azione' => 'drive-riprova']);
    $idG = cerca("$A/attivita/2026/Rilievo grande.pdf");
    verifica($idG !== '' && md5_file("$dirDrive/contenuti/$idG") === md5($grosso) && (int) drive()['pezzi'] - $pezziPrima === 1 + (int) ceil((strlen($grosso) - 262144) / 262144),
        'ripreso da dove era rimasto (chiesto a Google a che punto era): niente reinvio del primo pezzo, file intero', $esito, (string) ((int) drive()['pezzi'] - $pezziPrima));

    // ------------------------------------------------------------------
    echo "\n5. Token, file e cartelle spariti\n";
    $rinnovi = (int) drive()['rinnovi'];
    touch("$dirDrive/scaduto");
    $carica($admin, ['titolo' => 'Lettera al Comune', 'id_cartella' => $cart('corrispondenza')], 'lettera.pdf', pdf('lettera'));
    verifica(cerca("$A/corrispondenza/2026/Lettera al Comune.pdf") !== '' && (int) drive()['rinnovi'] === $rinnovi + 1, 'access token scaduto: si rinnova da sé', $esito);
    $s = json_decode((string) file_get_contents("$dirDrive/stato.json"), true);
    $s['file'][cerca("$A/statuto/2019/Statuto sociale.pdf")]['trashed'] = true;
    $s['file'][cerca("$A/corrispondenza/2026")]['trashed'] = true;
    file_put_contents("$dirDrive/stato.json", json_encode($s));
    $carica($admin, ['titolo' => 'Statuto sociale 2019', 'id_cartella' => $cart('statuto'), 'anno' => '2019'], '', '', $doc('Statuto sociale'));
    verifica(cerca("$A/statuto/2019/Statuto sociale 2019.pdf") !== '', 'file cancellato a mano su Drive: si ricrea', $esito, (string) $uno('SELECT errore FROM drive_coda'));
    $carica($admin, ['titolo' => 'Seconda lettera', 'id_cartella' => $cart('corrispondenza')], 'lettera2.pdf', pdf('lettera 2'));
    verifica(cerca("$A/corrispondenza/2026/Seconda lettera.pdf") !== '', 'cartella cancellata a mano: si ricrea', $esito, (string) $uno('SELECT errore FROM drive_coda'));

    // ------------------------------------------------------------------
    echo "\n6. Copie, permessi, scollegamento\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copia = $admin->get($r['location'])['corpo'];
    verifica($copia !== '' && !str_contains($copia, 'drive_') && !str_contains($copia, 'rt-gruppo'), 'la copia di sicurezza non contiene né le tabelle né i token di Drive', $esito);
    $anna->get('index.php?p=home');
    verifica($anna->post('index.php?p=configurazione', ['azione' => 'drive-scollega'])['stato'] === 403, 'un socio non scollega Drive', $esito);
    $inviati = (int) $uno('SELECT COUNT(*) FROM drive_file');
    $admin->get('index.php?p=configurazione');
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-allinea']);
    verifica($r['stato'] === 302 && (int) $uno('SELECT COUNT(*) FROM drive_file') === $inviati && (int) $uno('SELECT COUNT(*) FROM drive_coda') === 0, '«Riallinea tutto» su uno specchio già a posto non duplica niente', $esito);
    $quanti = count(array_filter(drive()['file'], static fn($x) => !$x['trashed']));
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-scollega']);
    verifica($r['stato'] === 302 && in_array('rt-gruppo', drive()['revocati'], true) && (int) $uno('SELECT COUNT(*) FROM drive_file') === 0
          && (int) $uno('SELECT refresh_token_cifrato IS NULL FROM drive_impostazioni') === 1, 'scollegato: permesso revocato e GIC dimentica', $esito);
    verifica(count(array_filter(drive()['file'], static fn($x) => !$x['trashed'])) === $quanti, '...ma i file restano su Drive', $esito);
    $carica($admin, ['titolo' => 'Dopo lo scollegamento'], 'dopo.pdf', pdf('dopo'));
    verifica((int) $uno('SELECT COUNT(*) FROM drive_coda') === 0 && $doc('Dopo lo scollegamento') !== '', 'scollegato, l\'archivio funziona senza coda', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'drive-collega']);
    parse_str((string) parse_url($r['location'], PHP_URL_QUERY), $verso);
    $r = $admin->get('drive-ritorno.php?code=codice-buono&state=' . $verso['state']);
    $admin->get($r['location']);
    $vivi = array_filter(drive()['file'], static fn($x) => !$x['trashed']);
    verifica(count($vivi) === $quanti + 1 && cerca("$A/verbali/2026/Dopo lo scollegamento.pdf") !== '' && (int) $uno('SELECT COUNT(*) FROM drive_file') === $inviati + 1,
        'ricollegato lo stesso account: riusa cartelle e file identici, invia solo il nuovo', $esito, count($vivi) . ' / ' . $quanti);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
    if (is_resource($finto)) {
        proc_terminate($finto);
        proc_close($finto);
    }
    elimina($dirDrive);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
