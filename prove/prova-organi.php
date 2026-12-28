<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-organi.php
 *  Descrizione ..: Prova di organi sociali, cariche, assemblee e riunioni su
 *                  un'istanza nuova: regole delle cariche (R-ORG), presenze,
 *                  deleghe e numero legale, verbale, delibere, chiusura con
 *                  la numerazione (R-RIU), elezioni, visibilità per i soci,
 *                  copia di sicurezza e ripristino.
 *
 *                  Uso:
 *                    php prove/prova-organi.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.13.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-organi.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
}

function idDa(array $r): string
{
    return preg_match('/[?&]id=([^&#]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
}

function errore(array $r): string
{
    return preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $m) ? html_entity_decode($m[1], ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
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
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 1),
               (4, 'Sara', 'Neri', 2016, 1), (5, 'Paolo', 'Gialli', 2018, 1), (6, 'Elena', 'Blu', 2019, 1), (7, 'Ugo', 'Viola', 1990, 0)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $hash = password_hash('Anna-Prova-1', PASSWORD_DEFAULT);
    $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('u-anna', 'anna@prova.it', '$hash', 'utente', 2, 0)");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Anna-Prova-1']);
    $ruolo = static fn(int $organo, string $nome): int => (int) $uno("SELECT id_ruolo FROM organi_ruoli WHERE id_organo = $organo AND nome = '$nome'");
    $Y = (int) date('Y');

    echo "\n1. Organi, ruoli e regole\n";
    $r = $admin->get('index.php?p=organi');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="nessuno"'), 'organi: pagina senza cariche', $esito);
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains($r['corpo'], 'data-gic="organi-configura"'), 'Configurazione porta a organi, ruoli e regole', $esito);
    $r = $admin->get('index.php?p=organi-configura');
    verifica(substr_count($r['corpo'], 'data-organo=') === 3, 'tre organi iniziali', $esito);
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'organo', 'nome' => 'Revisore dei conti', 'posizione' => '4']);
    $revisore = (int) $uno("SELECT id_organo FROM organi WHERE nome = 'Revisore dei conti'");
    verifica($r['stato'] === 302 && $revisore > 0, 'nuovo organo', $esito);
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'ruolo', 'id_organo' => (string) $revisore, 'nome' => 'Revisore', 'unico' => '1']);
    verifica($r['stato'] === 302 && $ruolo($revisore, 'Revisore') > 0, 'nuovo ruolo', $esito);
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'ruolo', 'id_organo' => '1', 'nome' => 'Presidente']);
    verifica(str_contains(errore($r), 'ha già un ruolo'), 'R-ORG: due ruoli con lo stesso nome', $esito, errore($r));
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'regole', 'quorum_ordinaria_prima' => 'meta', 'quorum_ordinaria_seconda' => 'qualsiasi',
        'quorum_straordinaria_prima' => 'tre_quarti', 'quorum_straordinaria_seconda' => 'due_terzi', 'quorum_organi' => 'maggioranza', 'deleghe_massime' => '1']);
    verifica($r['stato'] === 302 && $uno('SELECT CONCAT(quorum_straordinaria_seconda, deleghe_massime) FROM organi_impostazioni') === 'due_terzi1', 'regole salvate', $esito);
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'regole', 'quorum_ordinaria_prima' => 'tutti', 'quorum_ordinaria_seconda' => 'qualsiasi',
        'quorum_straordinaria_prima' => 'tre_quarti', 'quorum_straordinaria_seconda' => 'due_terzi', 'quorum_organi' => 'maggioranza', 'deleghe_massime' => '1']);
    verifica(errore($r) !== '', 'regola inesistente respinta', $esito);
    $r = $anna->get('index.php?p=organi-configura');
    verifica($r['stato'] === 403, 'un socio non configura gli organi', $esito, (string) $r['stato']);

    echo "\n2. Cariche (R-ORG-1, R-ORG-2)\n";
    $pres = $ruolo(1, 'Presidente');
    $cons = $ruolo(1, 'Consigliere');
    $r = $admin->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $pres, 'id_socio' => '1', 'dal' => ($Y - 3) . '-04-01', 'al' => '']);
    verifica($r['stato'] === 302, 'Mario presidente', $esito, errore($r));
    $r = $admin->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $pres, 'id_socio' => '2', 'dal' => ($Y - 1) . '-01-01', 'al' => '']);
    verifica(str_contains(errore($r), "c'è già Rossi, Mario"), 'R-ORG-1: due presidenti insieme no', $esito, errore($r));
    $r = $admin->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $cons, 'id_socio' => '1', 'dal' => ($Y - 1) . '-01-01', 'al' => '']);
    verifica(str_contains(errore($r), 'già Presidente'), 'R-ORG-2: stesso socio, due cariche nello stesso organo no', $esito, errore($r));
    $r = $admin->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $ruolo(3, 'Proboviro'), 'id_socio' => '1', 'dal' => ($Y - 1) . '-01-01', 'al' => '']);
    verifica($r['stato'] === 302, '...in un altro organo sì', $esito, errore($r));
    $r = $admin->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $cons, 'id_socio' => '3', 'dal' => ($Y - 3) . '-04-01', 'al' => ($Y - 4) . '-01-01']);
    verifica(str_contains(errore($r), 'finire prima'), 'carica che finisce prima di cominciare', $esito, errore($r));
    foreach ([3, 4] as $s) {
        $admin->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $cons, 'id_socio' => (string) $s, 'dal' => ($Y - 3) . '-04-01', 'al' => '']);
    }
    verifica((int) $uno("SELECT COUNT(*) FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo WHERE r.id_organo = 1") === 3, 'direttivo di tre persone', $esito);
    $r = $anna->get('index.php?p=organi');
    verifica(str_contains($r['corpo'], 'data-gic="in-carica"') && str_contains(testo($r), 'Consiglio direttivo') && str_contains(testo($r), 'Rossi, Mario')
          && !str_contains($r['corpo'], 'carica-modulo'), 'un socio vede il direttivo in carica, senza modificarlo', $esito);
    $r = $anna->post('index.php?p=carica-modulo', ['id_ruolo' => (string) $cons, 'id_socio' => '2', 'dal' => "$Y-01-01"]);
    verifica($r['stato'] === 403, '...e non registra cariche', $esito, (string) $r['stato']);
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'elimina-ruolo', 'id_ruolo' => (string) $pres]);
    verifica(str_contains(errore($r), 'cariche registrate'), 'R-ORG-3: ruolo con cariche non si elimina', $esito, errore($r));
    $r = $admin->post('index.php?p=organi-configura', ['azione' => 'elimina-organo', 'id_organo' => (string) $revisore]);
    verifica($r['stato'] === 302 && !$uno("SELECT 1 FROM organi WHERE id_organo = $revisore"), 'organo senza cariche: si elimina, con i ruoli', $esito, errore($r));
    $r = $admin->get('index.php?p=socio&id=1');
    verifica(str_contains($r['corpo'], 'data-gic="cariche"') && str_contains(testo($r), 'Presidente — Consiglio direttivo'), 'scheda del socio: cariche', $esito);

    echo "\n3. Convocazione (R-RIU-1)\n";
    $conv = ['chi' => 'assemblea', 'prima_data' => date('Y-m-d', strtotime('-2 days')), 'prima_ora' => '18:00', 'seconda_data' => date('Y-m-d', strtotime('-1 day')),
             'seconda_ora' => '18:30', 'luogo' => 'Sede sociale', 'punti' => "1. Rendiconto $Y\nElezione del Consiglio direttivo\n\n"];
    $r = $admin->post('index.php?p=riunione-modulo', ['punti' => ''] + $conv);
    verifica(str_contains(errore($r), 'ordine del giorno'), 'senza ordine del giorno no', $esito, errore($r));
    $r = $admin->post('index.php?p=riunione-modulo', ['seconda_data' => date('Y-m-d', strtotime('-3 days'))] + $conv);
    verifica(str_contains(errore($r), 'dopo la prima'), 'seconda convocazione prima della prima no', $esito, errore($r));
    $r = $admin->post('index.php?p=riunione-modulo', $conv);
    $a1 = idDa($r);
    verifica($r['stato'] === 302 && $uno("SELECT GROUP_CONCAT(titolo ORDER BY posizione SEPARATOR '|') FROM riunioni_punti WHERE id_riunione = '$a1'") === "Rendiconto $Y|Elezione del Consiglio direttivo",
        'assemblea convocata, due punti (numerazione tolta)', $esito, errore($r));
    $r = $anna->get('index.php?p=riunioni');
    verifica(str_contains($r['corpo'], "data-riunione=\"$a1\"") && !str_contains($r['corpo'], 'riunione-modulo'), 'un socio vede l\'elenco, senza convocare', $esito);
    $r = $anna->get('index.php?p=riunione&id=' . rawurlencode($a1));
    verifica(str_contains($r['corpo'], 'data-gic="odg"') && !str_contains($r['corpo'], 'id="presenze"') && !str_contains($r['corpo'], 'Bozza del verbale'),
        '...e la convocazione, non le bozze', $esito);
    $r = $anna->get('index.php?p=riunione-stampa&id=' . rawurlencode($a1) . '&cosa=verbale');
    verifica($r['stato'] === 404, '...né la stampa della bozza', $esito, (string) $r['stato']);
    $r = $anna->get('index.php?p=riunione-stampa&id=' . rawurlencode($a1) . '&cosa=convocazione');
    verifica(str_contains(testo($r), 'in prima convocazione') && str_contains(testo($r), 'al più una delega') && str_contains(testo($r), 'Rendiconto'), 'avviso di convocazione stampabile', $esito);
    $r = $anna->post('index.php?p=riunione&id=' . rawurlencode($a1), ['azione' => 'annulla']);
    verifica($r['stato'] === 403 && $uno("SELECT stato FROM riunioni WHERE id_riunione = '$a1'") === 'convocata', 'un socio non annulla', $esito, (string) $r['stato']);
    $c2 = $conv;
    $c2['punti'] = "Rendiconto $Y\nVarie ed eventuali";
    $admin->post('index.php?p=riunione-modulo&id=' . rawurlencode($a1), $c2);
    $idRend = $uno("SELECT id_punto FROM riunioni_punti WHERE id_riunione = '$a1' AND posizione = 1");
    $admin->post('index.php?p=riunione-modulo&id=' . rawurlencode($a1), $conv);
    verifica($uno("SELECT id_punto FROM riunioni_punti WHERE id_riunione = '$a1' AND posizione = 1") === $idRend
          && $uno("SELECT GROUP_CONCAT(titolo ORDER BY posizione SEPARATOR '|') FROM riunioni_punti WHERE id_riunione = '$a1'") === "Rendiconto $Y|Elezione del Consiglio direttivo",
        'correggendo l\'ordine del giorno un punto con lo stesso titolo resta lo stesso', $esito);

    echo "\n4. Presenze, deleghe e numero legale (R-RIU-2)\n";
    $url = 'index.php?p=riunione&id=' . rawurlencode($a1);
    $r = $admin->get($url);
    verifica(substr_count($r['corpo'], 'name="modo[') === 6, 'aventi diritto: i 6 soci attivi', $esito, (string) substr_count($r['corpo'], 'name="modo['));
    $r = $admin->post($url, ['azione' => 'presenze', 'modo' => [1 => 'presente', 2 => 'delega'], 'delegato' => [2 => '3']]);
    verifica(str_contains(errore($r), 'socio presente'), 'delega a un assente no', $esito, errore($r));
    $r = $admin->post($url, ['azione' => 'presenze', 'modo' => [1 => 'presente', 2 => 'delega', 3 => 'delega'], 'delegato' => [2 => '1', 3 => '1']]);
    verifica(str_contains(errore($r), 'più di 1 deleghe'), 'troppe deleghe allo stesso socio', $esito, errore($r));
    $r = $admin->post($url, ['azione' => 'presenze', 'modo' => [1 => 'presente', 2 => 'delega', 7 => 'presente'], 'delegato' => [2 => '1']]);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM presenze WHERE id_riunione = '$a1'") === 2, 'presenze salvate; il socio non attivo è ignorato', $esito, errore($r));
    $r = $admin->get($url);
    verifica(preg_match('/data-quorum="prima".*?2 su 6, ne servono 3.*?non raggiunto/s', $r['corpo']) === 1
          && preg_match('/data-quorum="seconda".*?2 su 6, ne servono 1.*?numero legale raggiunto/s', $r['corpo']) === 1,
        'numero legale: in prima no (metà), in seconda sì (qualunque numero)', $esito);

    echo "\n5. Verbale e delibere (R-RIU-3, R-RIU-4)\n";
    $idEl = $uno("SELECT id_punto FROM riunioni_punti WHERE id_riunione = '$a1' AND posizione = 2");
    $verbale = ['azione' => 'verbale', 'tenuta_in' => 'prima', 'ora_inizio' => '18:40', 'ora_fine' => '20:00', 'presidente' => 'Rossi, Mario', 'segretario' => 'Verdi, Luca',
        'verbale' => [$idRend => 'Il tesoriere illustra il rendiconto.', $idEl => 'Si vota per il nuovo direttivo.'],
        'delibere' => [$idRend => [['testo' => 'Approva il rendiconto', 'favorevoli' => '2', 'contrari' => '0', 'astenuti' => '0', 'esito' => 'approvata']]]];
    $r = $admin->post($url, array_replace_recursive($verbale, ['delibere' => [$idRend => [['favorevoli' => '3']]]]));
    verifica(str_contains(errore($r), '3 voti, ma i votanti sono 2'), 'R-RIU-3: più voti che votanti', $esito, errore($r));
    $r = $admin->post($url, array_replace_recursive($verbale, ['delibere' => [$idRend => [['esito' => '']]]]));
    verifica(str_contains(errore($r), 'approvata o respinta'), 'delibera senza esito', $esito, errore($r));
    $r = $admin->post($url, $verbale);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM delibere WHERE id_riunione = '$a1' AND numero IS NULL") === 1, 'verbale in bozza, delibera senza numero', $esito, errore($r));
    $r = $admin->post($url, ['azione' => 'chiudi']);
    verifica(str_contains(errore($r), 'Numero legale non raggiunto: votanti 2 su 6'), 'R-RIU-4: in prima convocazione manca il numero legale', $esito, errore($r));
    $admin->post($url, ['tenuta_in' => 'seconda'] + $verbale);
    $admin->post($url, array_replace_recursive($verbale, ['tenuta_in' => 'seconda', 'verbale' => [$idEl => '']]));
    $r = $admin->post($url, ['azione' => 'chiudi']);
    verifica(str_contains(errore($r), 'il verbale del punto «Elezione del Consiglio direttivo»'), 'R-RIU-4: manca il verbale di un punto', $esito, errore($r));
    $admin->post($url, ['tenuta_in' => 'seconda'] + $verbale);

    echo "\n6. Elezione (R-ORG-4)\n";
    $r = $admin->post($url, ['azione' => 'elezione', 'id_organo' => '1', 'rinnovo' => '1',
        'eletti' => [$pres => ['2'], $ruolo(1, 'Segretario') => ['3'], $cons => ['1', '5']]]);
    $data = date('Y-m-d', strtotime('-2 days'));
    $ieri = date('Y-m-d', strtotime('-3 days'));
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM cariche WHERE id_riunione = '$a1' AND dal = '$data' AND al IS NULL") === 4
          && (int) $uno("SELECT COUNT(*) FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo WHERE r.id_organo = 1 AND c.id_riunione IS NULL AND c.al = '$ieri'") === 3,
        'quattro eletti dal giorno della riunione; le tre cariche uscenti chiuse il giorno prima', $esito, errore($r));
    verifica((int) $uno("SELECT COUNT(*) FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo WHERE r.id_organo = 3 AND c.al IS NULL") === 1, '...gli altri organi non si toccano', $esito);
    $r = $admin->post($url, ['azione' => 'elezione', 'id_organo' => '1', 'eletti' => [$pres => ['4']]]);
    verifica(str_contains(errore($r), "c'è già Bianchi, Anna") && (int) $uno("SELECT COUNT(*) FROM cariche WHERE id_riunione = '$a1'") === 4,
        'senza rinnovo un secondo presidente no, e non cambia niente', $esito, errore($r));
    $r = $anna->get('index.php?p=organi');
    verifica(preg_match('/Presidente\s*<\/span>\s*Bianchi, Anna/', $r['corpo']) === 1, 'il direttivo in carica è quello nuovo', $esito);

    echo "\n7. Chiusura e numerazione (R-RIU-5)\n";
    $r = $admin->post($url, ['azione' => 'chiudi']);
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(stato, numero, '/', anno, '|', aventi_diritto) FROM riunioni WHERE id_riunione = '$a1'") === "svolta1/$Y|6"
          && $uno("SELECT CONCAT(numero, '/', anno) FROM delibere WHERE id_riunione = '$a1'") === "1/$Y", 'chiuso: verbale n. 1, delibera n. 1, aventi diritto fissati', $esito, errore($r));
    $r = $admin->post($url, $verbale);
    verifica(str_contains(errore($r), 'Il verbale è chiuso'), 'verbale chiuso: non si modifica', $esito, errore($r));
    $r = $admin->post($url, ['azione' => 'elimina']);
    verifica(str_contains(errore($r), 'non si elimina'), '...né si elimina', $esito, errore($r));
    $r = $anna->get($url);
    verifica(str_contains($r['corpo'], 'data-gic="verbale-chiuso"') && str_contains(testo($r), 'Delibera n. 1/' . $Y) && str_contains(testo($r), 'Bianchi, Anna — per delega a Rossi, Mario'),
        'un socio legge il verbale chiuso con presenze e deleghe', $esito);
    $r = $anna->get('index.php?p=riunione-stampa&id=' . rawurlencode($a1) . '&cosa=verbale');
    verifica(str_contains(testo($r), 'Verbale n. 1/' . $Y) && str_contains(testo($r), 'in seconda convocazione') && str_contains(testo($r), 'validamente costituita'), '...e lo stampa', $esito);
    $r = $anna->get('index.php?p=delibere');
    verifica(str_contains($r['corpo'], 'data-gic="delibere"') && str_contains(testo($r), 'Approva il rendiconto'), 'registro delle delibere', $esito);
    // Una seconda assemblea più vecchia: si chiuderebbe dopo una più recente.
    $vecchia = $admin->post('index.php?p=riunione-modulo', ['prima_data' => date('Y-m-d', strtotime('-10 days')), 'seconda_data' => '', 'seconda_ora' => '', 'punti' => 'Varie'] + $conv);
    $a0 = idDa($vecchia);
    $u0 = 'index.php?p=riunione&id=' . rawurlencode($a0);
    $p0 = $uno("SELECT id_punto FROM riunioni_punti WHERE id_riunione = '$a0'");
    $admin->post($u0, ['azione' => 'presenze', 'modo' => [1 => 'presente', 2 => 'presente', 3 => 'presente', 4 => 'presente']]);
    $admin->post($u0, ['azione' => 'verbale', 'tenuta_in' => 'prima', 'presidente' => 'Rossi, Mario', 'segretario' => 'Verdi, Luca', 'verbale' => [$p0 => 'Niente da segnalare.'],
        'delibere' => [$p0 => [['testo' => 'Delibera vecchia', 'esito' => 'respinta']]]]);
    $r = $admin->post($u0, ['azione' => 'chiudi']);
    verifica(str_contains(errore($r), "nell'ordine delle date"), 'i verbali si chiudono nell\'ordine delle date', $esito, errore($r));
    $r = $admin->post($url, ['azione' => 'riapri']);
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(stato, COALESCE(numero, '-')) FROM riunioni WHERE id_riunione = '$a1'") === 'convocata-'
          && $uno("SELECT COALESCE(numero, '-') FROM delibere WHERE id_riunione = '$a1'") === '-', 'riaperto: numeri tolti', $esito, errore($r));
    $r = $admin->post($u0, ['azione' => 'chiudi']);
    $r2 = $admin->post($url, ['azione' => 'chiudi']);
    verifica($r['stato'] === 302 && $r2['stato'] === 302
          && $uno("SELECT GROUP_CONCAT(numero ORDER BY prima_convocazione) FROM riunioni WHERE libro = 'A'") === '1,2'
          && $uno("SELECT GROUP_CONCAT(d.numero ORDER BY r.prima_convocazione) FROM delibere d JOIN riunioni r ON r.id_riunione = d.id_riunione") === '1,2',
        'chiusi nell\'ordine: verbali 1 e 2, delibere 1 e 2, senza buchi', $esito, errore($r) . errore($r2));
    $r = $admin->post($u0, ['azione' => 'riapri']);
    verifica(str_contains(errore($r), "si riapre solo l'ultimo"), 'si riapre solo l\'ultimo verbale', $esito, errore($r));
    $r = $admin->get('index.php?p=riunione-stampa&libro=A&anno=' . $Y);
    verifica(substr_count($r['corpo'], 'data-gic="verbale"') === 2 && strpos($r['corpo'], 'Verbale n. 1/') < strpos($r['corpo'], 'Verbale n. 2/'), 'libro dei verbali dell\'anno', $esito);

    echo "\n8. Riunione del direttivo\n";
    $r = $admin->post('index.php?p=riunione-modulo', ['chi' => 'O1', 'straordinaria' => '1', 'prima_data' => date('Y-m-d', strtotime('-1 day')), 'prima_ora' => '21:00',
        'seconda_data' => '', 'seconda_ora' => '', 'luogo' => 'Online', 'collegamento' => 'https://meet.example.org/gic', 'punti' => 'Calendario uscite']);
    $o1 = idDa($r);
    $uo = 'index.php?p=riunione&id=' . rawurlencode($o1);
    verifica($uno("SELECT CONCAT(tipo, straordinaria, libro) FROM riunioni WHERE id_riunione = '$o1'") === 'organo0O1', 'riunione del direttivo: mai straordinaria, libro O1', $esito, errore($r));
    $r = $admin->get($uo);
    verifica(substr_count($r['corpo'], 'name="modo[') === 4 && !str_contains($r['corpo'], 'name="delegato['), 'aventi diritto: i 4 componenti in carica; niente deleghe', $esito);
    $r = $admin->post($uo, ['azione' => 'presenze', 'modo' => [1 => 'presente', 2 => 'delega'], 'delegato' => [2 => '1']]);
    verifica(str_contains(errore($r), 'non si vota per delega'), 'delega in un organo no', $esito, errore($r));
    $r = $admin->post($uo, ['azione' => 'presenze', 'modo' => [1 => 'presente', 2 => 'presente', 3 => 'presente', 4 => 'presente']]);
    verifica(str_contains(errore($r), '') && (int) $uno("SELECT COUNT(*) FROM presenze WHERE id_riunione = '$o1'") === 3, 'chi non è nel direttivo non entra fra i presenti', $esito, errore($r));
    $po = $uno("SELECT id_punto FROM riunioni_punti WHERE id_riunione = '$o1'");
    $admin->post($uo, ['azione' => 'verbale', 'tenuta_in' => 'prima', 'presidente' => 'Bianchi, Anna', 'segretario' => 'Verdi, Luca', 'verbale' => [$po => 'Approvato il calendario.'],
        'delibere' => [$po => [['testo' => 'Calendario approvato', 'favorevoli' => '3', 'esito' => 'approvata']]]]);
    $r = $admin->post($uo, ['azione' => 'chiudi']);
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(numero, '/', anno) FROM riunioni WHERE id_riunione = '$o1'") === "1/$Y"
          && $uno("SELECT CONCAT(libro, numero) FROM delibere WHERE id_riunione = '$o1'") === 'O11', 'numerazione propria del libro del direttivo', $esito, errore($r));

    echo "\n9. Soci, annullamento, eliminazione\n";
    $admin->get('index.php?p=socio&id=5');
    $r = $admin->post('index.php?p=socio&id=5', ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'cariche sociali o presenze') && $uno('SELECT 1 FROM soci WHERE id_socio = 5'), 'un socio con cariche non si elimina', $esito, mb_substr(testo($r), 0, 200));
    $r = $admin->post('index.php?p=riunione-modulo', ['prima_data' => date('Y-m-d', strtotime('+20 days')), 'seconda_data' => '', 'seconda_ora' => ''] + $conv);
    $fut = idDa($r);
    $uf = 'index.php?p=riunione&id=' . rawurlencode($fut);
    $r = $anna->get('index.php?p=riunioni');
    verifica(str_contains($r['corpo'], 'data-gic="prossime"'), 'la prossima assemblea è in evidenza', $esito);
    $r = $admin->post($uf, ['azione' => 'chiudi']);
    verifica(str_contains(errore($r), 'non è ancora cominciata'), 'una riunione futura non si chiude', $esito, errore($r));
    $admin->post($uf, ['azione' => 'annulla']);
    $r = $admin->post($uf, ['azione' => 'presenze', 'modo' => [1 => 'presente']]);
    verifica($uno("SELECT stato FROM riunioni WHERE id_riunione = '$fut'") === 'annullata' && str_contains(errore($r), 'annullata'), 'annullata: niente presenze', $esito, errore($r));
    $r = $admin->post($uf, ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && !$uno("SELECT 1 FROM riunioni WHERE id_riunione = '$fut'"), 'una riunione non verbalizzata si elimina', $esito);

    echo "\n10. Copia di sicurezza\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copia = $admin->get($r['location'])['corpo'];
    $prima = $uno("SELECT CONCAT((SELECT COUNT(*) FROM cariche), '|', (SELECT COUNT(*) FROM riunioni), '|', (SELECT COUNT(*) FROM delibere), '|', (SELECT COUNT(*) FROM presenze), '|', (SELECT deleghe_massime FROM organi_impostazioni))");
    $db->exec("DELETE FROM riunioni WHERE id_riunione = '$o1'");
    $db->exec("UPDATE organi_impostazioni SET deleghe_massime = 5");
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $copia, 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    $dopo = $uno("SELECT CONCAT((SELECT COUNT(*) FROM cariche), '|', (SELECT COUNT(*) FROM riunioni), '|', (SELECT COUNT(*) FROM delibere), '|', (SELECT COUNT(*) FROM presenze), '|', (SELECT deleghe_massime FROM organi_impostazioni))");
    verifica(str_contains(testo($r), 'Importazione completata') && $dopo === $prima && (int) $uno('SELECT COUNT(*) FROM cariche WHERE id_socio IS NULL') === 0,
        "ripristino: cariche, riunioni, delibere, presenze e regole tornano com'erano ($prima)", $esito, "$dopo " . mb_substr(testo($r), 0, 200));
    // Un file senza organi: le cariche restano, ma perdono il legame ai soci sostituiti.
    $dati = json_decode($copia, true);
    foreach (['organi_impostazioni', 'organi', 'organi_ruoli', 'riunioni', 'riunioni_punti', 'delibere', 'presenze', 'cariche'] as $t) {
        unset($dati['tabelle'][$t]);
    }
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', json_encode($dati), 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $r = $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    verifica(str_contains(testo($r), 'non contiene organi sociali e riunioni'), 'anteprima: avviso del file senza organi', $esito);
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'cariche o presenze alle riunioni erano legate a un socio') && (int) $uno('SELECT COUNT(*) FROM cariche') === (int) explode('|', $prima)[0],
        '...le cariche restano, e si dice che il legame ai soci è perso', $esito, mb_substr(testo($r), 0, 300));
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
