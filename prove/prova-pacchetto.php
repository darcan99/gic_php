<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-pacchetto.php
 *  Descrizione ..: Prova del backup completo (R-PAC-1…7): creazione con e
 *                  senza parola d'ordine, contenuto del pacchetto, ripristino
 *                  da Configurazione (caricato o già sul server), rifiuti,
 *                  e ripristino su un server nuovo con ripristina.php.
 *  Versione .....: 0.25.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.22.0 2026-12-17  D.Candela  Prima stesura.
 *  0.25.0 2026-12-23  D.Candela  Il gettone sbagliato è sempre diverso da quello giusto (prima, una volta su 16, coincideva).
 * ============================================================================
 *
 *  Uso: php prove/prova-pacchetto.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-pacchetto.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$sigla2 = $sigla . '_nuovo';
$radice = rtrim(str_replace('\\', '/', $radiceWeb), '/');
$cartella = "$radice/$sigla";
$cartella2 = "$radice/$sigla2";
$base = rtrim($urlRadice, '/') . "/$sigla/";
$base2 = rtrim($urlRadice, '/') . "/$sigla2/";
$esito = ['ok' => 0, 'ko' => 0];
$tmp = sys_get_temp_dir() . '/gic-pac-prova-' . bin2hex(random_bytes(3));
preg_match("/define\('GIC_VERSIONE', '([0-9.]+)'\)/", (string) file_get_contents(dirname(__DIR__) . '/app/bootstrap.php'), $v);
$versione = $v[1] ?? '?';

function testo(array $r): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function pdf(string $testo): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% $testo\ntrailer<</Root 1 0 R>>\n%%EOF\n";
}

