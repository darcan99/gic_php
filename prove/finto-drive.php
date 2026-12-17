<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/finto-drive.php
 *  Descrizione ..: Un Google Drive finto per prova-drive.php, da far girare
 *                  con il server di PHP: php -S 127.0.0.1:PORTA finto-drive.php
 *                  (variabile d'ambiente DRIVE_DIR = cartella dello stato).
 *                  Imita quel che usa GIC: token OAuth (codice, rinnovo,
 *                  revoca), about, creazione di cartelle, spostamenti e
 *                  cestino, caricamenti «resumable» a pezzi. Lo stato sta in
 *                  DRIVE_DIR/stato.json, i contenuti in DRIVE_DIR/contenuti/.
 *
 *                  Interruttori (file vuoti in DRIVE_DIR): «guasto» → 503
 *                  su tutto; «scaduto» → gli access token non valgono più
 *                  (401); «interrompi» → il secondo pezzo di un caricamento
 *                  risponde 503 e l'interruttore si spegne.
 *  Versione .....: 0.21.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.21.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */

$dir = (string) getenv('DRIVE_DIR');
if ($dir === '' || !is_dir($dir)) {
    http_response_code(500);
    exit('DRIVE_DIR mancante');
}
@mkdir("$dir/contenuti");
$lucchetto = fopen("$dir/lucchetto", 'c');
flock($lucchetto, LOCK_EX);
$s = is_file("$dir/stato.json") ? json_decode((string) file_get_contents("$dir/stato.json"), true) : null;
$s ??= ['file' => [], 'sessioni' => [], 'token' => [], 'contatore' => 0, 'rinnovi' => 0, 'revocati' => [], 'pezzi' => 0];

$metodo = $_SERVER['REQUEST_METHOD'];
$url = parse_url((string) $_SERVER['REQUEST_URI']);
$percorso = (string) ($url['path'] ?? '/');
parse_str((string) ($url['query'] ?? ''), $q);
$corpo = (string) file_get_contents('php://input');
$testa = array_change_key_case(function_exists('getallheaders') ? (getallheaders() ?: []) : [], CASE_LOWER);
$base = 'http://' . $_SERVER['HTTP_HOST'];

function rispondi(int $stato, mixed $json = null, array $intestazioni = []): never
{
    global $s, $dir, $lucchetto;
    file_put_contents("$dir/stato.json", json_encode($s, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    flock($lucchetto, LOCK_UN);
    foreach ($intestazioni as $h) {
        header($h);
    }
    // Dopo le intestazioni: header('Location') porterebbe la risposta a 302, Google risponde 200.
    http_response_code($stato);
    if ($json !== null) {
        header('Content-Type: application/json');
        echo json_encode($json);
    }
    exit;
}

function nuovoId(): string
{
    global $s;
    return 'f' . (++$s['contatore']);
}

function esiste(?string $id): bool
{
    global $s;
    return $id !== null && isset($s['file'][$id]) && !$s['file'][$id]['trashed'];
}

// ------------------------------------------------------------ OAuth
if ($percorso === '/token' && $metodo === 'POST') {
    parse_str($corpo, $p);
    if (($p['client_id'] ?? '') !== 'prova-123456.apps.googleusercontent.com' || ($p['client_secret'] ?? '') !== 'segreto-di-prova') {
        rispondi(401, ['error' => 'invalid_client', 'error_description' => 'The OAuth client was not found.']);
    }
    $nuovo = 'at-' . bin2hex(random_bytes(6));
    if (($p['grant_type'] ?? '') === 'authorization_code') {
        if (($p['code'] ?? '') === 'codice-senza-refresh') {
            $s['token'][] = $nuovo;
            rispondi(200, ['access_token' => $nuovo, 'expires_in' => 3599]);
        }
        if (($p['code'] ?? '') !== 'codice-buono') {
            rispondi(400, ['error' => 'invalid_grant', 'error_description' => 'Bad Request']);
        }
        $s['token'][] = $nuovo;
        rispondi(200, ['access_token' => $nuovo, 'expires_in' => 3599, 'refresh_token' => 'rt-gruppo', 'scope' => 'https://www.googleapis.com/auth/drive.file']);
    }
    if (($p['grant_type'] ?? '') === 'refresh_token' && ($p['refresh_token'] ?? '') === 'rt-gruppo' && !in_array('rt-gruppo', $s['revocati'], true)) {
        $s['token'][] = $nuovo;
        $s['rinnovi']++;
        rispondi(200, ['access_token' => $nuovo, 'expires_in' => 3599]);
    }
    rispondi(400, ['error' => 'invalid_grant', 'error_description' => 'Token has been expired or revoked.']);
}
if ($percorso === '/revoke' && $metodo === 'POST') {
    parse_str($corpo, $p);
    $s['revocati'][] = (string) ($p['token'] ?? '');
    rispondi(200, (object) []);
}

// ------------------------------------------------------------ Drive
if (is_file("$dir/guasto")) {
    rispondi(503, ['error' => ['code' => 503, 'message' => 'Service Unavailable']]);
}
$sessione = preg_match('~^/upload/sessione/([a-z0-9]+)$~', $percorso, $m) ? $m[1] : null;
if ($sessione === null) {
    $bearer = preg_match('/^Bearer (.+)$/', (string) ($testa['authorization'] ?? ''), $b) ? $b[1] : '';
    if (is_file("$dir/scaduto")) {
        $s['token'] = [];
        unlink("$dir/scaduto");
    }
    if (!in_array($bearer, $s['token'], true)) {
        rispondi(401, ['error' => ['code' => 401, 'message' => 'Request had invalid authentication credentials.']]);
    }
}
$json = json_decode($corpo, true);
$json = is_array($json) ? $json : [];

if ($percorso === '/drive/v3/about' && $metodo === 'GET') {
    rispondi(200, ['user' => ['emailAddress' => 'gruppo.grotte@gmail.com']]);
}

if ($percorso === '/drive/v3/files' && $metodo === 'POST') {
    $padre = $json['parents'][0] ?? null;
    if ($padre !== null && !esiste($padre)) {
        rispondi(404, ['error' => ['code' => 404, 'message' => "File not found: $padre."]]);
    }
    $id = nuovoId();
    $s['file'][$id] = ['name' => (string) ($json['name'] ?? 'Senza titolo'), 'parents' => $padre !== null ? [$padre] : ['root'],
                       'mimeType' => (string) ($json['mimeType'] ?? 'application/octet-stream'), 'trashed' => false, 'md5' => null, 'size' => 0];
    rispondi(200, ['id' => $id]);
}

if (preg_match('~^/drive/v3/files/([^/]+)$~', $percorso, $m) && $metodo === 'PATCH') {
    $id = rawurldecode($m[1]);
    if (!isset($s['file'][$id]) || (!empty($q['addParents']) && !esiste($q['addParents']))) {
        rispondi(404, ['error' => ['code' => 404, 'message' => "File not found: $id."]]);
    }
    if (isset($json['name'])) {
        $s['file'][$id]['name'] = (string) $json['name'];
    }
    if (isset($json['trashed'])) {
        $s['file'][$id]['trashed'] = (bool) $json['trashed'];
    }
    if (!empty($q['addParents'])) {
        $s['file'][$id]['parents'] = array_values(array_diff($s['file'][$id]['parents'], explode(',', (string) ($q['removeParents'] ?? ''))));
        $s['file'][$id]['parents'][] = $q['addParents'];
    }
    rispondi(200, ['id' => $id, 'trashed' => $s['file'][$id]['trashed']]);
}

if (preg_match('~^/drive/v3/files/([^/]+)$~', $percorso, $m) && $metodo === 'GET') {
    $id = rawurldecode($m[1]);
    if (!isset($s['file'][$id])) {
        rispondi(404, ['error' => ['code' => 404, 'message' => "File not found: $id."]]);
    }
    rispondi(200, ['id' => $id, 'trashed' => $s['file'][$id]['trashed']]);
}

if ($percorso === '/drive/v3/files' && $metodo === 'GET') {
    if (!preg_match("~^name = '((?:\\\\.|[^'])*)' and '([^']+)' in parents and trashed = false and mimeType (=|!=) '([^']+)'$~", (string) ($q['q'] ?? ''), $x)) {
        rispondi(400, ['error' => ['code' => 400, 'message' => 'Ricerca non prevista: ' . ($q['q'] ?? '')]]);
    }
    $nome = stripcslashes($x[1]);
    $trovati = [];
    foreach ($s['file'] as $id => $f) {
        if ($f['name'] === $nome && in_array($x[2], $f['parents'], true) && !$f['trashed'] && (($f['mimeType'] === $x[4]) === ($x[3] === '='))) {
            $trovati[] = ['id' => (string) $id, 'md5Checksum' => $f['md5'] ?? null];
        }
    }
    rispondi(200, ['files' => $trovati]);
}

// Inizio di un caricamento: file nuovo (POST) o contenuto nuovo di uno che c'è (PATCH).
if (preg_match('~^/upload/drive/v3/files(?:/([^/]+))?$~', $percorso, $m) && ($q['uploadType'] ?? '') === 'resumable') {
    $id = isset($m[1]) ? rawurldecode($m[1]) : null;
    if ($id !== null && !esiste($id)) {
        rispondi(404, ['error' => ['code' => 404, 'message' => "File not found: $id."]]);
    }
    $padre = $json['parents'][0] ?? null;
    if ($id === null && ($padre === null || !esiste($padre))) {
        rispondi(404, ['error' => ['code' => 404, 'message' => "File not found: $padre."]]);
    }
    $sid = bin2hex(random_bytes(8));
    $s['sessioni'][$sid] = ['id' => $id, 'meta' => $json, 'peso' => (int) ($testa['x-upload-content-length'] ?? 0), 'ricevuti' => 0];
    file_put_contents("$dir/contenuti/sessione-$sid", '');
    rispondi(200, null, ["Location: $base/upload/sessione/$sid"]);
}

if ($sessione !== null && $metodo === 'PUT') {
    if (!isset($s['sessioni'][$sessione])) {
        rispondi(404, ['error' => ['code' => 404, 'message' => 'Upload session not found.']]);
    }
    $ss = &$s['sessioni'][$sessione];
    $s['pezzi']++;
    if ($ss['ricevuti'] > 0 && is_file("$dir/interrompi")) {
        unlink("$dir/interrompi");
        rispondi(503, ['error' => ['code' => 503, 'message' => 'Backend Error']]);
    }
    $intervallo = (string) ($testa['content-range'] ?? '');
    if (preg_match('~^bytes \*/(\d+)$~', $intervallo, $r) && (int) $r[1] > 0) {
        // Domanda sullo stato della sessione.
        rispondi(308, null, $ss['ricevuti'] > 0 ? ['Range: bytes=0-' . ($ss['ricevuti'] - 1)] : []);
    }
    if (preg_match('~^bytes (\d+)-(\d+)/(\d+)$~', $intervallo, $r)) {
        if ((int) $r[1] !== $ss['ricevuti'] || (int) $r[2] - (int) $r[1] + 1 !== strlen($corpo)) {
            rispondi(400, ['error' => ['code' => 400, 'message' => "Content-Range $intervallo non torna con {$ss['ricevuti']} byte già ricevuti."]]);
        }
        file_put_contents("$dir/contenuti/sessione-$sessione", $corpo, FILE_APPEND);
        $ss['ricevuti'] += strlen($corpo);
    } elseif ($intervallo !== 'bytes */0') {
        rispondi(400, ['error' => ['code' => 400, 'message' => 'Content-Range mancante.']]);
    }
    if ($ss['ricevuti'] < $ss['peso']) {
        rispondi(308, null, ['Range: bytes=0-' . ($ss['ricevuti'] - 1)]);
    }
    $id = $ss['id'];
    if ($id === null) {
        $id = nuovoId();
        $s['file'][$id] = ['name' => (string) ($ss['meta']['name'] ?? 'Senza titolo'), 'parents' => [$ss['meta']['parents'][0]],
                           'mimeType' => (string) ($ss['meta']['mimeType'] ?? 'application/octet-stream'), 'trashed' => false];
    }
    rename("$dir/contenuti/sessione-$sessione", "$dir/contenuti/$id");
    $s['file'][$id]['md5'] = md5_file("$dir/contenuti/$id");
    $s['file'][$id]['size'] = $ss['ricevuti'];
    unset($ss, $s['sessioni'][$sessione]);
    rispondi(200, ['id' => $id]);
}

rispondi(404, ['error' => ['code' => 404, 'message' => "Non previsto dal Drive finto: $metodo $percorso"]]);
