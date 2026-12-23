<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: strumenti/demo.php
 *  Descrizione ..: Crea (o ricrea da zero) un'istanza dimostrativa con dati
 *                  inventati: soci, magazzino, attività, progetti,
 *                  pianificazione, prima nota, ricevute, note spese. I dati
 *                  passano dall'applicazione (via HTTP) dove contano le
 *                  regole: ricevute, rimborsi.
 *
 *                  Uso:
 *                    php strumenti/demo.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD] [NOME]
 *                  es. php strumenti/demo.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root
 *
 *                  Cancella la cartella RADICE_WEB/NOME e il database NOME
 *                  (predefinito gic_demo) se ci sono già.
 *                  Accessi: admin@demo.it / Demo-Admin-1 (amministratore),
 *                  anna@demo.it / Demo-Socio-1 (socia).
 *  Versione .....: 0.22.1
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Spese autocertificate.
 *  0.13.0 2026-12-17  D.Candela  Organi sociali, assemblea con elezione, riunione del direttivo, prossima assemblea.
 *  0.14.0 2026-12-17  D.Candela  Indirizzi email dei soci su example.org, dominio riservato agli esempi.
 *  0.15.0 2026-12-17  D.Candela  Codici socio, dati anagrafici con codici fiscali calcolati, iscrizioni SSI e CAI su due anni.
 *  0.17.0 2026-12-17  D.Candela  Vita delle tipologie, due corde scadute o in scadenza, motivo degli scarichi.
 *  0.19.0 2026-12-17  D.Candela  Archivio: verbale firmato, statuto, bilancio, scheda tecnica, certificato e rilievo.
 *  0.20.0 2026-12-17  D.Candela  Scuola: un corso concluso con allievi, presenze, quote e attestati, uno con le iscrizioni aperte, qualifiche.
 *  0.22.1 2026-12-17  D.Candela  I dati sono passati in demo/dati-demo.php, in comune con l'installatore web.
 * ============================================================================
 */

require __DIR__ . '/../prove/comune.php';
require __DIR__ . '/../prove/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword, $nome] = array_pad(array_slice($argv, 1), 7, '');
if ($dbUtente === '') {
    exit("Uso: php strumenti/demo.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD] [NOME]\n");
}
$nome = $nome !== '' ? $nome : 'gic_demo';
if (!preg_match('/^[a-z0-9_]{1,40}$/', $nome)) {
    exit("Nome non valido: solo lettere minuscole, cifre e _.\n");
}
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $nome;
$base = rtrim($urlRadice, '/') . '/' . $nome . '/';

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("DROP DATABASE IF EXISTS `$nome`");
$server->exec("CREATE DATABASE `$nome` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
elimina($cartella);
copia(dirname(__DIR__), $cartella);

$admin = new Browser($base);
$admin->get('installa.php');
$r = $admin->post('installa.php', ['host' => $dbHost, 'porta' => $dbPorta, 'nome' => $nome, 'utente' => $dbUtente,
    'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Speleologico Demo', 'email' => 'admin@demo.it',
    'password' => 'Demo-Admin-1', 'conferma' => 'Demo-Admin-1']);
if (!str_contains($r['corpo'], 'Installazione completata')) {
    exit("Installazione non riuscita.\n");
}
$db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$nome;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
define('GIC_DEMO', true);
require dirname(__DIR__) . '/demo/dati-demo.php';

$conta = static fn(string $t): int => (int) $db->query("SELECT COUNT(*) FROM $t")->fetchColumn();
printf("Demo pronta: %s\n  soci %d · articoli %d · attività %d · movimenti %d · ricevute %d · note spese %d · cariche %d · riunioni %d · documenti %d · corsi %d · allievi %d\n",
    $base, $conta('soci'), $conta('materiale'), $conta('attivita'), $conta('contabilita_movimenti'), $conta('ricevute'), $conta('note_spese'), $conta('cariche'), $conta('riunioni'), $conta('documenti'), $conta('corsi'), $conta('allievi'));
echo "  admin@demo.it / Demo-Admin-1 (amministratore) · anna@demo.it / Demo-Socio-1 (socia) · giulia@demo.it / Demo-Socio-1 (tesoriera)\n";