/** Una POST che finisce con un messaggio: segue il rimando e restituisce il testo della pagina. */
function dopo(Browser $b, array $r): string
{
    return $r['location'] !== '' ? testo($b->get($r['location'])) : testo($r);
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
$server->exec("CREATE DATABASE `$sigla2` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
mkdir($tmp);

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
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $hash = password_hash('Socio-Prova-1', PASSWORD_DEFAULT);
    $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('u-anna', 'anna@prova.it', '$hash', 'utente', 2, 0)");
    $entra = static function (Browser $b, string $email, string $password): array {
        $b->get('index.php?p=login');
        return $b->post('index.php?p=login', ['email' => $email, 'password' => $password]);
    };
    $entra($admin, 'admin@prova.it', 'Admin-Prova-1');
    $anna = new Browser($base);
    $entra($anna, 'anna@prova.it', 'Socio-Prova-1');
    $admin->get('index.php?p=documento-modulo');
    $cart = (string) $uno("SELECT id_cartella FROM archivio_cartelle WHERE codice = 'verbali'");
    $admin->postFile('index.php?p=documento-modulo', ['azione' => 'salva', 'titolo' => 'Verbale assemblea', 'id_cartella' => $cart, 'anno' => '2026',
        'data_documento' => '', 'descrizione' => '', 'visibilita' => 'soci', 'collegamento' => '', 'rif_tipo' => '', 'rif_id' => ''],
        'file', 'verbale.pdf', pdf('verbale originale'), 'application/pdf');
    $idDoc = (string) $uno("SELECT id_documento FROM documenti WHERE titolo = 'Verbale assemblea'");
    $percorsoDoc = (string) $uno("SELECT file_percorso FROM documenti WHERE id_documento = '$idDoc'");
    $config = require "$cartella/config.php";
    $copieJson = static fn() => (int) $uno('SELECT COUNT(*) FROM backup_dati');

    // ------------------------------------------------------------------
    echo "\n1. Creazione\n";
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], 'data-gic="pacchetto"') && str_contains($r['corpo'], 'data-gic="scarica-ripristina"'), 'Configurazione: sezione «Backup completo»', $esito);
    verifica($percorsoDoc !== '' && is_file("$cartella/dati/archivio/$percorsoDoc"), 'c\'è un documento con il suo file nell\'archivio', $esito);
    verifica($anna->post('index.php?p=pacchetto', ['azione' => 'crea'])['stato'] === 403, 'un socio non crea il pacchetto: 403', $esito);
    $r = $admin->post('index.php?p=pacchetto', ['azione' => 'crea', 'parola' => 'corta', 'conferma' => 'corta']);
    verifica(str_contains(dopo($admin, $r), 'almeno 10 caratteri'), 'parola d\'ordine troppo corta: respinta', $esito);
    $r = $admin->post('index.php?p=pacchetto', ['azione' => 'crea', 'parola' => 'Parola-Lunga-1', 'conferma' => 'Parola-Lunga-2']);
    verifica(str_contains(dopo($admin, $r), 'non coincidono'), 'le due parole diverse: respinto', $esito);
    $r = $admin->post('index.php?p=pacchetto', ['azione' => 'crea', 'parola' => '', 'conferma' => '']);
    file_put_contents("$tmp/semplice.zip", $r['corpo']);
    $zip = new ZipArchive();
    $aperto = $zip->open("$tmp/semplice.zip") === true;
    verifica($r['stato'] === 200 && $aperto && str_contains($r['intestazioni'], 'application/zip') && preg_match('/filename="gic-gruppo-grotte-prova-\d{4}-\d\d-\d\d_\d{4}\.zip"/', $r['intestazioni']) === 1,
        'senza parola: si scarica uno ZIP con il nome del gruppo e la data', $esito, substr($r['corpo'], 0, 200));
    $d = $aperto ? json_decode((string) $zip->getFromName('gic-pacchetto.json'), true) : [];
    verifica(($d['formato'] ?? '') === 'gic-php-pacchetto' && ($d['versione_app'] ?? '') === $versione && ($d['cifrato'] ?? null) === false
          && ($d['gruppo'] ?? '') === 'Gruppo Grotte Prova' && ($d['tabelle']['soci'] ?? 0) === 2 && ($d['file'] ?? 0) >= 1, 'la descrizione: formato, versione, gruppo, conteggi', $esito, json_encode($d));
    $utenti = $aperto ? json_decode((string) $zip->getFromName('database/utenti.json'), true) : [];
    $iHash = array_search('password_hash', $utenti['colonne'] ?? [], true);
    verifica($iHash !== false && count($utenti['righe']) === 2 && str_starts_with((string) $utenti['righe'][0][$iHash], '$'), 'le password (cifrate) ci sono: il ripristino è identico', $esito);
    verifica($aperto && $zip->locateName('database/backup_dati.json') === false && $zip->locateName('database/tentativi_accesso.json') === false && $zip->locateName('database/soci.json') !== false,
        'non ci sono le copie JSON né il registro degli accessi', $esito);
    verifica($aperto && $zip->getFromName("dati/archivio/$percorsoDoc") === pdf('verbale originale'), 'il file del documento c\'è, identico', $esito);
    verifica($aperto && $zip->locateName('codice/index.php') !== false && $zip->locateName('codice/app/lib/Pacchetto.php') !== false
          && $zip->locateName('codice/config.php') === false && $zip->locateName('codice/strumenti/ripristina.php') !== false, 'c\'è l\'applicativo, senza config.php', $esito);
    $cj = $aperto ? json_decode((string) $zip->getFromName('config.json'), true) : [];
    verifica(($cj['sicurezza']['segreto'] ?? '') === $config['sicurezza']['segreto'] && !isset($cj['db']) && !str_contains((string) $zip->getFromName('config.json'), (string) $config['db']['nome']),
        'config.json: il segreto sì, il database no', $esito);
    if ($aperto) {
        $zip->close();
    }
    $r = $admin->post('index.php?p=pacchetto', ['azione' => 'crea', 'parola' => 'Parola-Lunga-1', 'conferma' => 'Parola-Lunga-1']);
    file_put_contents("$tmp/cifrato.zip", $r['corpo']);
    $zip = new ZipArchive();
    $zip->open("$tmp/cifrato.zip");
    $chiari = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        if ($zip->statIndex($i)['encryption_method'] !== ZipArchive::EM_AES_256) {
            $chiari[] = $zip->getNameIndex($i);
        }
    }
    verifica($chiari === ['gic-pacchetto.json'] && json_decode((string) $zip->getFromName('gic-pacchetto.json'), true)['cifrato'] === true, 'con la parola: tutto cifrato AES-256 tranne la descrizione', $esito, implode(', ', array_slice($chiari, 0, 5)));
    verifica($zip->getFromName('config.json') === false, '...e senza parola non si legge', $esito);
    $zip->setPassword('Parola-Lunga-1');
    verifica(json_decode((string) $zip->getFromName('config.json'), true)['sicurezza']['segreto'] === $config['sicurezza']['segreto'], '...con la parola sì', $esito);
    $zip->close();

    // ------------------------------------------------------------------
    echo "\n2. Ripristino da Configurazione\n";
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (3, 'Dopo', 'Pacchetto', 2026, 1)");
    $admin->get('index.php?p=documento-modulo&id=' . $idDoc);
    $admin->post('index.php?p=documento-modulo&id=' . $idDoc, ['azione' => 'elimina']);
    verifica((int) $uno('SELECT COUNT(*) FROM documenti') === 0 && !is_file("$cartella/dati/archivio/$percorsoDoc"), 'dopo il pacchetto: un socio in più, il documento eliminato', $esito);
    $ripristina = static fn(Browser $b, array $campi, string $nome, string $contenuto): array =>
        $b->postFile('index.php?p=pacchetto', $campi + ['azione' => 'ripristina', 'capisco' => '1', 'parola' => ''], 'pacchetto', $nome, $contenuto, 'application/zip');
    $admin->get('index.php?p=configurazione');
    verifica($ripristina($anna, [], 'p.zip', (string) file_get_contents("$tmp/semplice.zip"))['stato'] === 403, 'un socio non ripristina: 403', $esito);
    $r = $ripristina($admin, ['capisco' => ''], 'p.zip', (string) file_get_contents("$tmp/semplice.zip"));
    verifica(str_contains(dopo($admin, $r), 'Conferma di aver capito'), 'senza la conferma: niente', $esito);
    $admin->get('index.php?p=configurazione');
    $r = $ripristina($admin, ['parola' => 'Parola-Sbagliata'], 'p.zip', (string) file_get_contents("$tmp/cifrato.zip"));
    verifica(str_contains(dopo($admin, $r), 'Parola d\'ordine sbagliata') && (int) $uno('SELECT COUNT(*) FROM soci') === 3, 'parola sbagliata: respinto, niente cambiato', $esito);
    $estraneo = new ZipArchive();
    $estraneo->open("$tmp/estraneo.zip", ZipArchive::CREATE);
    $estraneo->addFromString('foto.jpg', 'non è un pacchetto');
    $estraneo->close();
    $admin->get('index.php?p=configurazione');
    $r = $ripristina($admin, [], 'e.zip', (string) file_get_contents("$tmp/estraneo.zip"));
    verifica(str_contains(dopo($admin, $r), 'non è un pacchetto di GIC-PHP'), 'uno ZIP qualunque: respinto', $esito);
    copy("$tmp/semplice.zip", "$tmp/futuro.zip");
    $futuro = new ZipArchive();
    $futuro->open("$tmp/futuro.zip");
    $futuro->addFromString('gic-pacchetto.json', (string) json_encode(['versione_app' => '9.0.0'] + json_decode((string) $futuro->getFromName('gic-pacchetto.json'), true)));
    $futuro->close();
    $admin->get('index.php?p=configurazione');
    $r = $ripristina($admin, [], 'f.zip', (string) file_get_contents("$tmp/futuro.zip"));
    verifica(str_contains(dopo($admin, $r), 'più nuova di questa'), 'un pacchetto di una versione più nuova: respinto', $esito);
    verifica(glob("$cartella/dati/pacchetti/caricato-*.zip") === [] && glob("$cartella/dati-*") === [], 'i caricamenti respinti non lasciano file', $esito);
    $prima = $copieJson();
    $admin->get('index.php?p=configurazione');
    $r = $ripristina($admin, [], 'p.zip', (string) file_get_contents("$tmp/semplice.zip"));
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=login'), 'ripristinato: si torna all\'accesso', $esito, testo($r));
    verifica((int) $uno('SELECT COUNT(*) FROM soci') === 2 && (int) $uno("SELECT COUNT(*) FROM documenti WHERE id_documento = '$idDoc'") === 1, 'i dati sono quelli del pacchetto', $esito);
    verifica(@file_get_contents("$cartella/dati/archivio/$percorsoDoc") === pdf('verbale originale'), 'il file del documento è tornato', $esito);
    verifica($copieJson() === $prima + 1, 'prima di ripristinare si è salvata una copia JSON dei dati di allora', $esito);
    verifica(glob("$cartella/dati/pacchetti/caricato-*.zip") === [] && glob("$cartella/dati-*") === [], 'niente file di passaggio rimasti', $esito);
    $r = $admin->get('index.php?p=home');
    verifica($r['stato'] === 302 && str_contains(testo($admin->get('index.php?p=login')), 'Ripristino completato'), 'la sessione è chiusa, con il messaggio', $esito);
    $r = $entra($admin, 'admin@prova.it', 'Admin-Prova-1');
    verifica($r['stato'] === 302 && !str_contains($r['location'], 'login'), 'si rientra con la password di prima', $esito);
    $r = $admin->get('index.php?p=documento-file&id=' . $idDoc);
    verifica($r['corpo'] === pdf('verbale originale'), 'il documento si apre', $esito);
    // Un pacchetto cifrato già sul server (via FTP).
    copy("$tmp/cifrato.zip", "$cartella/dati/pacchetti/gic-ftp.zip");
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (4, 'Altro', 'Dopo', 2026, 1)");
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], '<option value="gic-ftp.zip">'), 'un pacchetto messo via FTP in dati/pacchetti/ compare nell\'elenco', $esito);
    $r = $admin->postFile('index.php?p=pacchetto', ['azione' => 'ripristina', 'capisco' => '1', 'parola' => 'Parola-Lunga-1', 'sul_server' => 'gic-ftp.zip'], 'pacchetto', '', '', 'application/octet-stream');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=login') && (int) $uno('SELECT COUNT(*) FROM soci') === 2 && is_file("$cartella/dati/pacchetti/gic-ftp.zip"),
        'ripristinato quello sul server, con la parola; il pacchetto resta dov\'era', $esito, dopo($admin, $r));
    $entra($admin, 'admin@prova.it', 'Admin-Prova-1');

    // ------------------------------------------------------------------
    echo "\n3. Su un server nuovo, con ripristina.php\n";
    $r = $admin->get('index.php?p=pacchetto&scarica=ripristina');
    verifica($r['corpo'] === file_get_contents(dirname(__DIR__) . '/strumenti/ripristina.php') && str_contains($r['intestazioni'], 'filename="ripristina.php"'), 'Configurazione consegna ripristina.php', $esito);
    copy(dirname(__DIR__) . '/strumenti/ripristina.php', "$cartella/ripristina.php");
    $r = (new Browser($base))->get('ripristina.php');
    verifica($r['stato'] === 403 && str_contains(testo($r), 'già installato'), 'dove GIC c\'è già, ripristina.php si rifiuta', $esito);
    unlink("$cartella/ripristina.php");
    mkdir($cartella2);
    copy(dirname(__DIR__) . '/strumenti/ripristina.php', "$cartella2/ripristina.php");
    copy("$tmp/cifrato.zip", "$cartella2/gic-gruppo.zip");
    $nuovo = new Browser($base2);
    $r = $nuovo->get('ripristina.php');
    preg_match('/name="gettone" value="([0-9a-f]+)"/', $r['corpo'], $m);
    $gettone = $m[1] ?? '';
    verifica($r['stato'] === 200 && str_contains($r['corpo'], '<option selected>gic-gruppo.zip</option>') && $gettone !== '', 'ripristina.php propone il pacchetto che trova', $esito);
    $campi = ['gettone' => $gettone, 'pacchetto' => 'gic-gruppo.zip', 'parola' => 'Parola-Lunga-1', 'host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla2, 'utente' => $dbUtente, 'password_db' => $dbPassword];
    $errore = static fn(array $r): string => preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $x) ? html_entity_decode($x[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
    $r = $nuovo->post('ripristina.php', ['gettone' => ($gettone[0] === 'f' ? '0' : 'f') . substr($gettone, 1)] + $campi, false);
    verifica(str_contains($errore($r), 'scaduto'), 'senza il gettone giusto: niente', $esito, $errore($r));
    $r = $nuovo->post('ripristina.php', ['parola' => 'sbagliata'] + $campi, false);
    verifica(str_contains($errore($r), 'Parola d\'ordine sbagliata'), 'parola sbagliata: respinto', $esito, $errore($r));
    $r = $nuovo->post('ripristina.php', ['nome' => $sigla] + $campi, false);
    verifica(str_contains($errore($r), 'non è vuoto') && !is_file("$cartella2/index.php"), 'un database non vuoto: respinto prima di estrarre niente', $esito, $errore($r));
    $r = $nuovo->post('ripristina.php', $campi, false);
    verifica(str_contains($r['corpo'], 'data-gic="ripristinato"'), 'ripristinato', $esito, $errore($r) ?: mb_substr(testo($r), 0, 300));
    $config2 = is_file("$cartella2/config.php") ? (require "$cartella2/config.php") : [];
    verifica(($config2['db']['nome'] ?? '') === $sigla2 && ($config2['sicurezza']['segreto'] ?? '') === $config['sicurezza']['segreto'], 'config.php nuovo: il database nuovo, il segreto di prima', $esito);
    verifica(!is_file("$cartella2/ripristina.php") && !is_file("$cartella2/gic-gruppo.zip"), 'ripristina.php e il pacchetto si sono cancellati', $esito);
    verifica(is_file("$cartella2/app/lib/Pacchetto.php") && @file_get_contents("$cartella2/dati/archivio/$percorsoDoc") === pdf('verbale originale'), 'applicativo e archivio al loro posto', $esito);
    $entra2 = new Browser($base2);
    $r = $entra($entra2, 'admin@prova.it', 'Admin-Prova-1');
    verifica($r['stato'] === 302 && !str_contains($r['location'], 'login'), 'sul server nuovo si entra con la password di prima', $esito);
    verifica($entra2->get('index.php?p=documento-file&id=' . $idDoc)['corpo'] === pdf('verbale originale') && str_contains(testo($entra2->get('index.php?p=soci')), 'Bianchi'), '...e ci sono soci e documenti', $esito);
    verifica($entra2->get('ripristina.php')['stato'] === 404, 'ripristina.php non c\'è più', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    $server->exec("DROP DATABASE IF EXISTS `$sigla2`");
    elimina($cartella);
    elimina($cartella2);
    elimina($tmp);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
