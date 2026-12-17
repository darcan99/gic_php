<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-email.php
 *  Descrizione ..: Prova dell'invio delle email con un server SMTP finto
 *                  (prove/finto-smtp.php): impostazioni e password cifrata,
 *                  email di prova, convocazione agli aventi diritto con
 *                  registro, nuovi invii, destinatari rifiutati, invio
 *                  spento, copie di sicurezza senza la password.
 *
 *                  Uso:
 *                    php prove/prova-email.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.14.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.14.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-email.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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
        $esito[] = ['busta' => $busta, 'intestazioni' => $int, 'corpo' => (string) base64_decode(str_replace("\r\n", '', $corpo))];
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

    echo "\n1. Impostazioni (R-MAIL-1)\n";
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], 'data-gic="email"') && !str_contains($r['corpo'], 'data-gic="email-prova"'), 'sezione Email; invio spento, niente prova', $esito);
    $r = $admin->post('index.php?p=configurazione', ['smtp_host' => ''] + $imp);
    verifica(str_contains(errore($r), 'Indica il server SMTP'), 'SMTP senza server', $esito, errore($r));
    $r = $admin->post('index.php?p=configurazione', ['mittente_email' => 'non-un-indirizzo'] + $imp);
    verifica(str_contains(errore($r), 'Il mittente non è un indirizzo'), 'mittente non valido', $esito, errore($r));
    $r = $admin->post('index.php?p=configurazione', ['smtp_porta' => '70000'] + $imp);
    verifica(str_contains(errore($r), 'porta SMTP'), 'porta fuori misura', $esito, errore($r));
    $r = $admin->post('index.php?p=configurazione', ['indirizzo_app' => 'javascript:alert(1)'] + $imp);
    verifica(str_contains(errore($r), 'http://'), 'indirizzo di GIC-PHP non web', $esito, errore($r));
    $r = $admin->post('index.php?p=configurazione', $imp);
    $cifrata = (string) $uno('SELECT smtp_password_cifrata FROM email_impostazioni');
    verifica($r['stato'] === 302 && $cifrata !== '' && !str_contains($cifrata, 'Pw-Smtp-1') && !str_contains(base64_decode($cifrata), 'Pw-Smtp-1'), 'salvate; la password è cifrata', $esito, errore($r));
    verifica($uno('SELECT mittente_nome FROM email_impostazioni') === 'Segreteria GGP Bcc: spia@altrove.it' && $uno('SELECT indirizzo_app FROM email_impostazioni') === 'https://gic.prova.it',
        'R-MAIL-2: il nome del mittente sta su una riga; indirizzo senza / finale', $esito);
    $r = $admin->get('index.php?p=configurazione');
    verifica(!str_contains($r['corpo'], 'Pw-Smtp-1') && !str_contains($r['corpo'], $cifrata) && str_contains($r['corpo'], 'Salvata: lascia vuoto'), 'la pagina non rimostra la password', $esito);
    $admin->post('index.php?p=configurazione', ['smtp_password' => ''] + $imp);
    verifica($uno('SELECT smtp_password_cifrata FROM email_impostazioni') === $cifrata, 'password vuota: resta quella salvata', $esito);
    $r = $anna->post('index.php?p=configurazione', $imp);
    verifica($r['stato'] === 403, 'un socio non cambia la posta', $esito, (string) $r['stato']);

    echo "\n2. Email di prova\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'email-prova', 'prova_a' => 'admin@prova.it']);
    $m = arrivati($posta);
    verifica($r['stato'] === 302 && count($m) === 1 && str_contains($m[0]['busta'], '<admin@prova.it>') && str_contains($m[0]['corpo'], 'Questa è una email di prova'),
        'arrivata, con il testo in UTF-8', $esito, errore($r));
    verifica(isset($m[0]) && preg_match('/^From: =\?UTF-8\?B\?/m', $m[0]['intestazioni']) === 1 && preg_match('/^Bcc:/mi', $m[0]['intestazioni']) === 0
          && str_contains($m[0]['intestazioni'], 'Reply-To: presidente@prova.it'), 'R-MAIL-2: nessuna intestazione aggiunta dal nome', $esito, $m[0]['intestazioni'] ?? '');
    verifica($uno("SELECT CONCAT(tipo, esito, inviata_da) FROM email_invii") === 'provainviataadmin@prova.it', 'nel registro', $esito);
    $admin->post('index.php?p=configurazione', ['smtp_password' => 'Sbagliata-1'] + $imp);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'email-prova', 'prova_a' => 'admin@prova.it']);
    verifica(str_contains(errore($r), 'non accetta utente e password'), 'password sbagliata: si dice', $esito, errore($r));
    $admin->post('index.php?p=configurazione', $imp);
    svuota($posta);

    echo "\n3. Convocazione (R-RIU-7, R-MAIL-3)\n";
    $r = $admin->post('index.php?p=riunione-modulo', ['chi' => 'assemblea', 'prima_data' => date('Y-m-d', strtotime('+20 days')), 'prima_ora' => '20:00',
        'seconda_data' => date('Y-m-d', strtotime('+21 days')), 'seconda_ora' => '20:30', 'luogo' => 'Sede sociale', 'punti' => "Programma dell'anno\nVarie ed eventuali"]);
    preg_match('/[?&]id=([^&#]+)/', $r['location'], $x);
    $a1 = rawurldecode($x[1] ?? '');
    $url = 'index.php?p=riunione&id=' . rawurlencode($a1);
    $r = $admin->get($url);
    verifica(str_contains(testo($r), "5 aventi diritto: 4 con l'indirizzo, 0 l'hanno già ricevuta") && str_contains(testo($r), 'Senza indirizzo nella scheda (avvisali in altro modo): Neri, Sara'),
        'la scheda conta aventi diritto, indirizzi, chi non ne ha', $esito, mb_substr(testo($r), 0, 0));
    $r = $anna->post($url, ['azione' => 'email']);
    verifica($r['stato'] === 403 && arrivati($posta) === [], 'un socio non invia', $esito, (string) $r['stato']);
    $r = $admin->post($url, ['azione' => 'email']);
    $r = $admin->get($r['location']);
    $m = arrivati($posta);
    verifica(count($m) === 3 && str_contains(testo($r), 'Convocazione inviata a 3 soci. Non partite: Verdi, Luca:') && str_contains(testo($r), 'Senza indirizzo email: Neri, Sara'),
        'inviata a 3; il destinatario rifiutato e chi non ha l\'indirizzo si dicono', $esito, mb_substr(testo($r), 0, 400));
    $gialli = array_values(array_filter($m, static fn(array $x): bool => str_contains($x['busta'], 'niccolo@')))[0] ?? ['corpo' => '', 'intestazioni' => ''];
    verifica(str_contains($gialli['corpo'], 'Gentile Gialli, Niccolò') && str_contains($gialli['corpo'], "1. Programma dell'anno") && str_contains($gialli['corpo'], 'in seconda convocazione')
          && str_contains($gialli['corpo'], 'https://gic.prova.it/index.php?p=riunione&id=' . $a1) && str_contains($gialli['corpo'], 'al più 3 deleghe'),
        'il testo: nome, ordine del giorno, seconda convocazione, deleghe, collegamento', $esito, $gialli['corpo']);
    verifica(preg_match('/^To: =\?UTF-8\?B\?[^,\r\n]*\?= <niccolo@prova\.it>\r?$/m', $gialli['intestazioni']) === 1, 'R-MAIL-2: la virgola del nome è dentro la codifica', $esito, $gialli['intestazioni']);
    verifica(preg_match('/^Subject: =\?UTF-8\?B\?/m', $gialli['intestazioni']) === 1
          && str_contains((string) ((iconv_mime_decode_headers($gialli['intestazioni'], 0, 'UTF-8') ?: [])['Subject'] ?? ''), 'Convocazione: assemblea ordinaria dei soci del '),
        'oggetto codificato e leggibile', $esito, $gialli['intestazioni']);
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(id_socio, esito) ORDER BY id_socio) FROM email_invii WHERE id_riunione = '$a1'") === '1inviata,2inviata,3errore,5inviata',
        'R-MAIL-3: registro con il rifiuto', $esito);
    verifica(!str_contains(implode('', array_column($m, 'busta')), 'ugo@'), 'il socio non attivo non la riceve', $esito);
    svuota($posta);
    $r = $admin->post($url, ['azione' => 'email']);
    verifica(arrivati($posta) === [] && (int) $uno("SELECT COUNT(*) FROM email_invii WHERE id_riunione = '$a1' AND id_socio = 3") === 2, 'di nuovo: si riprova solo chi non l\'ha ricevuta', $esito);
    $db->exec("UPDATE soci_riservati SET email = 'luca@prova.it' WHERE id_socio = 3");
    $admin->post($url, ['azione' => 'email']);
    $m = arrivati($posta);
    verifica(count($m) === 1 && str_contains($m[0]['busta'], 'luca@prova.it'), 'corretto l\'indirizzo, parte solo a lui', $esito);
    $r = $admin->get($url);
    verifica(preg_match('/<button[^>]*value="email" disabled/', $r['corpo']) === 1, 'ricevuta da tutti: il pulsante si spegne', $esito);
    $r = $admin->post($url, ['azione' => 'email']);
    verifica(str_contains(errore($r), "l'hanno già ricevuta tutti"), '...e il nuovo invio lo dice', $esito, errore($r));
    svuota($posta);
    $admin->post($url, ['azione' => 'email', 'tutti' => '1']);
    verifica(count(arrivati($posta)) === 4, '«Invia di nuovo a tutti»: 4', $esito);
    svuota($posta);

    echo "\n4. Riunione di un organo, invio spento, server assente\n";
    $db->exec("INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal) VALUES ('c1', 1, 2, 'Bianchi, Anna', '2020-01-01'), ('c2', 5, 4, 'Neri, Sara', '2020-01-01')");
    $r = $admin->post('index.php?p=riunione-modulo', ['chi' => 'O1', 'prima_data' => date('Y-m-d', strtotime('+5 days')), 'prima_ora' => '21:00', 'luogo' => 'Online', 'punti' => 'Calendario']);
    preg_match('/[?&]id=([^&#]+)/', $r['location'], $x);
    $uo = 'index.php?p=riunione&id=' . $x[1];
    $admin->post($uo, ['azione' => 'email']);
    $m = arrivati($posta);
    verifica(count($m) === 1 && str_contains($m[0]['busta'], 'anna@prova.it') && str_contains($m[0]['corpo'], 'la riunione del Consiglio direttivo') && !str_contains($m[0]['corpo'], 'deleghe'),
        'organo: solo i componenti con l\'indirizzo, niente deleghe', $esito);
    svuota($posta);
    $r = $admin->post('index.php?p=riunione-modulo&id=' . rawurlencode($a1), ['chi' => 'assemblea', 'prima_data' => date('Y-m-d', strtotime('+20 days')), 'prima_ora' => '20:00', 'luogo' => 'Sede sociale', 'punti' => 'Programma']);
    $admin->post($url, ['azione' => 'annulla']);
    $r = $admin->post($url, ['azione' => 'email', 'tutti' => '1']);
    verifica(str_contains(errore($r), 'annullata') && arrivati($posta) === [], 'riunione annullata: niente invio', $esito, errore($r));
    $admin->post($url, ['azione' => 'ripristina']);
    $admin->post('index.php?p=configurazione', ['modo' => 'spento'] + $imp);
    $r = $admin->get($url);
    verifica(str_contains(testo($r), "L'invio delle email è spento"), 'invio spento: la scheda lo dice', $esito);
    $r = $admin->post($url, ['azione' => 'email', 'tutti' => '1']);
    verifica(str_contains(errore($r), 'è spento') && arrivati($posta) === [], '...e non parte niente', $esito, errore($r));
    $admin->post('index.php?p=configurazione', ['smtp_porta' => (string) ($portaSmtp + 1000)] + $imp);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'email-prova', 'prova_a' => 'admin@prova.it']);
    verifica(str_contains(errore($r), 'non risponde'), 'server che non risponde: si dice', $esito, errore($r));
    $admin->post('index.php?p=configurazione', $imp);

    echo "\n5. Copia di sicurezza\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copia = $admin->get($r['location'])['corpo'];
    $dati = json_decode($copia, true);
    verifica(isset($dati['tabelle']['email_impostazioni'][0]) && !array_key_exists('smtp_password_cifrata', $dati['tabelle']['email_impostazioni'][0])
          && !str_contains($copia, $cifrata) && count($dati['tabelle']['email_invii'] ?? []) > 0, 'la copia ha il registro, non la password', $esito);
    $invii = (int) $uno('SELECT COUNT(*) FROM email_invii');
    $db->exec('DELETE FROM email_invii');
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $copia, 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $x) ? rawurldecode($x[1]) : '';
    $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione completata') && (int) $uno('SELECT COUNT(*) FROM email_invii') === $invii
          && $uno('SELECT smtp_password_cifrata FROM email_impostazioni') !== null && (int) $uno("SELECT COUNT(*) FROM email_invii WHERE id_riunione = '$a1'") > 0,
        'ripristino: registro di nuovo legato alle riunioni; la posta del server resta com\'è', $esito, mb_substr(testo($r), 0, 300));
    svuota($posta);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'email-prova', 'prova_a' => 'admin@prova.it']);
    verifica(count(arrivati($posta)) === 1, '...e la posta funziona ancora', $esito, errore($r));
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
