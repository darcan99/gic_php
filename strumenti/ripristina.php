<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: strumenti/ripristina.php
 *  Descrizione ..: Ripristino di un backup completo su un server nuovo,
 *                  sul modello di Kickstart di Akeeba. Si carica via FTP
 *                  nella cartella del sito, accanto al pacchetto (.zip), e
 *                  si apre dal browser: estrae l'applicativo e i file,
 *                  crea le tabelle in un database vuoto, le riempie, scrive
 *                  config.php e alla fine cancella sé stesso e il pacchetto.
 *
 *                  Funziona solo dove GIC-PHP non è installato (nessun
 *                  config.php accanto): su un sito che c'è già il ripristino
 *                  si fa da Configurazione. Finché resta sul server chiunque
 *                  lo apra può usarlo: va lanciato subito dopo il caricamento.
 *
 *                  Fino all'estrazione non può usare le classi di GIC (non
 *                  ci sono ancora): la prima parte è autonoma.
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.0 2026-12-17  D.Candela  Prima stesura.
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

$qui = str_replace('\\', '/', __DIR__);
$esc = static fn(string $t): string => htmlspecialchars($t, ENT_QUOTES | ENT_HTML5, 'UTF-8');

function ripPagina(string $corpo): never
{
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Ripristino · GIC-PHP</title><style>body{font-family:system-ui,sans-serif;max-width:38rem;margin:2rem auto;padding:0 1rem;line-height:1.45}'
       . 'label{display:block;margin:.6rem 0 .2rem;font-weight:600}input,select{width:100%;padding:.45rem;box-sizing:border-box}'
       . 'fieldset{border:1px solid #ccc;border-radius:.4rem;margin:1rem 0;padding:.5rem 1rem 1rem}button{margin-top:1rem;padding:.6rem 1.2rem;font-size:1rem}'
       . '.errore{background:#f8d7da;border:1px solid #f1aeb5;padding:.7rem;border-radius:.4rem}.ok{background:#d1e7dd;border:1px solid #a3cfbb;padding:.7rem;border-radius:.4rem}'
       . '.nota{color:#555;font-size:.9rem}</style></head><body><h1>Ripristino di GIC-PHP</h1>' . $corpo . '</body></html>';
    exit;
}

if (is_file("$qui/config.php")) {
    http_response_code(403);
    ripPagina('<p class="errore">GIC-PHP è già installato in questa cartella (c\'è <code>config.php</code>). '
        . 'Su un sito che funziona il ripristino si fa da Configurazione → Backup completo. Cancella questo file dal server.</p>');
}
if (!class_exists('ZipArchive') || PHP_VERSION_ID < 80100) {
    ripPagina('<p class="errore">Servono PHP 8.1 o più recente e l\'estensione zip. Qui: PHP ' . $esc(PHP_VERSION)
        . (class_exists('ZipArchive') ? '' : ', senza zip') . '.</p>');
}

// Un gettone in un cookie e nel modulo: un modulo inviato da un altro sito non passa.
$gettone = is_string($_COOKIE['gic_ripristino'] ?? null) && preg_match('/^[0-9a-f]{32}$/', $_COOKIE['gic_ripristino']) ? $_COOKIE['gic_ripristino'] : bin2hex(random_bytes(16));
setcookie('gic_ripristino', $gettone, ['httponly' => true, 'samesite' => 'Strict']);

