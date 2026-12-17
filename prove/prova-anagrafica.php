<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-anagrafica.php
 *  Descrizione ..: Prova di codice socio, dati anagrafici, codice fiscale
 *                  (R-SOCI-7), foto (R-SOCI-8) e tesseramenti (R-TESS-1…5)
 *                  su un'istanza vera: installa in una cartella e in un
 *                  database temporanei, prova dal browser, poi cancella.
 *  Versione .....: 0.18.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 *  0.18.0 2026-12-17  D.Candela  Tesserino del socio (R-TESSERINO-1/2).
 * ============================================================================
 *
 *  Uso: php prove/prova-anagrafica.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';
require __DIR__ . '/../app/lib/CodiceFiscale.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-anagrafica.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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

function cf(string $primi15): string
{
    return $primi15 . CodiceFiscale::controllo($primi15);
}

/** Un'immagine di prova; nel JPEG si aggiunge un blocco EXIF con un finto GPS. */
function immagine(string $tipo, int $l, int $a): string
{
    $img = imagecreatetruecolor($l, $a);
    imagefill($img, 0, 0, (int) imagecolorallocate($img, 200, 80, 40));
    ob_start();
    $tipo === 'png' ? imagepng($img) : imagejpeg($img);
    $dati = (string) ob_get_clean();
    if ($tipo === 'jpeg') {
        $exif = "Exif\0\0GPSLatitude 41.9 GPSLongitude 12.5 SEGRETO";
        $dati = substr($dati, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($dati, 2);
    }
    return $dati;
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
               (1, '0007', 'Mario', 'Rossi', 2000, 1), (2, '0012', 'Anna', 'Bianchi', 2010, 1), (3, NULL, 'Luca', 'Verdi', 2015, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    foreach ([['u-anna', 'anna', 2], ['u-luca', 'luca', 3]] as [$idU, $nome, $socio]) {
        $hash = password_hash('Socio-Prova-1', PASSWORD_DEFAULT);
        $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('$idU', '$nome@prova.it', '$hash', 'utente', $socio, 0)");
    }
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Socio-Prova-1']);
    $luca = new Browser($base);
    $luca->get('index.php?p=login');
    $luca->post('index.php?p=login', ['email' => 'luca@prova.it', 'password' => 'Socio-Prova-1']);
    $Y = (int) date('Y');
    $cfMario = cf('RSSMRA85T10H501');
    $cfAnna = cf('BNCNNA90C55H501');
    $vuoti = ['email' => '', 'numero_telefono' => '', 'data_di_nascita' => '', 'sesso' => '', 'luogo_nascita' => '', 'provincia_nascita' => '',
              'codice_fiscale' => '', 'indirizzo' => '', 'cap' => '', 'comune' => '', 'provincia' => ''];
    $neri = ['codice_socio' => '0013', 'nome' => 'Sara', 'cognome' => 'Neri', 'anno_di_associazione' => '2020', 'attivo' => '1'];

    echo "\n1. Codice socio\n";
    $r = $admin->get('index.php?p=socio-modulo');
    verifica(str_contains($r['corpo'], 'name="codice_socio" maxlength="20" value="0013"'), 'per un socio nuovo si propone il codice successivo, con gli zeri', $esito);
    $r = $admin->post('index.php?p=socio-modulo', ['codice_socio' => '0012'] + $neri + $vuoti);
    verifica(str_contains(errore($r), 'codice socio è già'), 'lo stesso codice due volte no', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo', ['codice_socio' => 'A 1'] + $neri + $vuoti);
    verifica(str_contains(errore($r), 'da 1 a 20 caratteri'), 'codice con lo spazio respinto', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo', $neri + $vuoti);
    $sara = (int) $uno("SELECT id_socio FROM soci WHERE cognome = 'Neri'");
    verifica($r['stato'] === 302 && $uno("SELECT codice_socio FROM soci WHERE id_socio = $sara") === '0013', 'socio nuovo con il codice', $esito, errore($r));
    $r = $luca->get('index.php?p=soci');
    verifica(str_contains(testo($r), '0012') && str_contains($r['corpo'], 'Nome, cognome o codice'), 'il codice socio lo vedono tutti, e si cerca', $esito);

    echo "\n2. Codice fiscale (R-SOCI-7)\n";
    $mod = static fn(array $d): array => ['codice_socio' => '0007', 'nome' => 'Mario', 'cognome' => 'Rossi', 'anno_di_associazione' => '2000', 'attivo' => '1'] + $d + $vuoti;
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => substr($cfMario, 0, 15) . ($cfMario[15] === 'A' ? 'B' : 'A')]));
    verifica(str_contains(errore($r), 'errore di battitura'), 'carattere di controllo sbagliato: respinto', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => 'RSSMRA85T10H50']));
    verifica(str_contains(errore($r), 'formato'), 'codice troppo corto: respinto', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => strtolower($cfMario), 'luogo_nascita' => 'Roma', 'provincia_nascita' => 'rm',
        'indirizzo' => 'Via delle Grotte 1', 'cap' => '00100', 'comune' => 'Roma', 'provincia' => 'RM']));
    $riga = $db->query('SELECT * FROM soci_riservati WHERE id_socio = 1')->fetch();
    verifica($r['stato'] === 302 && $riga['codice_fiscale'] === $cfMario && $riga['data_di_nascita'] === '1985-12-10' && $riga['sesso'] === 'M'
          && $riga['provincia_nascita'] === 'RM' && (int) $riga['cf_forzato'] === 0, 'codice giusto in minuscolo: salvato in maiuscolo; nascita e sesso presi dal codice', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'data_di_nascita' => '1985-12-11']));
    verifica(str_contains(errore($r), 'data di nascita') && str_contains(errore($r), 'Accetta comunque'), 'data di nascita diversa dal codice: respinto, e all\'admin si dice come forzare', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'data_di_nascita' => '1985-12-11', 'forza_cf' => '1']));
    verifica($r['stato'] === 302 && (int) $uno('SELECT cf_forzato FROM soci_riservati WHERE id_socio = 1') === 1, '...l\'admin lo forza', $esito, errore($r));
    $r = $admin->get('index.php?p=socio&id=1');
    verifica(str_contains(testo($r), 'accettato'), '...e la scheda lo segnala', $esito);
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'data_di_nascita' => '1985-12-11', 'comune' => 'Tivoli']));
    verifica($r['stato'] === 302, '...e resta accettato se non cambia', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'data_di_nascita' => '1985-12-10']));
    verifica($r['stato'] === 302 && (int) $uno('SELECT cf_forzato FROM soci_riservati WHERE id_socio = 1') === 0, '...e torna normale quando i dati tornano', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => cf('RSSMRA85T10H5LM'), 'data_di_nascita' => '1985-12-10']));
    verifica($r['stato'] === 302, 'codice con omocodia accettato', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'cap' => '123']));
    verifica(str_contains(errore($r), 'CAP'), 'CAP di 3 cifre respinto', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'provincia' => 'Roma']));
    verifica(str_contains(errore($r), 'sigla di due lettere'), 'provincia per esteso respinta', $esito, errore($r));
    $admin->post('index.php?p=socio-modulo&id=1', $mod(['codice_fiscale' => $cfMario, 'luogo_nascita' => 'Roma', 'provincia_nascita' => 'RM',
        'indirizzo' => 'Via delle Grotte 1', 'cap' => '00100', 'comune' => 'Roma', 'provincia' => 'RM']));
    $r = $admin->post('index.php?p=socio-modulo&id=' . $sara, ['forza_cf' => '1', 'codice_fiscale' => $cfMario] + $neri + $vuoti);
    verifica(str_contains(errore($r), 'già di un altro socio'), 'lo stesso codice fiscale a due soci no, nemmeno forzando', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=' . $sara, ['codice_fiscale' => '12345678903'] + $neri + $vuoti);
    verifica(str_contains(errore($r), 'provvisorio'), 'codice provvisorio: serve la conferma dell\'admin', $esito, errore($r));
    $r = $admin->post('index.php?p=socio-modulo&id=' . $sara, ['codice_fiscale' => '12345678904', 'forza_cf' => '1'] + $neri + $vuoti);
    verifica(str_contains(errore($r), 'ultima cifra'), '...e la cifra di controllo del provvisorio non si forza', $esito, errore($r));

    echo "\n3. Il socio e i suoi dati\n";
    $anna->get('index.php?p=socio&id=2');
    $r = $anna->post('index.php?p=socio&id=2', ['azione' => 'riservati', 'codice_fiscale' => $cfAnna, 'sesso' => 'M'] + $vuoti);
    verifica(str_contains(errore($r), 'sesso') && str_contains(errore($r), 'chiedi a un amministratore'), 'il socio non forza: gli si dice di chiedere all\'admin', $esito, errore($r));
    $r = $anna->post('index.php?p=socio&id=2', ['azione' => 'riservati', 'codice_fiscale' => $cfAnna, 'sesso' => 'M', 'forza_cf' => '1'] + $vuoti);
    verifica(errore($r) !== '' && $uno('SELECT codice_fiscale FROM soci_riservati WHERE id_socio = 2') === false, '...nemmeno mandando «forza_cf» a mano', $esito, errore($r));
    $r = $anna->post('index.php?p=socio&id=2', ['azione' => 'riservati', 'email' => 'anna@prova.it', 'codice_fiscale' => $cfAnna, 'luogo_nascita' => 'Roma', 'provincia_nascita' => 'RM',
        'indirizzo' => 'Via Speleo 3', 'cap' => '00199', 'comune' => 'Roma', 'provincia' => 'RM'] + $vuoti);
    verifica($r['stato'] === 302 && $uno('SELECT CONCAT(sesso, data_di_nascita) FROM soci_riservati WHERE id_socio = 2') === 'F1990-03-15', 'il socio corregge i propri dati; nascita e sesso dal codice', $esito, errore($r));
    $r = $anna->get('index.php?p=socio&id=2');
    verifica(str_contains($r['corpo'], $cfAnna) && str_contains(testo($r), 'Via Speleo 3, 00199 Roma (RM)') && str_contains(testo($r), '15/03/1990 a Roma (RM)'), 'il socio vede i propri dati', $esito);
    $r = $anna->post('index.php?p=socio&id=1', ['azione' => 'riservati', 'codice_fiscale' => $cfAnna] + $vuoti);
    verifica($r['stato'] === 403, 'un socio non scrive i dati di un altro', $esito, (string) $r['stato']);
    $db->exec('UPDATE configurazione_gruppo SET contatti_soci_utenti = 1');
    $r = $luca->get('index.php?p=socio&id=2');
    verifica(str_contains(testo($r), 'anna@prova.it') && !str_contains($r['corpo'], $cfAnna) && !str_contains(testo($r), 'Via Speleo') && !str_contains(testo($r), '1990'),
        'con i contatti condivisi un altro socio vede l\'email, non codice fiscale, residenza e nascita', $esito);
    $r = $luca->get('index.php?p=soci-csv');
    verifica(!str_contains($r['corpo'], $cfAnna) && str_contains($r['corpo'], '0012'), 'CSV dei soci per un utente: codice sì, codice fiscale no', $esito);
    $r = $admin->get('index.php?p=soci-csv');
    verifica(str_contains($r['corpo'], $cfAnna), '...per l\'admin anche il codice fiscale', $esito);
    $r = $admin->get('index.php?p=soci&testo=' . substr($cfAnna, 0, 9));
    verifica(str_contains(testo($r), 'Bianchi'), 'l\'admin cerca per codice fiscale', $esito);
    $r = $luca->get('index.php?p=soci&testo=' . substr($cfAnna, 0, 9));
    verifica(!str_contains(testo($r), 'Bianchi'), '...un utente no', $esito);

    echo "\n4. Foto (R-SOCI-8)\n";
    $r = $anna->postFile('index.php?p=socio&id=2', ['azione' => 'foto'], 'foto', 'io.jpg', immagine('jpeg', 1600, 1200), 'image/jpeg');
    $file = (string) $uno('SELECT foto_file FROM soci_riservati WHERE id_socio = 2');
    $percorso = "$cartella/dati/foto/$file";
    $info = is_file($percorso) ? getimagesize($percorso) : [0, 0, 0];
    verifica($r['stato'] === 302 && $info[0] === 600 && $info[1] === 450 && $info[2] === IMAGETYPE_JPEG, 'il socio carica la propria foto: ridotta a 600 px', $esito, errore($r) . " $file");
    $contenuto = is_file($percorso) ? (string) file_get_contents($percorso) : 'SEGRETO';
    verifica(!str_contains($contenuto, 'SEGRETO') && !str_contains($contenuto, 'Exif'), '...senza i metadati (il finto GPS è sparito)', $esito);
    $r = $anna->get('index.php?p=socio&id=2');
    verifica(preg_match('/src="index\.php\?p=foto-socio&amp;id=2&amp;v=[0-9a-f]{8}"/', $r['corpo']) === 1, 'la scheda mostra la foto', $esito);
    $r = $anna->get('index.php?p=foto-socio&id=2');
    verifica($r['stato'] === 200 && str_contains($r['intestazioni'], 'image/jpeg') && str_starts_with($r['corpo'], "\xFF\xD8"), 'il socio vede la propria foto', $esito, (string) $r['stato']);
    $r = $admin->get('index.php?p=foto-socio&id=2');
    verifica($r['stato'] === 200, '...l\'admin anche', $esito, (string) $r['stato']);
    $r = $luca->get('index.php?p=foto-socio&id=2');
    verifica($r['stato'] === 404, '...un altro socio no', $esito, (string) $r['stato']);
    $r = $luca->get('index.php?p=socio&id=2');
    verifica(!str_contains($r['corpo'], 'foto-socio'), '...e nella scheda non c\'è', $esito);
    $r = (new Browser($base))->get('dati/foto/' . $file);
    verifica($r['stato'] === 403 || $r['stato'] === 404, 'la cartella delle foto non si legge dal web', $esito, (string) $r['stato']);
    $r = $luca->postFile('index.php?p=socio&id=2', ['azione' => 'foto'], 'foto', 'x.png', immagine('png', 50, 50));
    verifica($r['stato'] === 403, 'un socio non cambia la foto di un altro', $esito, (string) $r['stato']);
    $r = $anna->postFile('index.php?p=socio&id=2', ['azione' => 'foto'], 'foto', 'finta.jpg', '<?php echo 1; ?>', 'image/jpeg');
    verifica(str_contains(errore($r), 'JPEG, PNG o WebP'), 'un file che non è un\'immagine: respinto', $esito, errore($r));
    $r = $admin->postFile('index.php?p=socio&id=2', ['azione' => 'foto'], 'foto', 'n.png', immagine('png', 300, 900));
    $nuovo = (string) $uno('SELECT foto_file FROM soci_riservati WHERE id_socio = 2');
    $info = is_file("$cartella/dati/foto/$nuovo") ? getimagesize("$cartella/dati/foto/$nuovo") : [0, 0];
    verifica($r['stato'] === 302 && !is_file($percorso) && $info[1] === 800 && $info[0] === 267, 'l\'admin la cambia con un PNG verticale; il file vecchio sparisce', $esito, errore($r));
    $r = $anna->post('index.php?p=socio&id=2', ['azione' => 'togli-foto']);
    clearstatcache();
    verifica($r['stato'] === 302 && $uno('SELECT foto_file FROM soci_riservati WHERE id_socio = 2') === null && !is_file("$cartella/dati/foto/$nuovo"), 'il socio toglie la foto: anche il file', $esito);

    echo "\n5. Tesseramenti (R-TESS)\n";
    $ente = static fn(string $s): string => (string) $uno("SELECT id_ente FROM enti WHERE sigla = '$s'");
    $iscr = static fn(int $socio, string $e, int $anno, string $tessera = '', string $data = ''): array => $admin->post("index.php?p=socio&id=$socio",
        ['azione' => 'iscrizione', 'id_ente' => $ente($e), 'anno' => (string) $anno, 'numero_tessera' => $tessera, 'categoria' => 'ordinario', 'data_rinnovo' => $data, 'note' => '']);
    $r = $iscr(1, 'SSI', $Y - 1, 'SSI-100', ($Y - 1) . '-02-01');
    verifica($r['stato'] === 302, 'iscrizione SSI dell\'anno scorso', $esito, errore($r));
    $iscr(2, 'SSI', $Y - 1, 'SSI-200', ($Y - 1) . '-02-01');
    $iscr(3, 'SSI', $Y - 3, 'SSI-300');
    $r = $iscr(1, 'SSI', $Y - 1);
    verifica(str_contains(errore($r), 'già l\'iscrizione'), 'R-TESS-1: la stessa iscrizione due volte no', $esito, errore($r));
    $r = $iscr(1, 'CAI', $Y + 2);
    verifica(str_contains(errore($r), 'anno va dal 1950'), 'R-TESS-2: anno troppo avanti', $esito, errore($r));
    $r = $iscr(1, 'CAI', $Y, '', ($Y - 3) . '-01-01');
    verifica(str_contains(errore($r), 'data di rinnovo'), 'R-TESS-2: data di rinnovo fuori dall\'anno', $esito, errore($r));
    $r = $iscr(1, 'CAI', $Y, 'CAI-1', "$Y-01-10");
    verifica($r['stato'] === 302, 'iscrizione CAI di quest\'anno', $esito, errore($r));
    $r = $admin->get("index.php?p=tesseramenti&ente=1&anno=$Y");
    verifica($r['stato'] === 200 && str_contains(testo($r), '0 rinnovati · 2 da rinnovare') && str_contains(testo($r), '1 fermi da più anni · 1 mai iscritti'),
        'lista SSI: 2 da rinnovare, 1 fermo, 1 mai iscritto', $esito, preg_match('/data-gic="conteggi">(.*?)<\/p>/s', $r['corpo'], $m) ? strip_tags($m[1]) : '');
    $r = $admin->get("index.php?p=tesseramenti&ente=1&anno=$Y&filtro=da_rinnovare");
    verifica(substr_count($r['corpo'], 'name="soci[]"') === 2 && str_contains($r['corpo'], 'SSI-200'), '...filtro «da rinnovare» con la tessera dell\'anno prima', $esito);
    $r = $admin->post("index.php?p=tesseramenti&ente=1&anno=$Y", ['azione' => 'rinnova', 'soci' => ['1', '2'], 'data_rinnovo' => date('Y-m-d')]);
    verifica($r['stato'] === 302 && $uno("SELECT GROUP_CONCAT(numero_tessera ORDER BY id_socio) FROM iscrizioni_enti WHERE id_ente = 1 AND anno = $Y") === 'SSI-100,SSI-200',
        'R-TESS-5: rinnovo in blocco, tessere copiate', $esito, errore($r));
    $r = $admin->post("index.php?p=tesseramenti&ente=1&anno=$Y", ['azione' => 'rinnova', 'soci' => ['1', '3'], 'data_rinnovo' => date('Y-m-d')]);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM iscrizioni_enti WHERE id_ente = 1 AND anno = $Y") === 3
          && $uno("SELECT numero_tessera FROM iscrizioni_enti WHERE id_socio = 3 AND anno = $Y") === 'SSI-300', '...chi ha già rinnovato si salta; la tessera viene dall\'ultima iscrizione', $esito, errore($r));
    $r = $admin->post("index.php?p=tesseramenti&ente=1&anno=$Y", ['azione' => 'rinnova', 'data_rinnovo' => date('Y-m-d')]);
    verifica(str_contains(errore($r), 'Spunta'), 'rinnovo senza soci spuntati', $esito, errore($r));
    $r = $admin->get("index.php?p=tesseramenti-csv&ente=1&anno=$Y&filtro=rinnovati");
    verifica(str_contains($r['corpo'], $cfAnna) && str_contains($r['corpo'], 'SSI-200') && str_contains($r['corpo'], 'Via Speleo 3') && !str_contains($r['corpo'], 'Neri'),
        'CSV per l\'ente: rinnovati con codice fiscale, residenza e tessera', $esito);
    $r = $admin->get("index.php?p=tesseramenti-stampa&ente=1&anno=$Y");
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'Tesseramenti SSI ' . $Y) && str_contains($r['corpo'], $cfMario), 'stampa per l\'ente', $esito);
    foreach (['tesseramenti', 'tesseramenti-csv', 'tesseramenti-stampa'] as $p) {
        $r = $anna->get("index.php?p=$p");
        verifica($r['stato'] === 403, "un socio non apre $p", $esito, (string) $r['stato']);
    }
    $r = $anna->get('index.php?p=socio&id=2');
    verifica(str_contains($r['corpo'], 'data-gic="iscrizioni"') && str_contains($r['corpo'], 'SSI-200') && !str_contains($r['corpo'], 'name="id_ente"'), 'il socio vede le proprie iscrizioni, senza modificarle', $esito);
    $r = $anna->post('index.php?p=socio&id=2', ['azione' => 'iscrizione', 'id_ente' => '2', 'anno' => (string) $Y]);
    verifica($r['stato'] === 403, '...e non se le registra', $esito, (string) $r['stato']);
    $r = $luca->get('index.php?p=socio&id=2');
    verifica(!str_contains($r['corpo'], 'data-gic="iscrizioni"'), 'un altro socio non vede le iscrizioni', $esito);
    $r = $admin->post('index.php?p=tesseramenti', ['azione' => 'ente', 'sigla' => 'FSE', 'nome' => 'Federazione Speleologica Europea', 'posizione' => '3']);
    $fse = (int) $uno("SELECT id_ente FROM enti WHERE sigla = 'FSE'");
    verifica($r['stato'] === 302 && $fse > 0, 'nuovo ente', $esito, errore($r));
    $r = $admin->post('index.php?p=tesseramenti', ['azione' => 'ente', 'sigla' => 'ssi', 'nome' => 'Doppione']);
    verifica(str_contains(errore($r), 'già un ente'), 'sigla ripetuta respinta', $esito, errore($r));
    $admin->post('index.php?p=tesseramenti', ['azione' => 'ente', 'id_ente' => (string) $fse, 'sigla' => 'FSE', 'nome' => 'Federazione Speleologica Europea', 'posizione' => '3', 'attivo' => '']);
    $r = $iscr(1, 'FSE', $Y);
    verifica(str_contains(errore($r), 'non è più attivo'), 'R-TESS-4: un ente non attivo non prende iscrizioni', $esito, errore($r));
    $r = $admin->post('index.php?p=tesseramenti', ['azione' => 'elimina-ente', 'id_ente' => '1']);
    verifica(str_contains(errore($r), 'si disattiva'), 'R-TESS-4: un ente con iscrizioni non si elimina', $esito, errore($r));
    $r = $admin->post('index.php?p=tesseramenti', ['azione' => 'elimina-ente', 'id_ente' => (string) $fse]);
    verifica($r['stato'] === 302 && !$uno("SELECT 1 FROM enti WHERE id_ente = $fse"), '...senza iscrizioni sì', $esito, errore($r));
    $id = (string) $uno("SELECT id_iscrizione FROM iscrizioni_enti WHERE id_socio = 1 AND id_ente = 2");
    $r = $admin->post('index.php?p=socio&id=2', ['azione' => 'elimina-iscrizione', 'id_iscrizione' => $id]);
    verifica(errore($r) !== '' && $uno("SELECT 1 FROM iscrizioni_enti WHERE id_iscrizione = '$id'"), 'non si elimina l\'iscrizione di un socio dalla scheda di un altro', $esito, errore($r));
    $r = $admin->post('index.php?p=socio&id=1', ['azione' => 'elimina-iscrizione', 'id_iscrizione' => $id]);
    verifica($r['stato'] === 302 && !$uno("SELECT 1 FROM iscrizioni_enti WHERE id_iscrizione = '$id'"), 'iscrizione eliminata', $esito, errore($r));
    $r = $admin->post('index.php?p=socio&id=3', ['azione' => 'elimina']);
    verifica(str_contains(errore($r), 'iscrizioni'), 'un socio con iscrizioni non si elimina', $esito, errore($r));

    echo "\n5b. Tesserino (R-TESSERINO)\n";
    $r = $anna->get('index.php?p=tesserino');
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'class="tesserino"') === 1 && str_contains($r['corpo'], 'data-socio="2"')
          && str_contains(testo($r), 'Socio n. 0012') && str_contains(testo($r), 'Tessera socio ' . $Y), 'Anna stampa il suo tesserino, con codice e anno', $esito);
    verifica(str_contains(testo($r), 'nessun presidente in carica'), '...senza presidente in carica la firma resta vuota, con avviso', $esito);
    verifica(!str_contains($r['corpo'], 'name="blocco"') && !str_contains($r['corpo'], 'name="quali"'), '...e non vede la scelta dei soci', $esito);
    $r = $anna->get('index.php?p=tesserino&socio=3');
    verifica($r['stato'] === 403, 'il tesserino di un altro socio: 403', $esito);
    $r = $anna->get('index.php?p=tesserino&blocco=1');
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'class="tesserino"') === 1, 'in blocco solo per gli admin: Anna riceve il suo', $esito);
    $r = $anna->get('index.php?p=socio&id=2');
    verifica(str_contains($r['corpo'], 'data-gic="tesserino"'), 'pulsante «Tesserino» nella propria scheda', $esito);
    $r = $anna->get('index.php?p=socio&id=3');
    verifica(!str_contains($r['corpo'], 'data-gic="tesserino"'), '...non in quella di un altro', $esito);
    $db->exec("INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal) SELECT 'c-pres', r.id_ruolo, 1, 'Rossi, Mario', '2020-01-01'
                 FROM organi_ruoli r JOIN organi o ON o.id_organo = r.id_organo WHERE r.nome = 'Presidente' ORDER BY o.posizione LIMIT 1");
    $r = $admin->get('index.php?p=tesserino&blocco=1');
    $attivi = (int) $uno('SELECT COUNT(*) FROM soci WHERE attivo = 1');
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'class="tesserino"') === $attivi && substr_count(testo($r), 'Rossi, Mario') === $attivi,
        "l'admin stampa i $attivi soci attivi, firmati dal presidente", $esito);
    $db->exec("INSERT INTO iscrizioni_enti (id_iscrizione, id_socio, id_ente, anno, numero_tessera) VALUES ('t-x', 1, 2, 1999, 'CAI-1999')");
    $r = $admin->get('index.php?p=tesserino&blocco=1&quali=iscritti&ente=2&anno=1999');
    verifica(substr_count($r['corpo'], 'class="tesserino"') === 1 && str_contains(testo($r), 'CAI n. CAI-1999') && str_contains(testo($r), 'Tessera socio 1999'),
        'solo gli iscritti a un ente in un anno, con la tessera di quell\'anno', $esito);
    verifica(str_contains(testo($r), 'nessun presidente in carica'), '...nel 1999 il presidente di oggi non firma', $esito);
    $db->exec("DELETE FROM iscrizioni_enti WHERE id_iscrizione = 't-x'");
    $db->exec("DELETE FROM cariche WHERE id_carica = 'c-pres'");
    $r = $admin->get('index.php?p=soci');
    verifica(str_contains($r['corpo'], 'p=tesserino&amp;blocco=1'), 'pulsante «Tesserini» nella pagina dei soci', $esito);

    echo "\n6. Copia di sicurezza e importazione\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copia = $admin->get($r['location'])['corpo'];
    $dati = json_decode($copia, true);
    verifica(isset($dati['tabelle']['enti'], $dati['tabelle']['iscrizioni_enti']) && str_contains($copia, $cfAnna), 'la copia contiene enti, iscrizioni e codici fiscali', $esito);
    $prima = (int) $uno('SELECT COUNT(*) FROM iscrizioni_enti');
    $db->exec('DELETE FROM iscrizioni_enti');
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $copia, 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica((int) $uno('SELECT COUNT(*) FROM iscrizioni_enti') === $prima && $uno('SELECT codice_fiscale FROM soci_riservati WHERE id_socio = 2') === $cfAnna
          && $uno('SELECT codice_socio FROM soci WHERE id_socio = 2') === '0012', 'importazione: iscrizioni, codice fiscale e codice socio tornano', $esito);
    unset($dati['tabelle']['enti'], $dati['tabelle']['iscrizioni_enti']);
    foreach (['soci', 'soci_riservati', 'soci_periodi_attivita'] as $t) {
        $dati['tabelle'][$t] = array_values(array_filter($dati['tabelle'][$t], static fn($s) => (int) $s['id_socio'] !== 3));
    }
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', json_encode($dati), 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $r = $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    verifica(str_contains(testo($r), 'non contiene i tesseramenti'), 'anteprima: avviso del file senza tesseramenti', $esito);
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica((int) $uno('SELECT COUNT(*) FROM iscrizioni_enti') === $prima - 2 && str_contains(testo($r), '2 iscrizioni a SSI, CAI o altri enti erano di soci che nel file non ci sono'),
        '...le iscrizioni restano ai soci che ci sono, le altre si contano', $esito, mb_substr(testo($r), 0, 300));
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
