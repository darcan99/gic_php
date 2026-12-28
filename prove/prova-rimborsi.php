<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-rimborsi.php
 *  Descrizione ..: Prova via HTTP dei rimborsi spese: nota presentata dal
 *                  socio e approvata dall'admin, nota inserita dall'admin,
 *                  respinta e ripresentata, rimborso con uscite per voce e
 *                  carico in magazzino, protezioni (R-RIMB), annullamento,
 *                  stampa, accessi; anno e spesa d'acquisto degli articoli.
 *
 *                  Uso:
 *                    php prove/prova-rimborsi.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.30.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Spese autocertificate (R-RIMB-7).
 *  0.13.0 2026-12-17  D.Candela  37 tabelle.
 *  0.14.0 2026-12-17  D.Candela  39 tabelle.
 *  0.15.0 2026-12-17  D.Candela  41 tabelle.
 *  0.16.0 2026-12-17  D.Candela  Il socio vede nel menu anche la Contabilità, in lettura.
 *  0.19.0 2026-12-17  D.Candela  43 tabelle.
 *  0.20.0 2026-12-17  D.Candela  52 tabelle.
 *  0.21.0 2026-12-17  D.Candela  56 tabelle.
 *  0.28.0 2026-12-23  D.Candela  60 tabelle.
 *  0.30.0 2026-12-23  D.Candela  Approva e rimborsa (R-RIMB-8).
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-rimborsi.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function idDa(array $r): string
{
    return preg_match('/[?&]id=([^&#]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
}

/** Un socio con la sua utenza, già entrato. */
function entra(string $base, string $email, string $password): Browser
{
    $b = new Browser($base);
    $b->get('index.php?p=login');
    $b->post('index.php?p=login', ['email' => $email, 'password' => $password]);
    return $b;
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
    $oggi = date('Y-m-d');
    $ieri = date('Y-m-d', strtotime('-1 day'));
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 1');
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $hash = static fn(string $p): string => password_hash($p, PASSWORD_DEFAULT);
    $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES
               ('u-anna', 'anna@prova.it', '{$hash('Anna-Prova-1')}', 'utente', 2, 0),
               ('u-luca', 'luca@prova.it', '{$hash('Luca-Prova-1')}', 'utente', 3, 0),
               ('u-solo', 'solo@prova.it', '{$hash('Solo-Prova-1')}', 'utente', NULL, 0)");
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione, lunghezza_corda) VALUES ('CRD-50', 'CRDSTT', 'Beal', 'Spelenium', 2026, 50)");
    $db->exec("UPDATE contabilita_conti SET saldo_iniziale = 100, data_saldo_iniziale = '" . date('Y') . "-01-01' WHERE id_conto = 1");
    $db->exec("UPDATE contabilita_conti SET saldo_iniziale = 1000, data_saldo_iniziale = '" . date('Y') . "-01-01' WHERE id_conto = 2");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $anna = entra($base, 'anna@prova.it', 'Anna-Prova-1');
    $luca = entra($base, 'luca@prova.it', 'Luca-Prova-1');
    $solo = entra($base, 'solo@prova.it', 'Solo-Prova-1');
    $riga = static fn(string $d, string $imp, array $altro = []): array => ['data_spesa' => $d, 'descrizione' => $altro['descrizione'] ?? 'Spesa', 'importo' => $imp] + $altro;

    echo "\n1. Il socio presenta una nota\n";
    verifica((int) $uno("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$sigla'") === 60, 'schema: 60 tabelle', $esito);
    $r = $anna->get('index.php?p=rimborsi');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'href="index.php?p=rimborsi"') && str_contains($r['corpo'], 'p=contabilita"'), 'il socio vede «Rimborsi» e «Contabilità» nel menu', $esito);
    $r = $solo->get('index.php?p=rimborsi');
    verifica(str_contains(testo($r), 'dev\'essere collegata a un socio') && !str_contains($r['corpo'], 'href="index.php?p=rimborsi"'), 'utenza senza socio: niente voce, la pagina spiega perché', $esito);
    $r = $anna->get('index.php?p=rimborso-modulo');
    verifica(!str_contains($r['corpo'], 'name="id_socio"') && !str_contains($r['corpo'], '[voce]') && str_contains($r['corpo'], 'value="CRD-50"'), 'il socio non sceglie né il socio né la voce; vede gli articoli', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'descrizione' => 'Corso', 'righe' => [['data_spesa' => '', 'descrizione' => '', 'importo' => '']]]);
    verifica(str_contains(testo($r), 'Inserisci almeno una spesa'), 'nota senza spese: rifiutata', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($ieri, '120,00', ['descrizione' => 'Corda 50 m', 'codice_articolo' => 'CRD-50', 'pezzi' => ''])]]);
    verifica(str_contains(testo($r), 'Spesa 1: indica quanti pezzi') && str_contains($r['corpo'], 'value="Corda 50 m"'), 'articolo senza pezzi: rifiutato, le righe restano', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga(date('Y-m-d', strtotime('+1 day')), '5')]]);
    verifica(str_contains(testo($r), 'Spesa 1: la data non può essere futura.'), 'spesa futura: rifiutata', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'descrizione' => 'Materiale per il corso', 'id_socio' => '3', 'dopo' => 'scheda', 'righe' => [
        $riga($ieri, '120,00', ['descrizione' => 'Corda 50 m', 'documento' => 'Scontr. 45', 'codice_articolo' => 'CRD-50', 'pezzi' => '1', 'voce' => 'U-I1']),
        $riga($ieri, '18,50', ['descrizione' => 'Nastro', 'documento' => 'Scontr. 45']), ['data_spesa' => '', 'descrizione' => '', 'importo' => '']]]);
    $n1 = idDa($r);
    verifica(str_contains($r['location'], 'p=rimborso&id=')
          && $uno("SELECT CONCAT(stato, '|', id_socio, '|', nome_socio) FROM note_spese WHERE id_nota = '$n1'") === 'presentata|2|Bianchi, Anna', 'nota presentata, del socio dell\'utenza (non di quello scritto nel modulo)', $esito);
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(voce, ':', importo) ORDER BY posizione) FROM note_spese_righe WHERE id_nota = '$n1'") === 'U-A1:120.00,U-A1:18.50', '...la voce la decide l\'admin: per ora A1', $esito);
    $r = $anna->get("index.php?p=rimborso&id=$n1");
    verifica(str_contains(testo($r), 'Da approvare') && str_contains($r['corpo'], 'data-gic="totale">€ 138,50') && !str_contains($r['corpo'], 'value="approva"'), 'il socio vede la sua nota, senza «Approva»', $esito);
    verifica($luca->get("index.php?p=rimborso&id=$n1")['stato'] === 404 && $luca->get("index.php?p=rimborso-stampa&id=$n1")['stato'] === 404, 'un altro socio non la vede', $esito);
    $r = $luca->post("index.php?p=rimborso&id=$n1", ['azione' => 'elimina']);
    verifica($r['stato'] === 404 && (int) $uno("SELECT COUNT(*) FROM note_spese WHERE id_nota = '$n1'") === 1, '...e non la elimina', $esito);
    $r = $anna->post("index.php?p=rimborso&id=$n1", ['azione' => 'approva']);
    verifica($r['stato'] === 403 && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'presentata', 'il socio non può approvarsi la nota', $esito, (string) $r['stato']);

    echo "\n2. L'admin respinge, il socio corregge\n";
    $r = $admin->get('index.php?p=rimborsi');
    verifica(preg_match('/data-gic="debiti">.*Bianchi, Anna.*€ 0,00.*€ 138,50/s', $r['corpo']) === 1, 'l\'admin vede quanto c\'è da approvare per socio', $esito);
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'respingi', 'motivo' => '']);
    verifica(str_contains(testo($r), 'Scrivi il motivo'), 'respingere senza motivo: rifiutato', $esito);
    $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'respingi', 'motivo' => 'Manca lo scontrino del nastro']);
    $r = $anna->get("index.php?p=rimborso&id=$n1");
    verifica(str_contains(testo($r), 'Respinta: Manca lo scontrino del nastro') && str_contains($r['corpo'], 'p=rimborso-modulo&amp;id='), 'il socio vede il motivo e può correggere', $esito);
    $r = $anna->get("index.php?p=rimborso-modulo&id=$n1");
    verifica(str_contains($r['corpo'], 'value="Nastro"') && str_contains($r['corpo'], 'name="righe[1][togli]"'), 'il modulo ripropone le spese, con «togli»', $esito);
    $r = $anna->post("index.php?p=rimborso-modulo&id=$n1", ['data' => $oggi, 'descrizione' => 'Materiale per il corso', 'dopo' => 'altro', 'righe' => [
        $riga($ieri, '120,00', ['descrizione' => 'Corda 50 m', 'documento' => 'Scontr. 45', 'codice_articolo' => 'CRD-50', 'pezzi' => '1']),
        $riga($ieri, '18,50', ['descrizione' => 'Nastro', 'togli' => '1']),
        $riga($oggi, '9,90', ['descrizione' => 'Nastro', 'documento' => 'Scontr. 46'])]]);
    verifica($r['location'] === "index.php?p=rimborso-modulo&id=$n1#spese" && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'presentata'
          && $uno("SELECT GROUP_CONCAT(importo ORDER BY posizione) FROM note_spese_righe WHERE id_nota = '$n1'") === '120.00,9.90', 'corretta (riga tolta, aggiunta) e ripresentata; «Salva e aggiungi» riapre il modulo', $esito, $r['location']);

    echo "\n3. Approvazione e rimborso\n";
    $admin->get("index.php?p=rimborso-modulo&id=$n1");
    $admin->post("index.php?p=rimborso-modulo&id=$n1", ['id_socio' => '2', 'data' => $oggi, 'descrizione' => 'Materiale per il corso', 'righe' => [
        $riga($ieri, '120,00', ['descrizione' => 'Corda 50 m', 'documento' => 'Scontr. 45', 'codice_articolo' => 'CRD-50', 'pezzi' => '1', 'voce' => 'U-I1']),
        $riga($oggi, '9,90', ['descrizione' => 'Nastro', 'documento' => 'Scontr. 46', 'voce' => 'U-A1'])]]);
    verifica($uno("SELECT GROUP_CONCAT(voce ORDER BY posizione) FROM note_spese_righe WHERE id_nota = '$n1'") === 'U-I1,U-A1' && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'presentata',
        'l\'admin sceglie le voci; la nota resta da approvare', $esito);
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'rimborsa', 'data' => $oggi, 'id_conto' => '1', 'metodo' => 'contanti']);
    verifica(str_contains(testo($r), 'Si rimborsa solo una nota approvata.'), 'non si rimborsa una nota da approvare', $esito);
    $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'approva']);
    verifica($uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'approvata' && $uno("SELECT approvata_da FROM note_spese WHERE id_nota = '$n1'") !== null, 'approvata', $esito);
    $r = $anna->get("index.php?p=rimborso-modulo&id=$n1");
    verifica($r['stato'] === 302, 'approvata, il socio non la modifica più', $esito, (string) $r['stato']);
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'rimborsa', 'data' => $oggi, 'id_conto' => '1', 'metodo' => 'contanti']);
    verifica(str_contains(testo($r), 'andrebbe sotto zero') && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti') === 0 && (int) $uno('SELECT COUNT(*) FROM carico_scarico_magazzino') === 0,
        'in cassa ci sono 100 €: rifiutato, e niente è stato scritto', $esito);
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'rimborsa', 'data' => date('Y-m-d', strtotime('-2 days')), 'id_conto' => '2', 'metodo' => 'bonifico']);
    verifica(str_contains(testo($r), 'non può essere precedente alla spesa'), 'rimborso prima della spesa: rifiutato', $esito);
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'rimborsa', 'data' => $oggi, 'id_conto' => '2', 'metodo' => 'bonifico']);
    verifica($r['stato'] === 302 && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'rimborsata', 'rimborsata dalla banca', $esito);
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(voce, ':', importo, ':', id_socio) ORDER BY voce) FROM contabilita_movimenti") === 'U-A1:9.90:2,U-I1:120.00:2', 'un\'uscita per voce, legata al socio', $esito);
    verifica($uno("SELECT CONCAT(codice_articolo, ':', pezzi_nuovi, ':', data_carico) FROM carico_scarico_magazzino") === "CRD-50:1:$oggi"
          && $uno("SELECT id_carico FROM note_spese_righe WHERE id_nota = '$n1' AND posizione = 0") === $uno('SELECT id_carico_scarico_materiale FROM carico_scarico_magazzino'),
        'la corda è caricata in magazzino, collegata alla spesa', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CRD-50');
    verifica(str_contains($r['corpo'], 'data-gic="acquisti"') && str_contains(testo($r), 'Bianchi, Anna') && str_contains(testo($r), '€ 120,00'), 'la scheda dell\'articolo dice da quale nota viene e quanto è costato', $esito);
    verifica(!str_contains($anna->get('index.php?p=articolo&codice=CRD-50')['corpo'], 'data-gic="acquisti"'), '...solo all\'admin', $esito);
    $movCorda = $uno("SELECT id_movimento FROM contabilita_movimenti WHERE voce = 'U-I1'");
    verifica($uno("SELECT CONCAT(anno_acquisto, '|', id_movimento_acquisto) FROM materiale WHERE codice_articolo = 'CRD-50'") === date('Y', strtotime($ieri)) . "|$movCorda",
        'il rimborso dà all\'articolo anno e spesa d\'acquisto', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CRD-50');
    verifica(str_contains($r['corpo'], 'data-gic="spesa-acquisto"') && str_contains($r['corpo'], '€ 120,00</a>'), 'la scheda mostra la spesa d\'acquisto, col collegamento', $esito);
    $r = $anna->get('index.php?p=articolo&codice=CRD-50');
    verifica(str_contains($r['corpo'], 'data-gic="anno-acquisto">' . date('Y', strtotime($ieri))) && !str_contains($r['corpo'], 'data-gic="spesa-acquisto"'), '...il socio vede l\'anno, non la spesa', $esito);
    verifica(str_contains($admin->get("index.php?p=contabilita-movimento&id=$movCorda")['corpo'], 'data-gic="articoli-acquistati"'), 'dall\'uscita si vedono gli articoli che ha pagato', $esito);

    echo "\n3b. Anno e spesa d'acquisto a mano\n";
    $db->exec("INSERT INTO contabilita_movimenti (id_movimento, data, tipo, voce, importo, id_conto, descrizione, creato_il, modificato_il)
               VALUES ('mov-casco', '" . date('Y') . "-02-01', 'uscita', 'U-A1', 60, 2, 'Casco Petzl', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
                      ('mov-entr', '" . date('Y') . "-02-01', 'entrata', 'E-A1', 10, 2, 'Quota', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
    $r = $admin->get('index.php?p=articolo-modulo');
    verifica(str_contains($r['corpo'], 'name="anno_acquisto"') && str_contains($r['corpo'], 'value="mov-casco"') && !str_contains($r['corpo'], 'value="mov-entr"'), 'il modulo propone le uscite (non le entrate)', $esito);
    $casco = ['codice_tipologia' => 'DPICSC', 'marca' => 'Petzl', 'anno_fabbricazione' => '2024', 'codice_articolo' => 'CASCO-1'];
    $r = $admin->post('index.php?p=articolo-modulo', $casco + ['anno_acquisto' => '2023']);
    verifica(str_contains(testo($r), 'va da quello di fabbricazione'), 'acquistato prima di essere fabbricato: rifiutato', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', $casco + ['anno_acquisto' => '2025', 'id_movimento_acquisto' => 'mov-entr']);
    verifica(str_contains(testo($r), 'non è un\'uscita'), 'un\'entrata come spesa: rifiutata', $esito);
    $admin->post('index.php?p=articolo-modulo', $casco + ['anno_acquisto' => '2025', 'id_movimento_acquisto' => 'mov-casco']);
    verifica($uno("SELECT CONCAT(anno_acquisto, '|', id_movimento_acquisto) FROM materiale WHERE codice_articolo = 'CASCO-1'") === '2025|mov-casco', 'articolo con anno e spesa d\'acquisto', $esito);
    $db->exec("INSERT INTO magazzinieri (id_socio, attivo) VALUES (3, 1)");
    $mag = entra($base, 'luca@prova.it', 'Luca-Prova-1');
    $r = $mag->get('index.php?p=articolo-modulo&codice=CASCO-1');
    if ($r['stato'] === 200) {
        verifica(!str_contains($r['corpo'], 'name="id_movimento_acquisto"'), 'chi gestisce il magazzino senza essere admin non vede le spese', $esito);
        $mag->post('index.php?p=articolo-modulo&codice=CASCO-1', ['codice_tipologia' => 'DPICSC', 'marca' => 'Petzl', 'anno_fabbricazione' => '2024', 'anno_acquisto' => '2024']);
        verifica($uno("SELECT CONCAT(anno_acquisto, '|', id_movimento_acquisto) FROM materiale WHERE codice_articolo = 'CASCO-1'") === '2024|mov-casco', '...cambia l\'anno, la spesa resta', $esito);
    } else {
        verifica(false, 'il magazziniere apre il modulo articolo', $esito, (string) $r['stato']);
    }
    $db->exec("DELETE FROM magazzinieri WHERE id_socio = 3");
    $db->exec("DELETE FROM contabilita_movimenti WHERE id_movimento = 'mov-entr'");

    echo "\n4. Protezioni (R-RIMB-6)\n";
    $mov = $uno("SELECT id_movimento FROM contabilita_movimenti WHERE voce = 'U-I1'");
    $r = $admin->get("index.php?p=contabilita-movimento&id=$mov");
    verifica(str_contains($r['corpo'], 'data-gic="nota-spese"'), 'dalla prima nota si risale alla nota spese', $esito);
    $r = $admin->post("index.php?p=contabilita-movimento&id=$mov", ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'annulla il rimborso dalla nota'), 'l\'uscita del rimborso non si elimina dalla prima nota', $esito);
    $r = $admin->post("index.php?p=contabilita-movimento&id=$mov", ['data' => $oggi, 'importo' => '100', 'voce' => 'U-I1', 'id_conto' => '2', 'descrizione' => 'x']);
    verifica(str_contains(testo($r), 'si cambiano annullando il rimborso'), '...né cambia importo', $esito);
    $r = $admin->post("index.php?p=contabilita-movimento&id=$mov", ['data' => $oggi, 'importo' => '120,00', 'voce' => 'U-A1', 'id_conto' => '2', 'descrizione' => 'Corda per il corso']);
    verifica($r['stato'] === 302 && $uno("SELECT voce FROM contabilita_movimenti WHERE id_movimento = '$mov'") === 'U-A1', '...voce e descrizione sì', $esito);
    $carico = $uno('SELECT id_carico_scarico_materiale FROM carico_scarico_magazzino');
    $r = $admin->post("index.php?p=movimento&id=$carico", ['azione' => 'elimina']);
    verifica((int) $uno('SELECT COUNT(*) FROM carico_scarico_magazzino') === 1, 'il carico del rimborso non si elimina dal magazzino', $esito, mb_substr(testo($r), 0, 200));
    verifica(str_contains($admin->get('index.php?p=articolo&codice=CRD-50')['corpo'], 'data-gic="da-rimborso"'), '...e nella scheda dell\'articolo rimanda alla nota invece di offrire modifica ed eliminazione', $esito);
    $r = $admin->post('index.php?p=articolo&codice=CRD-50', ['azione' => 'elimina']);
    verifica((int) $uno("SELECT COUNT(*) FROM materiale WHERE codice_articolo = 'CRD-50'") === 1, '...né l\'articolo', $esito);
    $r = $admin->post("index.php?p=rimborso-modulo&id=$n1", ['id_socio' => '2', 'data' => $oggi, 'righe' => [$riga($oggi, '1')]]);
    verifica(str_contains(testo($r), 'già stata rimborsata') || $r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM note_spese_righe WHERE id_nota = '$n1'") === 2, 'una nota rimborsata non si modifica', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM note_spese_righe WHERE id_nota = '$n1'") === 2, '...le spese restano', $esito);

    echo "\n5. Annullare il rimborso\n";
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo, pezzi_rottamati, data_scarico) VALUES ('sc-1', 'Scarico', 'CRD-50', 1, '$oggi')");
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'annulla-rimborso']);
    verifica(str_contains(testo($r), 'già stati scaricati') && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'rimborsata', 'materiale già scaricato: annullamento rifiutato', $esito);
    $db->exec("DELETE FROM carico_scarico_magazzino WHERE id_carico_scarico_materiale = 'sc-1'");
    $r = $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'annulla-rimborso']);
    verifica($uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'approvata' && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti WHERE id_socio IS NOT NULL') === 0
          && (int) $uno('SELECT COUNT(*) FROM carico_scarico_magazzino') === 0, 'annullato: via uscite e carico, la nota è di nuovo da rimborsare', $esito);
    $admin->post("index.php?p=rimborso&id=$n1", ['azione' => 'rimborsa', 'data' => $oggi, 'id_conto' => '2', 'metodo' => 'bonifico']);
    verifica($uno("SELECT stato FROM note_spese WHERE id_nota = '$n1'") === 'rimborsata' && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti WHERE id_socio IS NOT NULL') === 2, '...e si può rimborsare di nuovo', $esito);

    echo "\n6. Nota inserita dall'admin\n";
    $r = $admin->get('index.php?p=rimborso-modulo');
    verifica(str_contains($r['corpo'], 'name="id_socio"') && str_contains($r['corpo'], 'name="righe[0][voce]"'), 'l\'admin sceglie il socio e le voci', $esito);
    $r = $admin->post('index.php?p=rimborso-modulo', ['id_socio' => '', 'data' => $oggi, 'righe' => [$riga($oggi, '10')]]);
    verifica(str_contains(testo($r), 'Scegli il socio'), 'senza socio: rifiutata', $esito);
    $n2 = idDa($admin->post('index.php?p=rimborso-modulo', ['id_socio' => '3', 'data' => $oggi, 'descrizione' => 'Benzina', 'righe' => [$riga($oggi, '35', ['descrizione' => 'Carburante uscita', 'voce' => 'U-A5'])]]));
    verifica($uno("SELECT CONCAT(stato, '|', nome_socio) FROM note_spese WHERE id_nota = '$n2'") === 'approvata|Verdi, Luca', 'inserita dall\'admin: già approvata', $esito);
    $r = $luca->get('index.php?p=rimborsi');
    verifica(substr_count($r['corpo'], 'data-nota=') === 1 && str_contains(testo($r), 'Da rimborsare') && !str_contains($r['corpo'], 'data-gic="debiti"'), 'il socio la vede tra le sue, senza il riepilogo dei debiti', $esito);
    verifica($luca->get("index.php?p=rimborso-modulo&id=$n2")['stato'] === 302, '...e non la modifica (è approvata)', $esito);
    $r = $admin->get('index.php?p=rimborsi&stato=approvata');
    verifica(substr_count($r['corpo'], 'data-nota=') === 1 && preg_match('/Verdi, Luca<\/a><\/td>\s*<td class="text-end fw-semibold">€ 35,00/', $r['corpo']) === 1, 'filtro per stato; debito verso il socio', $esito);
    $r = $admin->get("index.php?p=rimborso-stampa&id=$n1");
    verifica(str_contains(testo($r), 'Bianchi, Anna') && str_contains(testo($r), 'Corda 50 m — in magazzino: CRD-50 × 1') && str_contains(testo($r), '129,90') && str_contains(testo($r), 'Visto, si rimborsi'),
        'stampa da firmare', $esito);
    $r = $anna->get("index.php?p=rimborso-stampa&id=$n1");
    verifica($r['stato'] === 200, '...la stampa anche il socio', $esito);
    $r = $admin->post('index.php?p=socio-modulo&id=3', ['azione' => 'elimina']);
    verifica((int) $uno('SELECT COUNT(*) FROM soci WHERE id_socio = 3') === 1, 'un socio con note spese non si elimina', $esito);
    $n3 = idDa($luca->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '4')]]));
    $luca->post("index.php?p=rimborso&id=$n3", ['azione' => 'elimina']);
    verifica((int) $uno("SELECT COUNT(*) FROM note_spese WHERE id_nota = '$n3'") === 0 && (int) $uno("SELECT COUNT(*) FROM note_spese_righe WHERE id_nota = '$n3'") === 0, 'il socio elimina una sua nota da approvare', $esito);

    echo "\n8. Spese senza scontrino (R-RIMB-7)\n";
    $r = $anna->get('index.php?p=rimborso-modulo');
    verifica(!str_contains($r['corpo'], '[tipologia]') && !str_contains($r['corpo'], 'data-gic="autocert-info"'), 'senza delibera il modulo non offre l\'autocertificazione', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '5', ['tipologia' => 'Carburante'])]]);
    verifica(str_contains(testo($r), 'non sono ammesse'), '...e la rifiuta', $esito);
    $conf = ['azione' => 'autocertificazioni', 'autocert_attive' => '1', 'autocert_delibera' => '', 'autocert_tipologie' => "Carburante per le uscite\nPedaggi e parcheggi\n", 'autocert_limite_giorno' => '10,00', 'autocert_limite_mese' => '150,00'];
    $r = $admin->post('index.php?p=configurazione', $conf);
    verifica(str_contains(testo($r), 'servono gli estremi della delibera'), 'Configurazione: attivarle senza delibera è rifiutato', $esito);
    $r = $admin->post('index.php?p=configurazione', ['autocert_delibera' => 'delibera del Consiglio direttivo del 15/01/2026', 'autocert_limite_giorno' => '12'] + $conf);
    verifica(str_contains(testo($r), 'non possono superare quelli di legge'), '...e così un limite sopra i 10 € al giorno', $esito);
    $r = $admin->post('index.php?p=configurazione', ['autocert_delibera' => 'delibera del Consiglio direttivo del 15/01/2026'] + $conf);
    verifica($r['stato'] === 302 && $uno('SELECT CONCAT(autocert_attive, "|", autocert_tipologie, "|", autocert_limite_giorno) FROM contabilita_impostazioni') === "1|Carburante per le uscite\nPedaggi e parcheggi|10.00",
        'delibera, tipologie e limiti salvati', $esito);
    $r = $anna->get('index.php?p=rimborso-modulo');
    verifica(str_contains($r['corpo'], 'data-gic="autocert-info"') && str_contains($r['corpo'], '>senza: Pedaggi e parcheggi</option>'), 'ora il modulo la offre, con le tipologie', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '5', ['tipologia' => 'Pranzo'])]]);
    verifica(str_contains(testo($r), 'non è tra quelle ammesse'), 'tipologia non deliberata: rifiutata', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '5', ['tipologia' => 'Pedaggi e parcheggi', 'codice_articolo' => 'CRD-50', 'pezzi' => '1'])]]);
    verifica(str_contains(testo($r), 'va rimborsato con lo scontrino'), 'materiale di magazzino senza scontrino: rifiutato', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [
        $riga($oggi, '6', ['descrizione' => 'Benzina', 'tipologia' => 'Carburante per le uscite']), $riga($oggi, '4,50', ['descrizione' => 'Parcheggio', 'tipologia' => 'Pedaggi e parcheggi'])]]);
    verifica(str_contains(testo($r), 'oltre il limite di € 10,00 al giorno'), '10,50 € nello stesso giorno: oltre il limite', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'descrizione' => 'Uscita in grotta', 'righe' => [
        $riga($oggi, '6', ['descrizione' => 'Benzina', 'documento' => 'non conta', 'tipologia' => 'Carburante per le uscite']), $riga($oggi, '4', ['descrizione' => 'Parcheggio', 'tipologia' => 'Pedaggi e parcheggi']),
        $riga($oggi, '30', ['descrizione' => 'Torcia', 'documento' => 'Scontrino 9'])]]);
    $n4 = idDa($r);
    verifica($n4 !== '' && $uno("SELECT GROUP_CONCAT(CONCAT(autocertificata, ':', COALESCE(documento, '-'), ':', COALESCE(tipologia, '-')) ORDER BY posizione SEPARATOR '|') FROM note_spese_righe WHERE id_nota = '$n4'")
          === '1:-:Carburante per le uscite|1:-:Pedaggi e parcheggi|0:Scontrino 9:-', 'esattamente 10 €: accettata; lo scontrino conta solo per la spesa documentata', $esito);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '1', ['tipologia' => 'Pedaggi e parcheggi'])]]);
    verifica(str_contains(testo($r), 'oltre il limite di € 10,00 al giorno'), 'un\'altra nota lo stesso giorno: conta anche la prima', $esito);
    $r = $anna->get("index.php?p=rimborso&id=$n4");
    verifica(substr_count($r['corpo'], 'data-gic="autocertificata"') === 2, 'la scheda segnala le spese autocertificate', $esito);
    $r = $anna->get("index.php?p=rimborso-stampa&id=$n4");
    verifica(str_contains($r['corpo'], 'data-gic="dichiarazione"') && str_contains(testo($r), 'art. 46 DPR 445/2000') && str_contains(testo($r), 'dalla delibera del Consiglio direttivo del 15/01/2026')
          && str_contains(testo($r), 'per complessivi € 10,00'), 'la stampa ha la dichiarazione sostitutiva da firmare, con la delibera', $esito);
    $admin->post('index.php?p=configurazione', ['autocert_delibera' => 'delibera del Consiglio direttivo del 15/01/2026', 'autocert_limite_giorno' => '5'] + $conf);
    $r = $admin->post("index.php?p=rimborso&id=$n4", ['azione' => 'approva']);
    verifica(str_contains(testo($r), 'oltre il limite di € 5,00 al giorno') && $uno("SELECT stato FROM note_spese WHERE id_nota = '$n4'") === 'presentata', 'limite abbassato dopo: all\'approvazione si ricontrolla', $esito);
    $admin->post('index.php?p=configurazione', ['autocert_delibera' => 'delibera del Consiglio direttivo del 15/01/2026'] + $conf);
    $admin->post("index.php?p=rimborso&id=$n4", ['azione' => 'respingi', 'motivo' => 'Prova']);
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '9', ['tipologia' => 'Pedaggi e parcheggi'])]]);
    verifica(idDa($r) !== '', 'una nota respinta non conta nei limiti', $esito);
    $admin->post('index.php?p=configurazione', ['autocert_attive' => ''] + ['autocert_delibera' => 'delibera del Consiglio direttivo del 15/01/2026'] + $conf);
    verifica(!str_contains($anna->get('index.php?p=rimborso-modulo')['corpo'], 'data-gic="autocert-info"'), 'spente in Configurazione, il modulo non le offre più', $esito);

    echo "\n7. Copia di sicurezza\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copia = $admin->get($r['location'])['corpo'];
    $db->exec("DELETE FROM note_spese WHERE id_nota = '$n2'");
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $copia, 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione completata') && (int) $uno('SELECT COUNT(*) FROM note_spese') === 4
          && $uno("SELECT id_carico FROM note_spese_righe WHERE id_nota = '$n1' AND posizione = 0") === $uno('SELECT id_carico_scarico_materiale FROM carico_scarico_magazzino'),
        'ripristino: note spese e collegamento al carico tornano com\'erano', $esito, mb_substr(testo($r), 0, 300));
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(codice_articolo, ':', anno_acquisto, ':', id_movimento_acquisto) ORDER BY codice_articolo) FROM materiale") === 'CASCO-1:2024:mov-casco,CRD-50:' . date('Y', strtotime($ieri)) . ':' . $uno("SELECT id_movimento FROM contabilita_movimenti WHERE voce = 'U-I1'"),
        '...e così anno e spesa d\'acquisto degli articoli', $esito);
    echo "\n8. Approva e rimborsa insieme\n";
    $r = $anna->post('index.php?p=rimborso-modulo', ['data' => $oggi, 'righe' => [$riga($oggi, '12,50', ['descrizione' => 'Batterie', 'documento' => 'Scontrino 20'])]]);
    $n5 = idDa($r);
    $url = "index.php?p=rimborso&id=$n5";
    $stato5 = static fn(): string => (string) $uno("SELECT stato FROM note_spese WHERE id_nota = '$n5'");
    $uscite = static fn(): int => (int) $uno("SELECT COUNT(*) FROM contabilita_movimenti WHERE descrizione = 'Rimborso spese: Batterie'");
    $r = $admin->get($url);
    verifica(str_contains($r['corpo'], 'value="approva-rimborsa"') && str_contains($r['corpo'], 'value="approva"') && !str_contains($r['corpo'], 'value="rimborsa"'), 'nota da approvare: un passaggio solo, oppure «Approva, pago dopo»', $esito);
    verifica(!str_contains($anna->get($url)['corpo'], 'approva-rimborsa'), 'il socio non lo vede', $esito);
    $paga = ['azione' => 'approva-rimborsa', 'data' => $oggi, 'id_conto' => '2', 'metodo' => 'bonifico'];
    verifica($anna->post($url, $paga)['stato'] === 403 && $stato5() === 'presentata', '...né lo può fare', $esito);
    $r = $admin->post($url, ['data' => date('Y-m-d', strtotime('-1 day'))] + $paga);
    verifica(str_contains(testo($r), 'non può essere precedente') && $stato5() === 'presentata' && $uscite() === 0 && $uno("SELECT approvata_da FROM note_spese WHERE id_nota = '$n5'") === null,
        'rimborso rifiutato: la nota resta da approvare, niente in prima nota', $esito);
    verifica(str_contains($r['corpo'], 'value="bonifico" selected') && str_contains($r['corpo'], 'value="2" selected'), '...e i campi restano compilati', $esito);
    $r = $admin->post($url, $paga);
    verifica($r['stato'] === 302 && $stato5() === 'rimborsata' && $uscite() === 1 && $uno("SELECT approvata_da FROM note_spese WHERE id_nota = '$n5'") !== null, 'approvata, pagata e in prima nota', $esito, mb_substr(testo($r), 0, 300));
    $r = $admin->post($url, $paga);
    verifica($stato5() === 'rimborsata' && $uscite() === 1, 'inviato due volte: si paga una volta sola', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
