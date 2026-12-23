<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-demo.php
 *  Descrizione ..: Prova dell'installatore della demo dal browser
 *                  (demo/index.php): rifiuti, installazione completa, le
 *                  utenze di prova, e rifiuto a demo installata.
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.1 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Entra anche la tesoriera.
 * ============================================================================
 *
 *  Uso: php prove/prova-demo.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-demo.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("CREATE DATABASE `{$sigla}_pieno`");
$server->exec("CREATE TABLE `{$sigla}_pieno`.qualcosa (id INT)");

try {
    copia(dirname(__DIR__), $cartella);
    $b = new Browser($base);
    $r = $b->get('demo/');
    preg_match('/name="gettone" value="([0-9a-f]+)"/', $r['corpo'], $m);
    $campi = ['gettone' => $m[1] ?? '', 'capisco' => '1', 'host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla, 'utente' => $dbUtente, 'password_db' => $dbPassword];
    verifica($r['stato'] === 200 && ($m[1] ?? '') !== '' && str_contains($r['corpo'], 'Solo per provare'), 'demo/ si apre con il modulo e l\'avviso', $esito);
    $errore = static fn(array $r): string => preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $x) ? html_entity_decode($x[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $r = $b->post('demo/index.php', ['gettone' => str_repeat('0', 32)] + $campi, false);
    verifica(str_contains($errore($r), 'scaduto'), 'senza il gettone giusto: niente', $esito, $errore($r));
    $r = $b->post('demo/index.php', ['capisco' => ''] + $campi, false);
    verifica(str_contains($errore($r), 'password note'), 'senza la conferma: niente', $esito, $errore($r));
    $r = $b->post('demo/index.php', ['nome' => "{$sigla}_pieno"] + $campi, false);
    verifica(str_contains($errore($r), 'non è vuoto') && !is_file("$cartella/config.php"), 'un database non vuoto: respinto', $esito, $errore($r));
    $r = $b->post('demo/index.php', ['password_db' => 'sbagliata-' . bin2hex(random_bytes(2))] + $campi, false);
    verifica(str_contains($errore($r), 'Connessione al database non riuscita') || $dbPassword === '' && str_contains($errore($r), 'Connessione'), 'credenziali sbagliate: respinto', $esito, $errore($r));
    $b->timeout = 600;
    $inizio = microtime(true);
    $r = $b->post('demo/index.php', $campi, false);
    verifica(str_contains($r['corpo'], 'data-gic="demo-pronta"'), sprintf('demo installata dal browser (%.0f s)', microtime(true) - $inizio), $esito, $errore($r) ?: mb_substr(strip_tags($r['corpo']), 0, 300));
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $conta = static fn(string $t): int => (int) $db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();
    verifica($conta('soci') === 8 && $conta('ricevute') === 20 && $conta('documenti') === 8 && $conta('corsi') === 2 && $conta('allievi') === 4 && $conta('riunioni') === 3,
        'i dati sono quelli della demo: 8 soci, 20 ricevute, 8 documenti, 2 corsi, 4 allievi, 3 riunioni', $esito,
        json_encode(['soci' => $conta('soci'), 'ricevute' => $conta('ricevute'), 'documenti' => $conta('documenti'), 'corsi' => $conta('corsi')]));
    foreach (['admin@demo.it' => 'Demo-Admin-1', 'anna@demo.it' => 'Demo-Socio-1', 'luca@demo.it' => 'Demo-Socio-1', 'giulia@demo.it' => 'Demo-Socio-1'] as $email => $password) {
        $u = new Browser($base);
        $u->get('index.php?p=login');
        $r = $u->post('index.php?p=login', ['email' => $email, 'password' => $password]);
        verifica($r['stato'] === 302 && !str_contains($r['location'], 'login') && $u->get('index.php?p=home')['stato'] === 200, "si entra come $email", $esito);
    }
    $r = (new Browser($base))->get('demo/');
    verifica($r['stato'] === 403 && str_contains($r['corpo'], 'già installato'), 'a demo installata, demo/ si rifiuta', $esito);
    $r = (new Browser($base))->get('demo/dati-demo.php');
    verifica($r['corpo'] === '', 'demo/dati-demo.php aperto dal browser non fa niente', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    $server->exec("DROP DATABASE IF EXISTS `{$sigla}_pieno`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
