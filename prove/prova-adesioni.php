<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-adesioni.php
 *  Descrizione ..: «Partecipo», inviti in calendario via email (server SMTP finto), file .ics.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.36.0 2026-12-28  D.Candela  Prima stesura.
 *  0.37.0 2026-12-28  D.Candela  Scheda di sicurezza.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-adesioni.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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

/** Testo e invito di un messaggio in due parti; le righe piegate dell'invito si riuniscono. */
function parti(string $int, string $corpo): array
{
    $r = ['testo' => '', 'ics' => '', 'tipo' => ''];
    if (preg_match('/boundary="([^"]+)"/', $int, $m)) {
        foreach (explode('--' . $m[1], $corpo) as $p) {
            if (preg_match('/Content-Type: ([^\r]+)\r\n.*?\r\n\r\n(.*)/s', $p, $x)) {
                $chiaro = (string) base64_decode(str_replace("\r\n", '', $x[2]));
                if (str_starts_with($x[1], 'text/calendar')) {
                    $r['tipo'] = $x[1];
                    $r['ics'] = str_replace("\r\n ", '', $chiaro);
                } else {
                    $r['testo'] = $chiaro;
                }
            }
        }
    }
    return $r;
}

/** @return list<array{busta:string,intestazioni:string,corpo:string}> i messaggi arrivati, in ordine */
function arrivati(string $cartella): array
{
    $esito = [];
    foreach (glob("$cartella/messaggio-*.eml") ?: [] as $f) {
        [$busta, $dati] = explode("\n\n", file_get_contents($f), 2);
        [$int, $corpo] = explode("\r\n\r\n", $dati, 2);
        $esito[] = ['busta' => $busta, 'intestazioni' => $int, 'grezzo' => $corpo] + parti($int, $corpo);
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

    $admin->get('index.php?p=configurazione');
    $admin->post('index.php?p=configurazione', $imp);
    $fra = static fn(int $g): string => date('Y-m-d', strtotime("+$g days"));
    $modulo = 'index.php?p=pianificazione-modulo';
    $dati = ['data_inizio' => $fra(20), 'data_fine' => '', 'stato' => 'programmata', 'tipo' => 'Esplorazione/scavo', 'topos' => 'Abisso; della "Faggeta", ramo è', 'ritrovo' => 'Casello di Carsoli',
        'ora_inizio' => '08:00', 'ora_fine' => '19:30', 'descrizione' => "Prima riga\nseconda riga", 'organizzatore' => 'Bianchi, Anna', 'coordinate' => '42.1234, 13.4321', 'tipo_coordinate' => 'Gradi decimali',
        'posti_max' => '3', 'iscrizioni_entro' => $fra(18), 'inviti' => '1'];
    $crea = static function (Browser $b, array $d) use ($modulo): array {
        $b->get($modulo);
        $r = $b->post($modulo, $d);
        return [$r, preg_match('/[?&]id=([^&#]+)/', $r['location'], $m) ? $m[1] : ''];
    };
    $chi = static fn(string $id): string => (string) $uno("SELECT GROUP_CONCAT(COALESCE(id_socio, nome_ospite) ORDER BY posizione) FROM partecipanti WHERE id_pianificazione = '$id'");
    $rcpt = static function () use ($posta): string {
        preg_match_all('/<([^>]+)>/', implode("\n", array_map(static fn(array $m): string => implode("\n", preg_grep('/RCPT|rcpt|TO/', explode("\n", $m['busta'])) ?: [$m['busta']]), arrivati($posta))), $x);
        $a = array_values(array_diff($x[1], ['segreteria@prova.it']));
        sort($a);
        return implode(',', $a);
    };

    echo "\n1. Orari, posti e chiusura\n";
    foreach ([['ora_fine' => '07:00', 'cosa' => 'viene prima'], ['posti_max' => '0', 'cosa' => 'posti'], ['iscrizioni_entro' => $fra(21), 'cosa' => 'al più tardi'], ['ora_inizio' => '25:00', 'cosa' => '08:30']] as $x) {
        [$r] = $crea($anna, array_diff_key($x, ['cosa' => 1]) + $dati);
        verifica(str_contains(errore($r), $x['cosa']), 'respinto: ' . $x['cosa'], $esito, errore($r));
    }
    [$r, $u] = $crea($anna, $dati);
    $scheda = "index.php?p=pianificazione-scheda&id=$u";
    verifica($u !== '' && $uno("SELECT CONCAT_WS('|', ora_inizio, ora_fine, ritrovo, posti_max, iscrizioni_entro) FROM pianificazione") === '08:00:00|19:30:00|Casello di Carsoli|3|' . $fra(18), 'uscita creata con orari, ritrovo, posti e chiusura', $esito, errore($r));
    verifica(arrivati($posta) === [], 'nessun partecipante, nessuna email', $esito);

    echo "\n2. «Partecipo»\n";
    $r = $anna->get($scheda);
    verifica(str_contains($r['corpo'], 'value="partecipo"') && str_contains($r['corpo'], 'data-gic="conto">0 su 3<'), 'il pulsante e i posti nella scheda', $esito);
    $r = $anna->post($scheda, ['azione' => 'partecipo', 'nota' => 'Ho 3 posti <in auto>']);
    $m = arrivati($posta);
    verifica($r['stato'] === 302 && $chi($u) === '2' && $rcpt() === 'anna@prova.it', 'iscritta subito, e l\'invito arriva solo a lei', $esito, errore($r) . $rcpt());
    $r = $anna->get($scheda);
    verifica(str_contains($r['corpo'], 'Ho 3 posti &lt;in auto&gt;') && str_contains($r['corpo'], 'value="non-vengo"') && !str_contains($r['corpo'], '</i> Partecipo'), 'nota visibile, protetta; ora c\'è «Non vengo più»', $esito);
    $ics = $m[0]['ics'] ?? '';
    $utc = static fn(string $o): string => (new DateTimeImmutable($fra(20) . " $o", new DateTimeZone('Europe/Rome')))->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z');
    verifica(str_contains($m[0]['tipo'] ?? '', 'method=REQUEST') && str_contains($ics, "\r\nMETHOD:REQUEST\r\n") && str_contains($ics, 'DTSTART:' . $utc('08:00')) && str_contains($ics, 'DTEND:' . $utc('19:30')), 'invito REQUEST con gli orari italiani portati in UTC', $esito, $ics);
    verifica(str_contains($ics, 'SUMMARY:Esplorazione/scavo: Abisso\; della "Faggeta"\, ramo è') && str_contains($ics, 'LOCATION:Casello di Carsoli') && str_contains($ics, 'Prima riga\nseconda riga'), 'titolo, ritrovo e descrizione con i caratteri speciali protetti', $esito, $ics);
    verifica(str_contains($ics, 'mailto:segreteria@prova.it') && str_contains($ics, 'PARTSTAT=ACCEPTED;RSVP=FALSE:mailto:anna@prova.it') && substr_count($ics, 'ATTENDEE') === 1, 'organizzatore il gruppo; tra gli invitati solo chi riceve', $esito, $ics);
    verifica(!str_contains($ics . $m[0]['testo'], '42.1234') && str_contains($ics, 'https://gic.prova.it/index.php?p=pianificazione-scheda&id=' . $u), 'niente coordinate fuori dal sito, ma il collegamento alla scheda', $esito);
    preg_match('/boundary="([^"]+)"/', $m[0]['intestazioni'], $x);
    preg_match('/text\/calendar.*?\r\n\r\n(.*?)\r\n--/s', $m[0]['grezzo'], $y);
    $lunghe = array_filter(explode("\r\n", (string) base64_decode(str_replace("\r\n", '', $y[1] ?? ''))), static fn(string $s): bool => strlen($s) > 75 || !mb_check_encoding($s, 'UTF-8'));
    verifica(isset($y[1]) && $lunghe === [], 'righe dell\'invito entro 75 byte, senza spezzare gli accenti', $esito, implode('|', $lunghe));
    verifica(str_contains($m[0]['testo'], 'Ciao Anna') && str_contains($m[0]['testo'], 'Non vengo più') && $uno("SELECT CONCAT(tipo, esito) FROM email_invii ORDER BY inviata_il DESC LIMIT 1") === 'invitoinviata', 'testo leggibile, e nel registro', $esito);
    svuota($posta);
    $anna->post($scheda, ['azione' => 'partecipo', 'nota' => 'Solo 2 posti']);
    verifica($chi($u) === '2' && $uno("SELECT nota FROM partecipanti WHERE id_pianificazione = '$u'") === 'Solo 2 posti' && arrivati($posta) === [], 'corregge la nota: niente doppioni né altre email', $esito);

    echo "\n3. Modifiche dell'organizzatore\n";
    $admin->get("$modulo&id=$u");
    $r = $admin->post("$modulo&id=$u", ['partecipanti' => ['2', '5', '4'], 'note' => 'Portare acqua'] + $dati);
    verifica($rcpt() === 'niccolo@prova.it' && $uno("SELECT nota FROM partecipanti WHERE id_pianificazione = '$u' AND id_socio = 2") === 'Solo 2 posti', 'aggiunge due soci: email solo ai nuovi con l\'indirizzo, la nota di Anna resta', $esito, $rcpt());
    verifica(str_contains(testo($admin->get($scheda)), 'Senza email nella scheda: Neri, Sara'), '...e dice chi non ha l\'email', $esito);
    svuota($posta);
    $r = $admin->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    verifica(str_contains(errore($r), 'posti sono finiti') && $chi($u) === '2,5,4', 'posti finiti: non ci si iscrive', $esito, errore($r));
    $admin->get("$modulo&id=$u");
    $admin->post("$modulo&id=$u", ['partecipanti' => ['2', '5', '4'], 'data_inizio' => $fra(25)] + $dati);
    $m = arrivati($posta);
    verifica($rcpt() === 'anna@prova.it,niccolo@prova.it' && str_contains($m[0]['testo'], 'è cambiato qualcosa') && preg_match('/SEQUENCE:(\d+)/', $m[0]['ics'], $x) === 1 && (int) $x[1] >= 3 && str_contains($m[0]['ics'], "UID:$u@gic-php"),
        'cambia il giorno: invito aggiornato a tutti, stesso evento con revisione più alta', $esito, $rcpt() . ($m[0]['ics'] ?? ''));
    svuota($posta);
    $admin->get("$modulo&id=$u");
    $admin->post("$modulo&id=$u", ['partecipanti' => ['2', '4'], 'data_inizio' => $fra(25)] + $dati);
    $m = arrivati($posta);
    verifica($rcpt() === 'niccolo@prova.it' && str_contains($m[0]['tipo'], 'method=CANCEL') && str_contains($m[0]['ics'], 'STATUS:CANCELLED') && str_contains($m[0]['testo'], 'non sei più tra i partecipanti'), 'tolto dall\'organizzatore: l\'evento si cancella', $esito, $rcpt());
    svuota($posta);
    $admin->get("$modulo&id=$u");
    $admin->post("$modulo&id=$u", ['partecipanti' => ['2', '4', '5'], 'data_inizio' => $fra(26), 'inviti' => ''] + $dati);
    verifica(arrivati($posta) === [] && $chi($u) === '2,4,5', 'casella tolta: si salva senza mandare niente', $esito);
    $r = $anna->post($scheda, ['azione' => 'invita']);
    verifica($r['stato'] === 302 && $rcpt() === 'anna@prova.it,niccolo@prova.it', '«Rimanda l\'invito a tutti»: chi ha inserito l\'uscita può', $esito, $rcpt());
    svuota($posta);

    echo "\n4. «Non vengo più», annullamento, eliminazione\n";
    $r = $anna->post($scheda, ['azione' => 'non-vengo']);
    $m = arrivati($posta);
    verifica($chi($u) === '4,5' && $rcpt() === 'anna@prova.it' && str_contains($m[0]['ics'], 'METHOD:CANCEL'), 'si toglie da sola, e l\'evento sparisce dal suo calendario', $esito, $rcpt());
    $primaRev = (int) preg_replace('/.*SEQUENCE:(\d+).*/s', '$1', $m[0]['ics']);
    svuota($posta);
    $anna->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    $m = arrivati($posta);
    verifica((int) preg_replace('/.*SEQUENCE:(\d+).*/s', '$1', $m[0]['ics'] ?? '') > $primaRev, 'se ci ripensa, il nuovo invito supera la cancellazione', $esito);
    svuota($posta);
    $db->exec("UPDATE pianificazione SET iscrizioni_entro = CURDATE() - INTERVAL 1 DAY, posti_max = NULL WHERE id_pianificazione = '$u'");
    $r = $admin->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    verifica(str_contains(errore($r), 'iscrizioni si sono chiuse') && !str_contains($admin->get($scheda)['corpo'], '</i> Partecipo'), 'dopo la chiusura non ci si iscrive', $esito, errore($r));
    $anna->post($scheda, ['azione' => 'non-vengo']);
    verifica($chi($u) === '4,5', '...ma ci si può ancora togliere', $esito);
    svuota($posta);
    $anna->post($scheda, ['azione' => 'annulla']);
    $m = arrivati($posta);
    verifica($rcpt() === 'niccolo@prova.it' && str_contains($m[0]['testo'], 'non è più in programma') && str_contains($m[0]['ics'], 'METHOD:CANCEL'), 'uscita annullata: avvisati gli iscritti', $esito, $rcpt());
    $r = $anna->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    verifica(str_contains(errore($r), 'annullata'), 'a un\'uscita annullata non ci si iscrive', $esito, errore($r));
    svuota($posta);
    $anna->post($scheda, ['azione' => 'riprogramma']);
    verifica($rcpt() === 'niccolo@prova.it' && str_contains(arrivati($posta)[0]['ics'], 'METHOD:REQUEST'), 'riportata in programma: l\'invito riparte', $esito, $rcpt());
    svuota($posta);
    $anna->post($scheda, ['azione' => 'elimina']);
    verifica($rcpt() === 'niccolo@prova.it' && str_contains(arrivati($posta)[0]['ics'], 'METHOD:CANCEL') && (int) $uno('SELECT COUNT(*) FROM pianificazione') === 0, 'eliminata: l\'evento si cancella', $esito, $rcpt());
    svuota($posta);

    echo "\n5. Calendario senza email, casi limite\n";
    [, $u] = $crea($anna, ['ora_fine' => '', 'data_fine' => $fra(21), 'inviti' => ''] + $dati);
    $scheda = "index.php?p=pianificazione-scheda&id=$u";
    $r = $anna->get("index.php?p=pianificazione-ics&id=$u");
    verifica(str_contains($r['corpo'], 'METHOD:PUBLISH') && str_contains($r['corpo'], 'DTSTART;VALUE=DATE:' . str_replace('-', '', $fra(20))) && str_contains($r['corpo'], 'DTEND;VALUE=DATE:' . str_replace('-', '', $fra(22))) && !str_contains($r['corpo'], 'ATTENDEE'),
        'file .ics: due giorni interi, senza invitati', $esito, $r['corpo']);
    $r = $anna->get($scheda);
    verifica(str_contains($r['corpo'], 'https://calendar.google.com/calendar/render?action=TEMPLATE') && !str_contains($r['corpo'], '42.1234%2C'), 'collegamento a Google Calendar, senza coordinate', $esito);
    $admin->post('index.php?p=configurazione', ['smtp_porta' => '1'] + $imp);
    $r = $anna->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    verifica($r['stato'] === 302 && $chi($u) === '2' && str_contains(testo($anna->get($scheda)), 'non è partita'), 'server di posta spento: iscritta lo stesso, e lo dice', $esito, errore($r));
    $admin->post('index.php?p=configurazione', ['modo' => 'spento'] + $imp);
    $anna->post($scheda, ['azione' => 'non-vengo']);
    $r = $anna->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    verifica($r['stato'] === 302 && $chi($u) === '2' && !str_contains($anna->get("$modulo&id=$u")['corpo'], 'name="inviti"'), 'invio spento: ci si iscrive, e il modulo non propone gli inviti', $esito);
    verifica(str_contains(testo($anna->get('index.php?p=home')), '· partecipi'), 'pagina iniziale: «partecipi»', $esito);
    $db->exec("UPDATE pianificazione SET data_inizio = CURDATE() - INTERVAL 2 DAY, data_fine = NULL, iscrizioni_entro = NULL");
    $r = $anna->post($scheda, ['azione' => 'non-vengo']);
    verifica(str_contains(errore($r), 'già cominciata') && $chi($u) === '2', 'a uscita passata non ci si toglie più', $esito, errore($r));
    $db->exec("UPDATE utenti SET id_socio = NULL WHERE id_utente = 'u-anna'");
    $db->exec("UPDATE pianificazione SET data_inizio = CURDATE() + INTERVAL 5 DAY");
    $r = $anna->post($scheda, ['azione' => 'partecipo', 'nota' => '']);
    verifica(str_contains(errore($r), 'non è collegato'), 'accesso senza socio: si spiega che cosa fare', $esito, errore($r));
    $db->exec("UPDATE utenti SET id_socio = 2 WHERE id_utente = 'u-anna'");
    $r = $anna->get("index.php?p=pianificazione-registra&id=$u");
    verifica(preg_match('/name="partecipanti\[\]" value="2"[^>]* checked/', $r['corpo']) === 1, '«Registra come…»: chi si è iscritto è già tra i partecipanti', $esito);

    echo "\n6. Scheda di sicurezza\n";
    $db->exec("UPDATE pianificazione SET ora_fine = '22:30', data_inizio = '" . $fra(5) . "', data_fine = NULL, allarme_ore = NULL WHERE id_pianificazione = '$u'");
    $sic = "index.php?p=pianificazione-sicurezza&id=$u";
    $dati = ['data_inizio' => $fra(5), 'iscrizioni_entro' => '', 'ora_fine' => '22:30', 'partecipanti' => ['2'], 'ospiti' => 'Ospite <Uno>', 'inviti' => ''] + $dati;
    $salva = static function (array $d) use ($admin, $modulo, $u, $dati): array { $admin->get("$modulo&id=$u"); return $admin->post("$modulo&id=$u", $d + $dati); };
    foreach ([[['allarme_ore' => '0'], 'da 1 a 72'], [['allarme_ore' => '100'], 'da 1 a 72'], [['allarme_ore' => '3', 'ora_fine' => ''], 'rientro previsto']] as [$x, $cosa]) {
        verifica(str_contains(errore($r = $salva($x)), $cosa), "respinto: $cosa", $esito, errore($r));
    }
    $r = $anna->get($scheda);
    verifica(str_contains($r['corpo'], 'data-gic="manca-emergenza"') && str_contains($r['corpo'], 'data-gic="sicurezza"'), 'chi partecipa: pulsante della scheda, e avviso che manca il suo contatto', $esito);
    $r = $anna->get($sic);
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'a-penna') >= 5 && str_contains(testo($r), 'Senza contatto di emergenza: Bianchi, Anna'), 'quel che manca resta da scrivere a penna, e si dice di chi', $esito);
    $miei = ['azione' => 'riservati', 'email' => 'anna@prova.it', 'numero_telefono' => '333 111', 'data_di_nascita' => '', 'sesso' => '', 'luogo_nascita' => '', 'provincia_nascita' => '', 'codice_fiscale' => '', 'indirizzo' => '', 'cap' => '', 'comune' => '', 'provincia' => ''];
    $r = $anna->post('index.php?p=socio&id=2', ['emergenza_nome' => 'Maria', 'emergenza_telefono' => ''] + $miei);
    verifica(str_contains(errore($r), 'serve anche il telefono'), 'contatto senza telefono: respinto', $esito, errore($r));
    $r = $anna->post('index.php?p=socio&id=2', ['emergenza_nome' => 'Maria <madre>', 'emergenza_telefono' => '333 999'] + $miei);
    verifica($r['stato'] === 302 && str_contains($anna->get('index.php?p=socio&id=2')['corpo'], 'Maria &lt;madre&gt; 333 999') && !str_contains($anna->get($scheda)['corpo'], 'manca-emergenza'), 'lo scrive da sé nella propria scheda, e l\'avviso sparisce', $esito, errore($r));
    $r = $salva(['allarme_ore' => '3', 'referente' => 'Elena, 333 777']);
    $r = $anna->get($sic);
    $t = testo($r);
    verifica(str_contains($t, 'ore 01:30 del') && str_contains($t, date('d/m/Y', strtotime($fra(6)))) && str_contains($t, 'Elena, 333 777'), 'rientro alle 22:30 più 3 ore: allarme all\'1:30 del giorno dopo', $esito, $t);
    verifica(str_contains($t, '333 111') && str_contains($t, '333 999') && str_contains($r['corpo'], 'Ospite &lt;Uno&gt;') && str_contains($t, '(ospite)') && str_contains($t, '42.1234'), 'telefoni, contatti, ospiti e coordinate', $esito, $t);
    // Un altro socio, con i contatti condivisi tra soci: il caso più largo.
    $db->exec("UPDATE configurazione_gruppo SET contatti_soci_utenti = 1");
    $db->exec("UPDATE utenti SET id_socio = 5 WHERE id_utente = 'u-anna'");
    $r = $anna->get($sic);
    verifica($r['stato'] === 403 && !str_contains($r['corpo'], '333 999') && !str_contains($anna->get($scheda)['corpo'], 'data-gic="sicurezza"'), 'chi non partecipa: 403 anche con l\'indirizzo diretto, e niente pulsante', $esito, (string) $r['stato']);
    $r = $anna->get('index.php?p=socio&id=2');
    verifica(str_contains($r['corpo'], '333 111') && !str_contains($r['corpo'], '333 999') && !str_contains($r['corpo'], 'Maria'), 'contatti condivisi: il telefono sì, il contatto di emergenza no', $esito);
    $db->exec("UPDATE utenti SET id_socio = NULL WHERE id_utente = 'u-anna'");
    verifica($anna->get($sic)['stato'] === 403, 'accesso senza socio: 403', $esito);
    $db->exec("UPDATE utenti SET id_socio = 2 WHERE id_utente = 'u-anna'");
    verifica($admin->get($sic)['stato'] === 200 && !str_contains($chi($u), '1'), 'amministratore: la vede anche senza partecipare', $esito);
    $db->exec("DELETE FROM partecipanti WHERE id_socio = 2");
    verifica($anna->get($sic)['stato'] === 403, 'chi si toglie non la vede più', $esito);
    verifica(!str_contains($admin->get('index.php?p=soci-csv')['corpo'], '333 999') && !str_contains($anna->get("index.php?p=pianificazione-ics&id=$u")['corpo'], '333 777'), 'i contatti non finiscono né nel CSV dei soci né nel calendario', $esito);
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
