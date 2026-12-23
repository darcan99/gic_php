<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: demo/index.php
 *  Descrizione ..: Installatore della demo, dal browser: al posto di
 *                  installa.php installa GIC-PHP con un gruppo inventato
 *                  (soci, magazzino, attività, contabilità, riunioni,
 *                  archivio, scuola) e le utenze di prova note a tutti.
 *
 *                  Si apre come «indirizzo-del-sito/demo/». Funziona solo
 *                  su un GIC non ancora installato (nessun config.php) e
 *                  con un database vuoto. I dati li scrive
 *                  demo/dati-demo.php, lo stesso di strumenti/demo.php.
 *
 *                  Per inserirli passa dall'applicazione via HTTP, come un
 *                  utente: il server deve poter aprire il proprio indirizzo
 *                  (allow_url_fopen attivo).
 *
 *                  Solo per provare GIC: le password sono pubbliche.
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.1 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Utenza di Giulia, la tesoriera.
 *  0.35.0 2026-12-23  D.Candela  Funziona anche con set_time_limit o ini_set disattivate.
 * ============================================================================
 */

/*
 * Alcuni hosting disattivano queste funzioni. In PHP 8 chiamarne una
 * disattivata ferma la pagina, e la @ non basta: qui diventano un «no».
 */
if (!function_exists('set_time_limit')) {
    function set_time_limit(int $seconds): bool
    {
        return false;
    }
}
if (!function_exists('ini_set')) {
    function ini_set(string $option, $value): string|false
    {
        return false;
    }
}

error_reporting(E_ALL);
ini_set('display_errors', '0');
@set_time_limit(0);
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'");

$radice = str_replace('\\', '/', dirname(__DIR__));
$esc = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');

function demoPagina(string $corpo): never
{
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Demo · GIC-PHP</title><style>body{font-family:system-ui,sans-serif;max-width:38rem;margin:2rem auto;padding:0 1rem;line-height:1.45}'
       . 'label{display:block;margin:.6rem 0 .2rem;font-weight:600}input{width:100%;padding:.45rem;box-sizing:border-box}'
       . 'input[type=checkbox]{width:auto;margin-right:.4rem}fieldset{border:1px solid #ccc;border-radius:.4rem;margin:1rem 0;padding:.5rem 1rem 1rem}'
       . 'button{margin-top:1rem;padding:.6rem 1.2rem;font-size:1rem}table{border-collapse:collapse;margin:.5rem 0}td,th{border:1px solid #ccc;padding:.3rem .6rem;text-align:left}'
       . '.errore{background:#f8d7da;border:1px solid #f1aeb5;padding:.7rem;border-radius:.4rem}.ok{background:#d1e7dd;border:1px solid #a3cfbb;padding:.7rem;border-radius:.4rem}'
       . '.avviso{background:#fff3cd;border:1px solid #ffe69c;padding:.7rem;border-radius:.4rem}.nota{color:#555;font-size:.9rem}</style></head>'
       . '<body><h1>Demo di GIC-PHP</h1>' . $corpo . '</body></html>';
    exit;
}

if (is_file("$radice/config.php")) {
    http_response_code(403);
    demoPagina('<p class="errore">GIC-PHP è già installato qui (c\'è <code>config.php</code>): la demo si installa solo su una copia nuova, '
        . 'per non mescolare dati inventati con quelli veri.</p><p><a href="../index.php">Vai all\'accesso</a></p>');
}
if (!filter_var(ini_get('allow_url_fopen'), FILTER_VALIDATE_BOOLEAN)) {
    demoPagina('<p class="errore">Su questo server PHP non può aprire indirizzi web (<code>allow_url_fopen</code> spento): '
        . 'l\'installatore della demo passa dall\'applicazione come un utente e non può funzionare. '
        . 'In alternativa, da riga di comando: <code>php strumenti/demo.php …</code>.</p>');
}

// Indirizzo del sito, visto da fuori: lo stesso con cui è stata aperta questa pagina, senza «/demo/».
$https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443
    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
$cartellaWeb = rtrim(str_replace('\\', '/', dirname(dirname((string) $_SERVER['SCRIPT_NAME']))), '/');
$base = ($https ? 'https' : 'http') . '://' . $_SERVER['HTTP_HOST'] . $cartellaWeb . '/';

$gettone = is_string($_COOKIE['gic_demo'] ?? null) && preg_match('/^[0-9a-f]{32}$/', $_COOKIE['gic_demo']) ? $_COOKIE['gic_demo'] : bin2hex(random_bytes(16));
setcookie('gic_demo', $gettone, ['httponly' => true, 'samesite' => 'Strict']);