$pacchetti = array_map('basename', glob("$qui/*.zip") ?: []);
$campi = ['pacchetto' => $pacchetti[0] ?? '', 'host' => 'localhost', 'porta' => '3306', 'nome' => '', 'utente' => ''];
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $c) {
        $campi[$c] = is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
    }
    $parola = is_string($_POST['parola'] ?? null) ? $_POST['parola'] : '';
    $passwordDb = is_string($_POST['password_db'] ?? null) ? $_POST['password_db'] : '';
    try {
        if (!hash_equals($gettone, is_string($_POST['gettone'] ?? null) ? $_POST['gettone'] : '')) {
            throw new DomainException('Il modulo è scaduto: ricarica la pagina e riprova.');
        }
        if (!in_array($campi['pacchetto'], $pacchetti, true)) {
            throw new DomainException('Scegli il pacchetto.');
        }
        if ($campi['nome'] === '' || $campi['utente'] === '') {
            throw new DomainException('Nome del database e utente del database sono obbligatori.');
        }

        // 1. Il pacchetto: di GIC, e leggibile con la parola data.
        $zip = new ZipArchive();
        if ($zip->open("$qui/{$campi['pacchetto']}", ZipArchive::RDONLY) !== true) {
            throw new DomainException('Il file non è un archivio ZIP leggibile.');
        }
        $d = json_decode((string) $zip->getFromName('gic-pacchetto.json'), true);
        if (!is_array($d) || ($d['formato'] ?? '') !== 'gic-php-pacchetto') {
            throw new DomainException('Questo ZIP non è un pacchetto di GIC-PHP.');
        }
        if (!empty($d['cifrato'])) {
            if ($parola === '') {
                throw new DomainException('Il pacchetto è cifrato: scrivi la parola d\'ordine.');
            }
            $zip->setPassword($parola);
        }
        $config = json_decode((string) $zip->getFromName('config.json'), true);
        if (!is_array($config)) {
            throw new DomainException(!empty($d['cifrato']) ? 'Parola d\'ordine sbagliata.' : 'Il pacchetto è rovinato: config.json non si legge.');
        }

        // 2. Prima di toccare i file, il database: deve rispondere ed essere vuoto.
        try {
            $pdo = new PDO("mysql:host={$campi['host']};port=" . (int) $campi['porta'] . ";dbname={$campi['nome']};charset=utf8mb4", $campi['utente'], $passwordDb,
                [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        } catch (PDOException $ex) {
            throw new DomainException('Connessione al database non riuscita: controlla indirizzo, porta, nome, utente e password. (' . $ex->getCode() . ')');
        }
        if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn() > 0) {
            throw new DomainException('Il database «' . $campi['nome'] . '» non è vuoto: per non cancellare niente per sbaglio, il ripristino vuole un database nuovo.');
        }
        $pdo = null;

        // 3. L'applicativo, dalla cartella codice/ del pacchetto.
        $n = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $nome = (string) $zip->getNameIndex($i);
            if (!str_starts_with($nome, 'codice/') || str_ends_with($nome, '/')) {
                continue;
            }
            $rel = substr($nome, 7);
            if ($rel === '' || $rel === 'ripristina.php' || preg_match('/^config\.php/', $rel)) {
                continue;
            }
            if (str_contains($rel, '\\') || str_contains($rel, ':') || str_starts_with($rel, '/') || preg_match('~(^|/)\.\.?(/|$)~', $rel)) {
                throw new DomainException("Il pacchetto contiene un percorso non valido: $nome");
            }
            $contenuto = $zip->getFromIndex($i);
            if ($contenuto === false) {
                throw new DomainException("Il pacchetto è rovinato: $nome non si legge.");
            }
            if (!is_dir(dirname("$qui/$rel")) && !mkdir(dirname("$qui/$rel"), 0775, true) && !is_dir(dirname("$qui/$rel"))) {
                throw new DomainException('Impossibile creare la cartella ' . dirname($rel) . ': la cartella del sito deve essere scrivibile.');
            }
            if (file_put_contents("$qui/$rel", $contenuto) === false) {
                throw new DomainException("Impossibile scrivere $rel: la cartella del sito deve essere scrivibile.");
            }
            $n++;
        }
        if ($n === 0 || !is_file("$qui/app/bootstrap.php")) {
            throw new DomainException('Il pacchetto non contiene l\'applicativo.');
        }

        // 4. Da qui ci sono le classi di GIC.
        ob_start();
        require "$qui/app/bootstrap.php";
        ob_end_clean();
        Pacchetto::estrai($zip, 'dati/', GIC_ROOT . '/dati');
        Configurazione::cartellaDati('pacchetti');
        $pdo = Db::connetti($campi['host'], (int) $campi['porta'], $campi['nome'], $campi['utente'], $passwordDb);
        Schema::installa($pdo);
        Pacchetto::caricaDatabase($pdo, $zip);
        $zip->close();
        Config::scrivi(GIC_CONFIG, ['db' => ['host' => $campi['host'], 'porta' => (int) $campi['porta'], 'nome' => $campi['nome'],
            'utente' => $campi['utente'], 'password' => $passwordDb]] + $config);

        // 5. Pulizia: il pacchetto contiene tutto, e questo file non deve restare.
        @unlink("$qui/{$campi['pacchetto']}");
        @unlink(__FILE__);
        setcookie('gic_ripristino', '', ['expires' => 1]);
        ripPagina('<p class="ok" data-gic="ripristinato">Ripristino completato: ' . $esc((string) ($d['gruppo'] ?? '')) . ', dati del '
            . $esc((new DateTimeImmutable((string) $d['creato_il']))->format('d/m/Y H:i')) . '.</p>'
            . '<p>Il pacchetto e ripristina.php sono stati cancellati dal server' . (is_file(__FILE__) ? ' — <strong>ripristina.php no: cancellalo a mano</strong>' : '') . '.</p>'
            . '<p>Si entra con le stesse utenze e password di prima. Se il sito ha un indirizzo diverso e Google Drive era collegato, '
            . 'in Configurazione va aggiunto il nuovo indirizzo di ritorno al progetto Google.</p><p><a href="index.php">Vai all\'accesso</a></p>');
    } catch (DomainException | RuntimeException $ex) {
        $errore = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('GIC-PHP ripristina.php: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
        $errore = 'Il ripristino si è fermato: ' . $ex->getMessage();
    }
}

