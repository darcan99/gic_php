<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-stampe.php
 *  Descrizione ..: Prova delle stampe (R-STA-1…4) e del certificato medico (R-CER-1…3), sui dati della demo.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 *  0.40.0 2026-12-28  D.Candela  Libro soci con le date precise.
 * ============================================================================
 */
require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-stampe.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags(str_replace('<', ' <', $r['corpo'])), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function errore(array $r): string
{
    return preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

/** Quello che il browser rimanderebbe dal modulo che contiene il campo $con. */
function modulo(array $r, string $con): array
{
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="UTF-8">' . $r['corpo']);
    $x = new DOMXPath($dom);
    $campi = [];
    foreach ($x->query("//form[.//*[@name='$con']]//*[@name]") as $n) {
        $nome = $n->getAttribute('name');
        if ($n->nodeName === 'select') {
            $scelta = $x->query('.//option[@selected]', $n)->item(0) ?? $x->query('.//option', $n)->item(0);
            $campi[$nome] = $scelta?->getAttribute('value') ?? '';
        } elseif ($n->nodeName === 'textarea') {
            $campi[$nome] = $n->textContent;
        } elseif (!in_array($n->getAttribute('type'), ['checkbox', 'radio', 'file', 'submit'], true) || ($n->hasAttribute('checked'))) {
            $campi[$nome] = $n->getAttribute('value');
        }
    }
    return array_filter($campi, static fn($v, $k): bool => !in_array($k, ['token', '_token'], true), ARRAY_FILTER_USE_BOTH);
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);

try {
    $comando = array_map('escapeshellarg', [PHP_BINARY, dirname(__DIR__) . '/strumenti/demo.php', $radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword, $sigla]);
    exec(implode(' ', $comando) . ' 2>&1', $uscita, $codice);
    if ($codice !== 0 || !is_file("$cartella/config.php")) {
        throw new RuntimeException('Demo non installata: ' . implode(' ', $uscita));
    }
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    foreach (['admin' => 'Demo-Admin-1', 'anna' => 'Demo-Socio-1', 'luca' => 'Demo-Socio-1', 'giulia' => 'Demo-Socio-1'] as $nome => $password) {
        $$nome = new Browser($base);
        $$nome->get('index.php?p=login');
        $$nome->post('index.php?p=login', ['email' => "$nome@demo.it", 'password' => $password]);
    }
    $luca_id = (int) $uno("SELECT id_socio FROM utenti WHERE email = 'luca@demo.it'");
    $anna_id = (int) $uno("SELECT id_socio FROM utenti WHERE email = 'anna@demo.it'");
    $assemblea = $uno("SELECT id_riunione FROM riunioni WHERE tipo = 'assemblea' AND verbale_chiuso_il IS NOT NULL LIMIT 1");
    $prossima = $uno('SELECT id_riunione FROM riunioni WHERE verbale_chiuso_il IS NULL LIMIT 1');
    $Y = (int) date('Y');
    $id = static fn(string $tabella, string $chiave): string => rawurlencode((string) $db->query("SELECT $chiave FROM $tabella LIMIT 1")->fetchColumn());

    echo "\n[Tutti i fogli: stesso modello]\n";
    $fogli = ['soci-libro', "socio-stampa&id=$luca_id", 'organi-stampa', 'organi-stampa&cosa=storico', 'delibere-stampa', 'associazione-stampa',
        "riunione-stampa&id=$assemblea&cosa=verbale", "riunione-stampa&id=$assemblea&cosa=presenze", "riunione-stampa&id=$prossima&cosa=convocazione", "riunione-stampa&id=$prossima&cosa=presenze", "riunione-stampa&libro=A&anno=$Y",
        'scheda-stampa&id=' . $id('attivita', 'id_attivita'), 'scheda-stampa&cosa=progetto&id=' . $id('progetti', 'id_progetto'),
        "contabilita-rendiconto-stampa&anno=$Y", "rendiconto-stampa&anno=$Y", 'ricevuta-stampa&id=' . $id('ricevute', 'id_ricevuta'), 'rimborso-stampa&id=' . $id('note_spese', 'id_nota'), 'magazzino-stampa', 'pianificazione-stampa',
        'pianificazione-sicurezza&id=' . $id('pianificazione', 'id_pianificazione'), 'corso-registro&id=' . $id('corsi', 'id_corso'), "tesseramenti-stampa&ente=1&anno=$Y"];
    foreach (['soci', 'riunioni', 'attivita', 'progetti', 'prima-nota', 'ricevute', 'quote', 'rimborsi', 'carico-scarico', 'corsi', 'istruttori', 'allievi', 'archivio', 'magazzinieri'] as $c) {
        $fogli[] = "elenco-stampa&cosa=$c";
    }
    if ($uno('SELECT COUNT(*) FROM uscite_di_progetto') > 0) {
        $fogli[] = 'scheda-stampa&cosa=uscita&id=' . $id('uscite_di_progetto', 'id_uscita');
    }
    $male = [];
    foreach ($fogli as $f) {
        $r = $admin->get("index.php?p=$f");
        if ($r['stato'] !== 200 || preg_match('/<b>(Warning|Notice|Deprecated|Fatal error)/', $r['corpo']) || !str_contains($r['corpo'], 'class="testata"') || !str_contains($r['corpo'], '@page{size:A4')
            || !str_contains($r['corpo'], 'assets/js/stampa.js') || str_contains($r['corpo'], 'gic-barra') || substr_count($r['corpo'], '<h1') < 1 || !str_contains($r['corpo'], '</html>')) {
            $male[] = "$f ({$r['stato']})";
        }
    }
    verifica($male === [], count($fogli) . ' stampe: tutte con carta intestata, titolo, piè di pagina e senza menu', $esito, implode(', ', $male));
    $ospite = new Browser($base);
    $aperte = array_filter($fogli, static fn(string $f): bool => $ospite->get("index.php?p=$f")['stato'] === 200);
    verifica($aperte === [], 'senza accesso non se ne apre nessuna', $esito, implode(', ', $aperte));

    echo "\n[Dalla pagina al foglio]\n";
    $male = [];
    $quante = 0;
    foreach (['soci', 'organi', 'delibere', 'riunioni', 'associazione', 'attivita', 'progetti', 'contabilita', 'ricevute', 'quote', 'rimborsi', 'carico-scarico', 'corsi', 'istruttori', 'allievi', 'archivio', 'magazzinieri', "socio&id=$luca_id", "riunione&id=$prossima",
        'attivita-scheda&id=' . $id('attivita', 'id_attivita'), 'progetto&id=' . $id('progetti', 'id_progetto')] as $p) {
        $r = $admin->get("index.php?p=$p");
        preg_match_all('/<a [^>]*href="([^"]+)"[^>]*data-stampa/', $r['corpo'], $m);
        $quante += count($m[1]);
        if ($m[1] === []) {
            $male[] = "$p: nessun pulsante";
        }
        foreach ($m[1] as $href) {
            if ($admin->get(html_entity_decode($href))['stato'] !== 200) {
                $male[] = "$p → $href";
            }
        }
    }
    verifica($male === [] && $quante >= 22, "$quante pulsanti di stampa in 21 pagine, e tutti portano a un foglio", $esito, implode(', ', $male));
    $r = $admin->get('index.php?p=ricevute&anno=' . ($Y - 1));
    verifica(preg_match('/href="([^"]*elenco-stampa[^"]*)"/', $r['corpo'], $m) === 1 && str_contains($m[1], 'anno=' . ($Y - 1)) && str_contains(testo($admin->get(html_entity_decode($m[1]))), 'Registro delle ricevute ' . ($Y - 1)), 'il pulsante porta con sé i filtri', $esito, $m[1] ?? '');

    echo "\n[Assemblee e organi]\n";
    $r = $admin->get("index.php?p=riunione-stampa&id=$prossima&cosa=presenze");
    $aventi = (int) $uno('SELECT COUNT(*) FROM soci WHERE attivo = 1');
    verifica(substr_count($r['corpo'], '<tr>') === $aventi + 1 && str_contains(testo($r), "Aventi diritto $aventi") && str_contains(testo($r), 'servono ' . (int) ceil($aventi / 2) . ' fra presenti e deleghe'), 'foglio presenze: una riga per avente diritto e il numero legale già calcolato', $esito);
    $r = $admin->get("index.php?p=riunione-stampa&id=$assemblea&cosa=verbale");
    verifica(str_contains(testo($r), 'Verbale n. 1/') && str_contains(testo($r), 'Ordine del giorno') && str_contains($r['corpo'], 'class="delibera"') && str_contains(testo($r), '1 rappresentato per delega') && str_contains(testo($r), 'Il Segretario'), 'verbale: numero, ordine del giorno, delibere, firme', $esito);
    $r = $luca->get('index.php?p=organi-stampa');
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'data-gic="organo"') === 2 && str_contains(testo($r), 'Tesoriere Neri, Giulia'), 'organi in carica: un riquadro per organo, li stampa ogni socio', $esito);
    $r = $luca->get('index.php?p=delibere-stampa');
    verifica(substr_count($r['corpo'], 'data-gic="delibera"') === (int) $uno('SELECT COUNT(*) FROM delibere WHERE numero IS NOT NULL'), 'registro: tutte le delibere numerate', $esito);

    echo "\n[Libro soci e contabilità]\n";
    $r = $admin->get('index.php?p=soci-libro');
    verifica(substr_count($r['corpo'], '<tr>') === (int) $uno('SELECT COUNT(*) FROM soci') + 1 && strpos($r['corpo'], 'Ferri Marco') < strpos($r['corpo'], 'Bianchi Anna') && str_contains(testo($r), 'FRRMRC75D12H501L'), 'libro soci: tutti, attivi e cessati, per codice', $esito);
    verifica(str_contains(testo($r), 'Giovane 02/12/2022') && preg_match('/Rinaldi Franco .*04\/05\/1985 31\/12\/2012/', testo($r)) === 1 && !str_contains($r['corpo'], 'da-completare'), 'giorno di ammissione e di cessazione; niente da completare', $esito);
    $libro = static fn(): string => testo($admin->get('index.php?p=soci-libro'));
    $per = static fn(int $s): string => (string) $db->query("SELECT GROUP_CONCAT(CONCAT_WS('/', anno_inizio, COALESCE(data_inizio, '-'), COALESCE(anno_fine, '-'), COALESCE(data_fine, '-')) ORDER BY anno_inizio SEPARATOR ' ') FROM soci_periodi_attivita WHERE id_socio = $s")->fetchColumn();
    $salva = static function (int $s, array $d) use ($admin): string {
        $campi = modulo($admin->get("index.php?p=socio-modulo&id=$s"), 'cessato_il');
        $r = $admin->post("index.php?p=socio-modulo&id=$s", $d + $campi);
        return $r['stato'] === 302 ? '' : (errore($r) ?: 'stato ' . $r['stato']);
    };
    $e = $salva(3, ['anno_di_associazione' => '2015']);
    verifica($e === '' && $per(3) === '2015/-/-/-' && str_contains($libro(), 'Ordinario 2015') && str_contains($libro(), 'A 1 socio manca il giorno'), 'del giorno non si è sicuri: resta l\'anno, e il libro lo segnala', $esito, $e . ' ' . $per(3));
    $e = $salva(3, ['anno_di_associazione' => '20/11/2015']);
    verifica($e === '' && $per(3) === '2015/2015-11-20/-/-' && $uno('SELECT data_associazione FROM soci WHERE id_socio = 3') === '2015-11-20', 'scritto nella scheda, vale anche per il primo periodo', $esito, $e . ' ' . $per(3));
    $r = $admin->post('index.php?p=socio&id=3', ['azione' => 'periodo', 'id_periodo' => (string) $uno('SELECT id_periodo FROM soci_periodi_attivita WHERE id_socio = 3'), 'anno_inizio' => '21/11/2015', 'anno_fine' => '']);
    verifica($r['stato'] === 302 && $uno('SELECT data_associazione FROM soci WHERE id_socio = 3') === '2015-11-21', '...e al contrario, corretto nel periodo', $esito, errore($r));
    $domani = date('d/m/Y', strtotime('+1 day'));
    $e = [$salva(3, ['anno_di_associazione' => '31/02/2015']), $salva(3, ['anno_di_associazione' => $domani]), $salva(3, ['cessato_il' => '01/06/2020']), $salva(3, ['attivo' => '0', 'cessato_il' => '01/06/2014'])];
    verifica(str_contains($e[0], '12/03/2015') && str_contains($e[1], 'futuro') && str_contains($e[2], 'ancora attivo') && str_contains($e[3], 'non può precedere') && $per(3) === '2015/2015-11-21/-/-', 'giorno inesistente, futuro, cessazione di un attivo o prima dell\'ammissione: respinti', $esito, json_encode($e, JSON_UNESCAPED_UNICODE) . $per(3));
    $e = $salva(3, ['attivo' => '0', 'cessato_il' => '30/06/2020']);
    verifica($e === '' && $per(3) === '2015/2015-11-21/2020/2020-06-30' && str_contains($libro(), '21/11/2015 30/06/2020'), 'cessato con la sua data: è nel libro', $esito, $e . ' ' . $per(3));
    $e = $salva(3, ['cessato_il' => '01/07/2020']);
    verifica($e === '' && $per(3) === '2015/2015-11-21/2020/2020-07-01', 'la data di cessazione si corregge dalla scheda', $esito, $e . ' ' . $per(3));
    $e = $salva(3, ['attivo' => '1']);
    $oggi = date('Y-m-d');
    verifica($e === '' && $per(3) === "2015/2015-11-21/2020/2020-07-01 $Y/$oggi/-/-" && str_contains($libro(), '21/11/2015 – 01/07/2020 ' . date('d/m/Y') . ' –'), 'riammesso oggi: nel libro ci sono tutti e due i periodi', $esito, $e . ' ' . $per(3));
    $admin->get('index.php?p=socio&id=5');
    $r = $admin->post('index.php?p=socio&id=5', ['azione' => 'non-attivo']);
    verifica($r['stato'] === 302 && $per(5) === "2005/2005-01-28/$Y/$oggi", 'segnato non attivo senza altro: cessa oggi', $esito, $per(5));
    $e = $salva(5, ['attivo' => '1']);
    verifica($e === '' && $per(5) === '2005/2005-01-28/-/-', 'segnato per sbaglio e riattivato: tutto come prima', $esito, $e . ' ' . $per(5));
    $r = $admin->get('index.php?p=elenco-stampa&cosa=prima-nota');
    preg_match_all('/<td class="stretta">(\d\d)\/(\d\d)\/(\d{4})/', $r['corpo'], $m, PREG_SET_ORDER);
    $date = array_map(static fn(array $x): string => "$x[3]-$x[2]-$x[1]", $m);
    $ordinate = $date;
    sort($ordinate);
    $tot = number_format((float) $uno("SELECT SUM(importo) FROM contabilita_movimenti WHERE tipo = 'entrata' AND YEAR(data) = $Y"), 2, ',', '.');
    verifica(count($date) > 5 && $date === $ordinate && str_contains(testo($r), "Totale $tot"), 'prima nota: dal primo movimento all\'ultimo, col totale giusto', $esito, implode(' ', $date) . " / $tot");

    echo "\n[Chi stampa che cosa]\n";
    $stati = [];
    foreach (['soci-libro', "riunione-stampa&id=$prossima&cosa=presenze", 'elenco-stampa&cosa=quote', "socio-stampa&id=$anna_id"] as $f) {
        $stati[] = $luca->get("index.php?p=$f")['stato'];
    }
    verifica($stati === [403, 403, 403, 403] && $luca->get("index.php?p=socio-stampa&id=$luca_id")['stato'] === 200, 'un socio: niente libro soci, presenze, quote o schede altrui; la propria sì', $esito, json_encode($stati));
    verifica($giulia->get('index.php?p=elenco-stampa&cosa=quote')['stato'] === 200 && $giulia->get('index.php?p=soci-libro')['stato'] === 403, 'la tesoriera stampa le quote, non il libro soci', $esito);
    $r = $luca->get('index.php?p=elenco-stampa&cosa=soci');
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], '@example.org') && !str_contains($r['corpo'], 'Certificato'), 'l\'elenco soci di un socio: solo i nomi', $esito);
    $db->exec('UPDATE configurazione_gruppo SET pagina_soci_utenti = 0');
    verifica($luca->get('index.php?p=elenco-stampa&cosa=soci')['stato'] === 403, 'pagina Soci nascosta: nemmeno la stampa', $esito);
    $db->exec('UPDATE configurazione_gruppo SET pagina_soci_utenti = 1');
    $r = $luca->get('index.php?p=elenco-stampa&cosa=ricevute');
    $sue = (int) $uno("SELECT COUNT(*) FROM ricevute WHERE id_socio = $luca_id AND anno = $Y");
    verifica($r['stato'] === 200 && str_contains(testo($r), 'Le mie ricevute') && substr_count($r['corpo'], '<tr>') === $sue + 1, 'le ricevute di un socio: solo le sue', $esito);
    verifica($admin->get('index.php?p=elenco-stampa&cosa=boh')['stato'] === 404 && $admin->get('index.php?p=scheda-stampa&id=boh')['stato'] === 404 && $admin->get('index.php?p=socio-stampa&id=9999')['stato'] === 404, 'elenco o scheda inesistenti: 404', $esito);

    echo "\n[Certificato medico]\n";
    $cert = static fn(int $s) => $uno("SELECT certificato_scadenza FROM soci_riservati WHERE id_socio = $s");
    $r = $admin->get("index.php?p=socio-modulo&id=$luca_id");
    $campi = modulo($r, 'certificato_scadenza');
    $r = $admin->post("index.php?p=socio-modulo&id=$luca_id", $campi);
    verifica($r['stato'] === 302 && $cert($luca_id) === null, 'di serie è facoltativo: la scheda si salva senza', $esito, errore($r));
    verifica(!str_contains($admin->get('index.php?p=home')['corpo'], 'certificato=manca') && !str_contains($luca->get('index.php?p=home')['corpo'], 'mia-certificato'), '...e nessuno lo chiede', $esito);
    $r = $admin->post("index.php?p=socio-modulo&id=$luca_id", ['certificato_scadenza' => ($Y + 9) . '-01-01'] + $campi);
    verifica(str_contains(errore($r), 'controlla l\'anno'), 'un anno impossibile: respinto', $esito, errore($r));
    $fra = date('Y-m-d', strtotime('+200 days'));
    $r = $admin->post("index.php?p=socio-modulo&id=$luca_id", ['certificato_scadenza' => $fra] + $campi);
    verifica($r['stato'] === 302 && $cert($luca_id) === $fra && str_contains($luca->get("index.php?p=socio&id=$luca_id")['corpo'], date('d/m/Y', strtotime($fra))), 'l\'admin scrive la scadenza e il socio la vede', $esito, errore($r));
    $r = $luca->get("index.php?p=socio&id=$luca_id");
    $suoi = modulo($r, 'numero_telefono');
    $s = $luca->post("index.php?p=socio&id=$luca_id", ['certificato_scadenza' => date('Y-m-d', strtotime('+900 days')), 'numero_telefono' => '333 9999999'] + $suoi);
    verifica(!str_contains($r['corpo'], 'name="certificato_scadenza"') && $uno("SELECT numero_telefono FROM soci_riservati WHERE id_socio = $luca_id") === '333 9999999' && $cert($luca_id) === $fra, 'il socio cambia il telefono ma non il certificato, nemmeno forzando il modulo', $esito, errore($s));
    verifica(!str_contains(testo($anna->get("index.php?p=socio&id=$luca_id")), 'Certificato medico'), 'gli altri soci non lo vedono: è un dato sanitario', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'certificato_richiesto', 'acceso' => '1']);
    $senza = (int) $uno("SELECT COUNT(*) FROM soci s WHERE attivo = 1 AND NOT EXISTS (SELECT 1 FROM soci_riservati r WHERE r.id_socio = s.id_socio AND r.certificato_scadenza >= CURDATE())
                          AND NOT EXISTS (SELECT 1 FROM corsi_iscritti i WHERE i.id_socio = s.id_socio AND i.certificato_scadenza >= CURDATE())");
    $h = $admin->get('index.php?p=home');
    verifica((int) $uno('SELECT certificato_richiesto FROM configurazione_gruppo') === 1 && str_contains(testo($h), "$senza soci senza certificato medico valido"), 'acceso in Configurazione: la home conta chi manca', $esito);
    $r = $admin->get('index.php?p=soci&certificato=manca');
    verifica(substr_count($r['corpo'], 'data-gic="certificato"') === $senza && !str_contains($r['corpo'], '333 9999999'), 'il filtro «Manca o scaduto» trova proprio quelli', $esito);
    $csv = $admin->get('index.php?p=soci-csv&certificato=valido')['corpo'];
    verifica(str_contains($csv, 'Verdi;Luca') && !str_contains($csv, 'Bianchi;Anna') && str_contains($csv, date('d/m/Y', strtotime($fra))), 'e vale anche per il CSV', $esito, $csv);
    verifica(str_contains($anna->get('index.php?p=home')['corpo'], 'mia-certificato'), 'ogni socio vede sulla home il suo', $esito);
    $r = $admin->post("index.php?p=socio-modulo&id=$luca_id", ['certificato_scadenza' => ''] + $campi);
    verifica($r['stato'] === 302 && $cert($luca_id) === null, 'anche richiesto non blocca: si segnala soltanto', $esito, errore($r));
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    if (is_dir($cartella)) {
        elimina($cartella);
    }
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