$campi = ['host' => 'localhost', 'porta' => '3306', 'nome' => '', 'utente' => ''];
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $c) {
        $campi[$c] = is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
    }
    $dbPassword = is_string($_POST['password_db'] ?? null) ? $_POST['password_db'] : '';
    try {
        if (!hash_equals($gettone, is_string($_POST['gettone'] ?? null) ? $_POST['gettone'] : '')) {
            throw new DomainException('Il modulo è scaduto: ricarica la pagina e riprova.');
        }
        if (($_POST['capisco'] ?? '') !== '1') {
            throw new DomainException('Conferma di aver capito che la demo ha password note a tutti.');
        }
        if ($campi['nome'] === '' || $campi['utente'] === '') {
            throw new DomainException('Nome del database e utente del database sono obbligatori.');
        }
        try {
            $db = new PDO("mysql:host={$campi['host']};port=" . (int) $campi['porta'] . ";dbname={$campi['nome']};charset=utf8mb4", $campi['utente'], $dbPassword,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $ex) {
            throw new DomainException('Connessione al database non riuscita: controlla indirizzo, porta, nome, utente e password. (' . $ex->getCode() . ')');
        }
        if ((int) $db->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() > 0) {
            throw new DomainException('Il database «' . $campi['nome'] . '» non è vuoto: la demo vuole un database nuovo.');
        }

        // 1. L'installazione normale, fatta come la farebbe un utente.
        require $radice . '/prove/Browser.php';
        $admin = new Browser($base);
        $admin->get('installa.php');
        $r = $admin->post('installa.php', ['host' => $campi['host'], 'porta' => $campi['porta'], 'nome' => $campi['nome'], 'utente' => $campi['utente'],
            'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Speleologico Demo', 'email' => 'admin@demo.it',
            'password' => 'Demo-Admin-1', 'conferma' => 'Demo-Admin-1']);
        if (!str_contains($r['corpo'], 'Installazione completata')) {
            throw new DomainException($r['stato'] === 0
                ? "Il server non riesce ad aprire il proprio indirizzo ($base): l'installatore della demo non può funzionare qui. Da riga di comando: php strumenti/demo.php …"
                : "L'installazione non è riuscita (risposta HTTP {$r['stato']} da {$base}installa.php).");
        }

        // 2. I dati inventati.
        define('GIC_DEMO', true);
        try {
            require __DIR__ . '/dati-demo.php';
        } catch (Throwable $ex) {
            error_log('GIC-PHP demo: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
            throw new DomainException('GIC è installato, ma il caricamento dei dati della demo si è fermato: ' . $ex->getMessage()
                . '. Per riprovare cancella config.php e svuota il database.');
        }
        $conta = static fn(string $t): int => (int) $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
        $righe = '';
        foreach (['soci' => 'Soci', 'materiale' => 'Articoli di magazzino', 'attivita' => 'Attività', 'contabilita_movimenti' => 'Movimenti di prima nota',
                  'ricevute' => 'Ricevute', 'note_spese' => 'Note spese', 'riunioni' => 'Riunioni', 'documenti' => 'Documenti', 'corsi' => 'Corsi', 'allievi' => 'Allievi'] as $t => $etichetta) {
            $righe .= '<tr><td>' . $etichetta . '</td><td>' . $conta($t) . '</td></tr>';
        }
        setcookie('gic_demo', '', ['expires' => 1]);
        demoPagina('<p class="ok" data-gic="demo-pronta">Demo installata.</p>'
            . '<table><tr><th>Utenza</th><th>Password</th><th>Ruolo</th></tr>'
            . '<tr><td>admin@demo.it</td><td>Demo-Admin-1</td><td>amministratore</td></tr>'
            . '<tr><td>anna@demo.it</td><td>Demo-Socio-1</td><td>socia</td></tr>'
            . '<tr><td>luca@demo.it</td><td>Demo-Socio-1</td><td>socio</td></tr>'
            . '<tr><td>giulia@demo.it</td><td>Demo-Socio-1</td><td>tesoriera</td></tr></table>'
            . '<table>' . $righe . '</table>'
            . '<p><a href="../index.php?p=login">Vai all\'accesso</a></p>'
            . '<p class="nota">Le email dei soci sono su example.org: nessun messaggio arriva a persone vere.</p>');
    } catch (DomainException $ex) {
        $errore = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('GIC-PHP demo: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
        $errore = 'L\'installazione della demo si è fermata: ' . $ex->getMessage();
    }
}

ob_start();
?>
<p>Installa GIC-PHP con un <strong>gruppo speleologico inventato</strong>, per provarlo: soci, magazzino, attività e progetti, prima nota e ricevute,
note spese, assemblee, archivio dei documenti, scuola di speleologia.</p>
<p class="avviso"><strong>Solo per provare.</strong> Le utenze della demo hanno password scritte qui e su GitHub: non usarla per i dati veri del gruppo.
Per un'installazione vera apri <a href="../installa.php">installa.php</a>.</p>
<?php if ($errore !== ''): ?><p class="errore" data-gic="errore"><?= $esc($errore) ?></p><?php endif; ?>
<form method="post" action="index.php">
  <input type="hidden" name="gettone" value="<?= $esc($gettone) ?>">
  <fieldset><legend>Database vuoto</legend>
    <label for="host">Indirizzo del server</label><input id="host" name="host" required value="<?= $esc($campi['host']) ?>">
    <label for="porta">Porta</label><input id="porta" name="porta" inputmode="numeric" required value="<?= $esc($campi['porta']) ?>">
    <label for="nome">Nome del database</label><input id="nome" name="nome" required value="<?= $esc($campi['nome']) ?>">
    <label for="utente">Utente</label><input id="utente" name="utente" required autocomplete="off" value="<?= $esc($campi['utente']) ?>">
    <label for="password_db">Password</label><input type="password" id="password_db" name="password_db" autocomplete="off">
  </fieldset>
  <label><input type="checkbox" name="capisco" value="1" required>Ho capito che è una demo con password note a tutti</label>
  <button type="submit">Installa la demo</button>
  <p class="nota">Ci vuole circa un minuto: non chiudere la pagina.</p>
</form>
<?php
demoPagina((string) ob_get_clean());