ob_start();
?>
<p>Rimette su questo server un <strong>backup completo</strong> di GIC-PHP: applicativo, documenti e dati, utenze comprese.
Serve un database MySQL o MariaDB <strong>vuoto</strong>, creato dal pannello dell'hosting.</p>
<?php if ($errore !== ''): ?><p class="errore" data-gic="errore"><?= $esc($errore) ?></p><?php endif; ?>
<?php if ($pacchetti === []): ?>
<p class="errore">Nessun pacchetto (.zip) in questa cartella: caricalo via FTP accanto a ripristina.php e ricarica la pagina.</p>
<?php else: ?>
<form method="post" action="ripristina.php">
  <input type="hidden" name="gettone" value="<?= $esc($gettone) ?>">
  <fieldset><legend>Pacchetto</legend>
    <label for="pacchetto">File</label>
    <select id="pacchetto" name="pacchetto"><?php foreach ($pacchetti as $p): ?><option<?= $p === $campi['pacchetto'] ? ' selected' : '' ?>><?= $esc($p) ?></option><?php endforeach; ?></select>
    <label for="parola">Parola d'ordine, se è cifrato</label>
    <input type="password" id="parola" name="parola" autocomplete="off">
  </fieldset>
  <fieldset><legend>Database</legend>
    <label for="host">Indirizzo del server</label><input id="host" name="host" required value="<?= $esc($campi['host']) ?>">
    <label for="porta">Porta</label><input id="porta" name="porta" inputmode="numeric" required value="<?= $esc($campi['porta']) ?>">
    <label for="nome">Nome del database</label><input id="nome" name="nome" required value="<?= $esc($campi['nome']) ?>">
    <label for="utente">Utente</label><input id="utente" name="utente" required autocomplete="off" value="<?= $esc($campi['utente']) ?>">
    <label for="password_db">Password</label><input type="password" id="password_db" name="password_db" autocomplete="off">
  </fieldset>
  <button type="submit">Ripristina</button>
  <p class="nota">Può volerci qualche minuto se l'archivio è grande: non chiudere la pagina.</p>
</form>
<?php endif;
ripPagina((string) ob_get_clean());
