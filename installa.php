<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: installa.php
 *  Descrizione ..: Installazione dal browser: collega il database, crea lo
 *                  schema, crea il primo amministratore e scrive config.php.
 *
 *                  Sostituisce i passi a mano dell'originale (incollare lo
 *                  script nell'editor SQL di Supabase, creare l'utente,
 *                  eseguire 002_primo_admin.sql).
 *
 *                  Funziona solo finché config.php non esiste: dopo, rifiuta.
 *                  Se un tentativo si interrompe dopo aver creato lo schema ma
 *                  prima dell'amministratore, il successivo riprende da lì
 *                  invece di rifiutare un database "non vuoto".
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.35.0 2026-12-23  D.Candela  Prima controlla il server e dice che cosa manca.
 * ============================================================================
 */

require_once __DIR__ . '/app/requisiti.php';

// Prima di tutto il resto, che con un PHP vecchio non si aprirebbe nemmeno.
$mancanti = is_file(__DIR__ . '/config.php') ? array() : gicRequisitiMancanti(gicRequisiti(__DIR__));
if ($mancanti !== array()) {
    http_response_code(503);
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8"><title>Installazione · GIC-PHP</title></head>'
        . '<body style="font-family:sans-serif;max-width:36rem;margin:2rem auto;padding:0 1rem"><h1>Il server non è ancora pronto</h1>'
        . '<p>GIC-PHP non si può installare finché manca:</p><ul data-gic="mancanti">';
    foreach ($mancanti as $m) {
        echo '<li><strong>' . htmlspecialchars($m['nome'], ENT_QUOTES, 'UTF-8') . '</strong>. ' . htmlspecialchars($m['nota'], ENT_QUOTES, 'UTF-8') . '</li>';
    }
    echo '</ul><p>Sistemalo dal pannello dell\'hosting e ricarica questa pagina.</p></body></html>';
    exit;
}

require_once __DIR__ . '/app/bootstrap.php';

if (Config::caricata()) {
    http_response_code(403);
    gicPaginaInstallazione('<div class="alert alert-info">GIC-PHP è già installato. '
        . 'Per reinstallarlo bisogna prima togliere <code>config.php</code> dal server.</div>'
        . '<a href="index.php" class="btn btn-primary">Vai all\'accesso</a>');
    exit;
}

$campi = [
    'host' => 'localhost', 'porta' => '3306', 'nome' => '', 'utente' => '',
    'nome_gruppo' => '', 'email' => '',
];
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $c) {
        $campi[$c] = is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
    }
    $passwordDb = is_string($_POST['password_db'] ?? null) ? $_POST['password_db'] : '';
    $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
    $conferma = is_string($_POST['conferma'] ?? null) ? $_POST['conferma'] : '';

    try {
        Auth::esigiToken();
        if ($campi['nome'] === '' || $campi['utente'] === '') {
            throw new RegolaEccezione('Nome del database e utente del database sono obbligatori.');
        }
        // I dati dell'amministratore si controllano PRIMA di toccare il
        // database: un errore di battitura non deve lasciare uno schema a metà.
        if (filter_var($campi['email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new RegolaEccezione("Scrivi un indirizzo email valido per l'amministratore.");
        }
        Password::verificaNuova($password, $conferma);

        try {
            $pdo = Db::connetti($campi['host'], (int) $campi['porta'], $campi['nome'], $campi['utente'], $passwordDb);
        } catch (PDOException $e) {
            // Il messaggio di PDO può contenere l'utente: si dice cosa
            // controllare, non si ripete la risposta del server.
            throw new RegolaEccezione('Connessione al database non riuscita: controlla indirizzo, porta, nome, utente e password. ('
                . $e->getCode() . ')');
        }

        $presenti = Schema::tabellePresenti($pdo);
        $ripresa = $presenti === Schema::TABELLE
            && (int) $pdo->query('SELECT COUNT(*) FROM utenti')->fetchColumn() === 0;
        if (!$ripresa) {
            Schema::installa($pdo);
        }
        Utenti::creaPrimoAdmin($pdo, $campi['email'], $password, $conferma);
        if ($campi['nome_gruppo'] !== '') {
            $pdo->prepare('UPDATE configurazione_gruppo SET nome_gruppo = ?, nome_app = ? WHERE id = 1')
                ->execute([$campi['nome_gruppo'], $campi['nome_gruppo']]);
        }

        Config::scrivi(GIC_CONFIG, [
            'db' => [
                'host' => $campi['host'], 'porta' => (int) $campi['porta'], 'nome' => $campi['nome'],
                'utente' => $campi['utente'], 'password' => $passwordDb,
            ],
            'sistema'   => ['debug' => false, 'fusoOrario' => 'Europe/Rome'],
            'sicurezza' => ['durataSessioneMinuti' => 120, 'segreto' => bin2hex(random_bytes(32))],
        ]);

        gicPaginaInstallazione('<div class="alert alert-success">Installazione completata.</div>'
            . '<p>Entra con l\'email e la password dell\'amministratore che hai appena scelto.</p>'
            . '<a href="index.php?p=login" class="btn btn-primary">Vai all\'accesso</a>');
        exit;
    } catch (RegolaEccezione | AuthEccezione $e) {
        $errore = $e->getMessage();
    }
}

$e = static function (string $c) use (&$campi): string {
    return Testo::esc($campi[$c]);
};
ob_start();
?>
<p>Serve un database MySQL o MariaDB <strong>vuoto</strong>, creato dal pannello dell'hosting.</p>
<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert"><?= Testo::esc($errore) ?></div>
<?php endif; ?>
<form method="post" action="installa.php">
  <?= Auth::campoToken() ?>
  <fieldset class="card card-body mb-3">
    <legend class="h6">Database</legend>
    <div class="row g-2">
      <div class="col-8"><label class="form-label" for="host">Indirizzo del server</label>
        <input class="form-control" id="host" name="host" required value="<?= $e('host') ?>"></div>
      <div class="col-4"><label class="form-label" for="porta">Porta</label>
        <input class="form-control" id="porta" name="porta" inputmode="numeric" required value="<?= $e('porta') ?>"></div>
      <div class="col-12"><label class="form-label" for="nome">Nome del database</label>
        <input class="form-control" id="nome" name="nome" required value="<?= $e('nome') ?>"></div>
      <div class="col-6"><label class="form-label" for="utente">Utente</label>
        <input class="form-control" id="utente" name="utente" required autocomplete="off" value="<?= $e('utente') ?>"></div>
      <div class="col-6"><label class="form-label" for="password_db">Password</label>
        <input class="form-control" type="password" id="password_db" name="password_db" autocomplete="off"></div>
    </div>
  </fieldset>
  <fieldset class="card card-body mb-3">
    <legend class="h6">Gruppo e primo amministratore</legend>
    <label class="form-label" for="nome_gruppo">Nome del gruppo</label>
    <input class="form-control mb-2" id="nome_gruppo" name="nome_gruppo" value="<?= $e('nome_gruppo') ?>">
    <label class="form-label" for="email">Email dell'amministratore</label>
    <input class="form-control mb-2" type="email" id="email" name="email" required autocomplete="username" value="<?= $e('email') ?>">
    <label class="form-label" for="password">Password (almeno <?= Password::MINIMO ?> caratteri)</label>
    <input class="form-control mb-2" type="password" id="password" name="password" required minlength="<?= Password::MINIMO ?>" autocomplete="new-password">
    <label class="form-label" for="conferma">Ripeti la password</label>
    <input class="form-control" type="password" id="conferma" name="conferma" required autocomplete="new-password">
  </fieldset>
  <button class="btn btn-primary" type="submit">Installa</button>
</form>
<?php
gicPaginaInstallazione((string) ob_get_clean());

/** Pagina minima: il layout normale legge il database, che qui ancora non c'è. */
function gicPaginaInstallazione(string $corpo): void
{
    echo '<!doctype html><html lang="it"><head><meta charset="utf-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1">'
       . '<title>Installazione · GIC-PHP</title>'
       . '<link rel="stylesheet" href="assets/vendor/bootstrap-5.3.8/css/bootstrap.min.css">'
       . '</head><body><main class="container my-4" style="max-width: 36rem">'
       . '<h1 class="h4 mb-3">Installazione di GIC-PHP ' . Testo::esc(GIC_VERSIONE) . '</h1>'
       . $corpo . '</main></body></html>';
}
