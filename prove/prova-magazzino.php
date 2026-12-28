<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-magazzino.php
 *  Descrizione ..: Prova via HTTP del magazzino: tipologie (R-MAG-3),
 *                  articoli e codice automatico, etichette, carichi e
 *                  scarichi, giacenza / in giro / disponibilità, filtri, CSV,
 *                  stampa, eliminazioni protette (R-MAG-2), magazzinieri
 *                  (R-MAG-1) e i quattro permessi di magazzino.
 *
 *                  Uso:
 *                    php prove/prova-magazzino.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.31.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Motivo degli scarichi (R-MAG-4) e scadenza degli articoli (R-MAG-5).
 *  0.23.0 2026-12-23  D.Candela  Rottamazione di un articolo (R-MAG-6).
 *  0.31.0 2026-12-23  D.Candela  Articolo nuovo con i pezzi (R-MAG-7).
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-magazzino.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

function errore(array $r): string
{
    return preg_match('/data-gic="errore">([^<]*)</', $r['corpo'], $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8') : '';
}

/** Il codice dell'articolo dal reindirizzamento alla sua scheda. */
function codiceDa(array $r): string
{
    return preg_match('/p=articolo&codice=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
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
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, 'Mario', 'Rossi', 2001, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 0)");
    echo "Istanza di prova: $base\n";

    // ------------------------------------------------------------------
    echo "\n1. Tipologie (R-MAG-3)\n";
    $r = $admin->get('index.php?p=tipologie');
    verifica($r['stato'] === 200 && substr_count($r['corpo'], 'data-tipologia=') === 19, 'le 19 tipologie dell\'installazione', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => '', 'codice' => 'CORD1A', 'nome' => 'X']);
    verifica(str_contains(testo($r), 'esattamente 6 lettere'), 'codice con una cifra: rifiutato', $esito);
    verifica(str_contains($r['corpo'], 'value="CORD1A"') && str_contains($r['corpo'], '<details open>'), '...e il modulo si riapre con quanto scritto', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => '', 'codice' => 'cordaa', 'nome' => '']);
    verifica(str_contains(testo($r), 'nome del tipo è obbligatorio'), 'nome vuoto: rifiutato', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => '', 'codice' => 'casco', 'nome' => 'X']);
    verifica(str_contains(testo($r), 'esattamente 6 lettere'), 'codice di 5 lettere: rifiutato', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => '', 'codice' => 'zainoo', 'nome' => 'Zaino']);
    verifica($r['stato'] === 302 && $uno("SELECT tipologia FROM tipologia_materiale WHERE codice_tipologia = 'ZAINOO'") === 'Zaino',
        'nuova tipologia, codice portato in maiuscolo', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => '', 'codice' => 'ZAINOO', 'nome' => 'Altro']);
    verifica(str_contains(testo($r), 'Esiste già un tipo con questo codice'), 'codice doppio: rifiutato', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Articoli e codice automatico\n";
    $corda = ['codice_tipologia' => 'CRDSTT', 'marca' => 'Beal', 'modello' => 'Spelenium', 'anno_fabbricazione' => '2024',
              'lunghezza_corda' => '60', 'tipo_ancoraggio' => '', 'forma_moschettone' => '', 'sicura_moschettone' => '',
              'note' => '', 'codice_articolo' => ''];
    $r = $admin->post('index.php?p=articolo-modulo', ['lunghezza_corda' => ''] + $corda);
    verifica(str_contains(testo($r), 'lunghezza valida'), 'corda senza lunghezza: rifiutata', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', ['anno_fabbricazione' => '1949'] + $corda);
    verifica(str_contains(testo($r), 'anno di fabbricazione è obbligatorio'), 'anno 1949: rifiutato', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', ['codice_tipologia' => 'NONCE'] + $corda);
    verifica(str_contains(testo($r), 'Seleziona una tipologia'), 'tipologia inesistente: rifiutata', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', $corda);
    $cCorda = codiceDa($r);
    verifica($cCorda === 'CRDSTT0602024', 'codice automatico della corda: CRDSTT0602024', $esito, $cCorda);
    $r = $admin->post('index.php?p=articolo-modulo', $corda);
    verifica(str_contains(testo($r), 'Esiste già un articolo con questo codice'), 'stesso articolo una seconda volta: rifiutato', $esito);
    verifica(str_contains($r['corpo'], 'value="Spelenium"'), '...con il modulo che conserva quanto scritto', $esito);

    $mosch = ['codice_tipologia' => 'MSCALL', 'anno_fabbricazione' => '2020', 'forma_moschettone' => 'HMS (Pera)',
              'lunghezza_corda' => '99', 'marca' => 'Petzl', 'modello' => 'Attache'] + $corda;
    $r = $admin->post('index.php?p=articolo-modulo', $mosch);
    verifica(str_contains(testo($r), 'Indica se il moschettone ha la sicura'), 'moschettone senza «sicura»: rifiutato', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', ['sicura_moschettone' => '1'] + $mosch);
    $cMosch = codiceDa($r);
    verifica($cMosch === 'MSCALLPSG2020', 'codice del moschettone: MSCALLPSG2020', $esito, $cMosch);
    verifica($uno("SELECT lunghezza_corda FROM materiale WHERE codice_articolo = 'MSCALLPSG2020'") === null,
        'la lunghezza scritta per sbaglio su un moschettone non si salva', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', ['codice_tipologia' => 'NCRACI', 'anno_fabbricazione' => '2019',
        'tipo_ancoraggio' => 'coudee', 'marca' => 'Raumer'] + $corda);
    verifica(codiceDa($r) === 'NCRACICDE2019', 'codice dell\'ancoraggio: NCRACICDE2019', $esito, codiceDa($r));
    $r = $admin->post('index.php?p=articolo-modulo', ['codice_tipologia' => 'DPICSC', 'anno_fabbricazione' => '2022',
        'marca' => 'Kong', 'codice_articolo' => 'CASCO-01'] + $corda);
    verifica(codiceDa($r) === 'CASCO-01', 'codice scritto a mano: rispettato', $esito);

    $r = $admin->get('index.php?p=articolo&codice=MSCALLPSG2020');
    verifica(str_contains(testo($r), 'Moschettone alluminio HMS (Pera) con ghiera 2020'), 'etichetta del moschettone come in materiale_v', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'Corda statica 60 2024'), 'etichetta della corda (senza «.00»)', $esito);
    $db->exec("UPDATE materiale SET lunghezza_corda = 12.50 WHERE codice_articolo = 'CRDSTT0602024'");
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'Corda statica 12.5 2024'), 'lunghezza 12.50 → «12.5», come trim_scale', $esito);
    $db->exec("UPDATE materiale SET lunghezza_corda = 60 WHERE codice_articolo = 'CRDSTT0602024'");
    $r = $admin->get('index.php?p=articolo&codice=NCRACICDE2019');
    verifica(str_contains(testo($r), 'Ancoraggio acciaio inox coudee 2019'), 'etichetta dell\'ancoraggio', $esito);

    $r = $admin->post('index.php?p=articolo-modulo&codice=CASCO-01', ['codice_tipologia' => 'DPICSC', 'anno_fabbricazione' => '2023',
        'marca' => 'Petzl', 'codice_articolo' => 'ALTRO'] + $corda);
    verifica($uno("SELECT marca FROM materiale WHERE codice_articolo = 'CASCO-01'") === 'Petzl'
          && (int) $uno("SELECT COUNT(*) FROM materiale WHERE codice_articolo = 'ALTRO'") === 0,
        'modifica: i dati cambiano, il codice no (anche se arriva nel POST)', $esito);

    // Tipologia in uso: nome sì, codice no, eliminazione no.
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => 'DPICSC', 'codice' => 'DPICSC', 'nome' => 'Casco speleo']);
    verifica($r['stato'] === 302 && $uno("SELECT tipologia FROM tipologia_materiale WHERE codice_tipologia = 'DPICSC'") === 'Casco speleo',
        'R-MAG-3: il nome di una tipologia in uso si cambia', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => 'DPICSC', 'codice' => 'DPICAS', 'nome' => 'Casco speleo']);
    verifica(str_contains(testo($r), 'non si può cambiare: esistono 1 articoli'), 'R-MAG-3: il codice no', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'elimina', 'originale' => 'DPICSC']);
    verifica(str_contains(testo($r), 'Impossibile eliminare il tipo "Casco speleo": esistono 1 articoli'), 'R-MAG-3: in uso non si elimina', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => 'ZAINOO', 'codice' => 'ZAINOX', 'nome' => 'Zaino']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM tipologia_materiale WHERE codice_tipologia = 'ZAINOX'") === 1,
        'il codice di una tipologia non usata si cambia', $esito);
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'elimina', 'originale' => 'ZAINOX']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM tipologia_materiale WHERE codice_tipologia = 'ZAINOX'") === 0,
        '...e si elimina', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Carichi e scarichi\n";
    $mov = ['carico_scarico' => 'Carico', 'codice_articolo' => 'CRDSTT0602024', 'pezzi' => '10', 'data' => '2025-03-01'];
    $r = $admin->post('index.php?p=movimento', ['carico_scarico' => ''] + $mov);
    verifica(str_contains(testo($r), 'Seleziona Carico o Scarico'), 'tipo mancante: rifiutato', $esito);
    $r = $admin->post('index.php?p=movimento', ['pezzi' => '0'] + $mov);
    verifica(str_contains(testo($r), 'maggiore di 0'), 'zero pezzi: rifiutato', $esito);
    $r = $admin->post('index.php?p=movimento', ['pezzi' => '2.5'] + $mov);
    verifica(str_contains(testo($r), 'maggiore di 0'), 'pezzi non interi: rifiutati', $esito);
    $r = $admin->post('index.php?p=movimento', ['data' => '2025-02-30'] + $mov);
    verifica(str_contains(testo($r), 'La data è obbligatoria'), 'data inesistente: rifiutata', $esito);
    $r = $admin->post('index.php?p=movimento', ['codice_articolo' => 'NON-ESISTE'] + $mov);
    verifica(str_contains(testo($r), 'Articolo non trovato'), 'articolo inesistente: rifiutato', $esito);

    $r = $admin->post('index.php?p=movimento', $mov);
    verifica($r['stato'] === 302 && str_contains($r['location'], 'codice=CRDSTT0602024'), 'carico di 10: si torna alla scheda dell\'articolo', $esito);
    $admin->post('index.php?p=movimento', ['carico_scarico' => 'Scarico', 'motivo_scarico' => 'rotto', 'pezzi' => '3', 'data' => '2025-04-01'] + $mov);
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'Giacenza: 7') && str_contains(testo($r), 'Disponibilità: 7'), 'scarico di 3: giacenza 7', $esito);

    $r = $admin->post('index.php?p=movimento', ['carico_scarico' => 'Scarico', 'motivo_scarico' => 'rotto', 'pezzi' => '20', 'data' => '2025-05-01'] + $mov);
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'Hai scaricato 20 pezzi ma la giacenza era 7'), 'scarico oltre la giacenza: registrato, con avviso', $esito);
    verifica(str_contains(testo($r), 'Giacenza: -13'), '...e la giacenza va sotto zero, come nell\'originale', $esito);
    $idGrande = (string) $uno("SELECT id_carico_scarico_materiale FROM carico_scarico_magazzino WHERE pezzi_rottamati = 20");
    $r = $admin->get('index.php?p=movimento&id=' . $idGrande);
    verifica(str_contains($r['corpo'], 'value="20"') && str_contains($r['corpo'], 'value="2025-05-01"') && str_contains($r['corpo'], 'id="cs-scarico" value="Scarico" checked'),
        'il modulo di modifica riparte dai valori del movimento', $esito);
    $r = $admin->post('index.php?p=movimento&id=' . $idGrande, ['carico_scarico' => 'Scarico', 'motivo_scarico' => 'rotto', 'pezzi' => '2', 'data' => '2025-05-01'] + $mov);
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'Giacenza: 5') && !str_contains(testo($r), 'Hai scaricato'), 'modificato a 2: giacenza 5, nessun avviso', $esito);
    verifica(preg_match('/01\/05\/2025.*01\/04\/2025.*01\/03\/2025/s', testo($r)) === 1, 'movimenti dal più recente', $esito);

    $admin->post('index.php?p=movimento', ['codice_articolo' => 'MSCALLPSG2020', 'pezzi' => '4'] + $mov);
    $admin->post('index.php?p=movimento', ['codice_articolo' => 'CASCO-01', 'pezzi' => '1'] + $mov);
    $r = $admin->get('index.php?p=carico-scarico');
    verifica(str_contains(testo($r), '5 movimenti'), 'pagina Carico/Scarico: tutti i movimenti', $esito);
    $r = $admin->get('index.php?p=carico-scarico&tipo=Scarico');
    verifica(str_contains(testo($r), '2 movimenti'), 'filtro «Scarichi»', $esito);
    $r = $admin->get('index.php?p=carico-scarico&testo=moschettone');
    verifica(str_contains(testo($r), '1 movimenti'), 'ricerca sull\'etichetta dell\'articolo', $esito);
    $r = $admin->get('index.php?p=carico-scarico-csv&tipo=Scarico');
    verifica(str_starts_with($r['corpo'], "\u{FEFF}Data;Tipo;Articolo;Pezzi;Motivo;Nota\r\n") && str_contains($r['corpo'], "01/05/2025;Scarico;Corda statica 60 2024;-2;Rotto;"),
        'CSV dei movimenti: pezzi col segno, filtro rispettato', $esito, substr($r['corpo'], 0, 160));

    // ------------------------------------------------------------------
    echo "\n3b. Motivo degli scarichi (R-MAG-4)\n";
    $sc = ['carico_scarico' => 'Scarico', 'codice_articolo' => 'CRDSTT0602024', 'pezzi' => '1', 'data' => '2025-06-01'];
    $r = $admin->post('index.php?p=movimento', $sc);
    verifica(str_contains(errore($r), 'motivo dello scarico'), 'scarico senza motivo: rifiutato', $esito, errore($r));
    $r = $admin->post('index.php?p=movimento', ['motivo_scarico' => 'altro'] + $sc);
    verifica(str_contains(errore($r), 'scrivi una nota'), '«Altro» senza nota: rifiutato', $esito, errore($r));
    $r = $admin->post('index.php?p=movimento', ['motivo_scarico' => 'perso', 'nota_scarico' => 'Persa in Grotta del Cervo'] + $sc);
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(motivo_scarico, '|', nota_scarico) FROM carico_scarico_magazzino WHERE data_scarico = '2025-06-01'") === 'perso|Persa in Grotta del Cervo',
        'scarico «perso» con la nota', $esito, errore($r));
    $r = $admin->post('index.php?p=movimento', ['carico_scarico' => 'Carico', 'motivo_scarico' => 'rotto', 'nota_scarico' => 'x', 'data' => '2025-06-02'] + $sc);
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(COALESCE(motivo_scarico, '-'), COALESCE(nota_scarico, '-')) FROM carico_scarico_magazzino WHERE data_carico = '2025-06-02'") === '--',
        'un carico non tiene motivo né nota', $esito, errore($r));
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, carico_scarico, codice_articolo, pezzi_rottamati, data_scarico) VALUES ('vecchio', 'Scarico', 'CASCO-01', 1, '2025-01-15')");
    $r = $admin->get('index.php?p=carico-scarico&anno=2025');
    verifica(preg_match('/data-gic="scarichi-per-motivo">(.*?)<\/p>/s', $r['corpo'], $m) === 1 && str_contains(strip_tags($m[1]), 'Rotto 5')
          && str_contains(strip_tags($m[1]), 'Perso 1') && str_contains(strip_tags($m[1]), 'non indicato 1'), 'riepilogo dell\'anno per motivo, con gli scarichi vecchi «non indicato»', $esito, strip_tags($m[1] ?? ''));
    $r = $admin->get('index.php?p=carico-scarico&motivo=perso');
    verifica(str_contains(testo($r), '1 movimenti') && str_contains(testo($r), 'Persa in Grotta del Cervo'), 'filtro per motivo, con la nota', $esito);
    $r = $admin->get('index.php?p=carico-scarico&motivo=non-indicato');
    verifica(str_contains(testo($r), '1 movimenti'), 'filtro «non indicato»', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'Perso · Persa in Grotta del Cervo'), 'la scheda dell\'articolo mostra il motivo', $esito);

    echo "\n3c. Scadenza (R-MAG-5)\n";
    $Y = (int) date('Y');
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => 'CRDSTT', 'codice' => 'CRDSTT', 'nome' => 'Corda statica', 'vita_anni' => '99']);
    verifica(str_contains(errore($r), 'da 1 a 50'), 'vita di 99 anni: rifiutata', $esito, errore($r));
    $r = $admin->post('index.php?p=tipologie', ['azione' => 'salva', 'originale' => 'CRDSTT', 'codice' => 'CRDSTT', 'nome' => 'Corda statica', 'vita_anni' => '10']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT vita_anni FROM tipologia_materiale WHERE codice_tipologia = 'CRDSTT'") === 10, 'corde statiche: vita 10 anni', $esito, errore($r));
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, anno_fabbricazione, anno_acquisto, rottamato) VALUES
               ('CRD-VECCHIA', 'CRDSTT', " . ($Y - 11) . ", NULL, 0), ('CRD-QUASI', 'CRDSTT', " . ($Y - 10) . ", NULL, 0),
               ('CRD-ACQUISTO', 'CRDSTT', NULL, " . ($Y - 12) . ", 0), ('CRD-ROTTA', 'CRDSTT', " . ($Y - 30) . ", NULL, 1), ('CRD-NUOVA', 'CRDSTT', $Y, NULL, 0)");
    $r = $admin->get('index.php?p=magazzino');
    verifica(str_contains($r['corpo'], 'data-gic="avviso-scadenze"') && str_contains(testo($r), '3 articoli sono scaduti o scadono'), 'avviso: 3 articoli da controllare (il rottamato no)', $esito);
    $r = $admin->get('index.php?p=magazzino&scadenza=scaduti');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 2 && str_contains($r['corpo'], 'data-articolo="CRD-ACQUISTO"'), 'scaduti: 2, anche quello con il solo anno di acquisto', $esito);
    $r = $admin->get('index.php?p=magazzino&scadenza=in-scadenza');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 1 && str_contains(testo($r), 'Scade nel ' . $Y), 'in scadenza: quella che scade quest\'anno', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CRD-VECCHIA');
    verifica(str_contains($r['corpo'], 'data-gic="scaduto"') && str_contains(testo($r), 'fine ' . ($Y - 1)), 'scheda: scaduto, con l\'anno', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CRD-NUOVA');
    verifica(!str_contains($r['corpo'], 'data-gic="scaduto"') && !str_contains($r['corpo'], 'data-gic="in-scadenza"') && str_contains(testo($r), 'fine ' . ($Y + 10)), 'una corda nuova: nessun segno', $esito);
    $r = $admin->get('index.php?p=magazzino-csv&scadenza=da-controllare');
    verifica(str_contains($r['corpo'], ';Vita (anni);Anno di scadenza;Scadenza') && substr_count($r['corpo'], ';scaduto') === 2 && substr_count($r['corpo'], ';in scadenza') === 1, 'CSV con la scadenza', $esito);
    $db->exec("DELETE FROM materiale WHERE codice_articolo IN ('CRD-VECCHIA', 'CRD-QUASI', 'CRD-ACQUISTO', 'CRD-ROTTA', 'CRD-NUOVA')");
    $db->exec("DELETE FROM carico_scarico_magazzino WHERE id_carico_scarico_materiale = 'vecchio' OR data_scarico = '2025-06-01' OR data_carico = '2025-06-02'");

    // ------------------------------------------------------------------
    echo "\n4. In giro e disponibilità\n";
    $db->exec("INSERT INTO attivita (id_attivita, data_attivita, tipo_attivita) VALUES ('a1', '2025-06-01', 'Rilievo')");
    $db->exec("INSERT INTO magazzinieri (id_magazziniere, id_socio) VALUES (50, 1)");
    $db->exec("INSERT INTO trasferimento_materiale_attivita (id_trasferimento_materiale_attivita, id_attivita, id_magazziniere) VALUES ('t1', 'a1', 50)");
    $db->exec("INSERT INTO dettaglio_trasferimento_attivita (id_dettaglio_attivita, id_trasferimento_materiale_attivita, ingresso_uscita, codice_articolo, pezzi_consegnati)
               VALUES ('d1', 't1', 'Consegna', 'CRDSTT0602024', 2)");
    $r = $admin->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains(testo($r), 'In giro: 2') && str_contains(testo($r), 'Disponibilità: 3'), 'consegnate 2 corde a un\'attività: in giro 2, disponibili 3', $esito);
    $r = $admin->get('index.php?p=magazzino&in_giro=1');
    verifica(str_contains(testo($r), '1 di 4 articoli') && str_contains($r['corpo'], 'data-articolo="CRDSTT0602024"'), 'filtro «solo in giro»', $esito);

    // ------------------------------------------------------------------
    echo "\n5. Inventario: filtri, ordine, CSV, stampa\n";
    $r = $admin->get('index.php?p=magazzino');
    verifica(str_contains(testo($r), '4 articoli') && substr_count($r['corpo'], 'data-articolo=') === 4, 'tutti gli articoli', $esito);
    $r = $admin->get('index.php?p=magazzino&tipologia=MSCALL');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 1 && str_contains($r['corpo'], 'MSCALLPSG2020'), 'filtro per tipologia', $esito);
    $r = $admin->get('index.php?p=magazzino&marca=Petzl');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 2, 'filtro per marca', $esito);
    $r = $admin->get('index.php?p=magazzino&testo=attach');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 1, 'ricerca sul modello', $esito);
    $r = $admin->get('index.php?p=magazzino&disponibili=1');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 3 && !str_contains($r['corpo'], 'data-articolo="NCRACICDE2019"'), '«solo disponibili» toglie l\'ancoraggio senza carichi', $esito);
    $db->exec("UPDATE materiale SET rottamato = 1 WHERE codice_articolo = 'NCRACICDE2019'");
    $r = $admin->get('index.php?p=magazzino&rottamato=rottamati');
    verifica(substr_count($r['corpo'], 'data-articolo=') === 1 && str_contains(testo($r), 'Rottamato'), 'filtro «solo rottamati»', $esito);
    $r = $admin->get('index.php?p=magazzino&ordine=giacenza&verso=desc');
    verifica(preg_match('/CRDSTT0602024.*MSCALLPSG2020.*CASCO-01.*NCRACICDE2019/s', $r['corpo']) === 1, 'ordine per giacenza decrescente (5, 4, 1, 0)', $esito);
    $r = $admin->get('index.php?p=magazzino&ordine=DROP+TABLE&verso=x');
    verifica($r['stato'] === 200 && str_contains(testo($r), '4 articoli'), 'ordine inventato: si torna all\'ordine di serie', $esito);

    $r = $admin->get('index.php?p=magazzino-csv&marca=Petzl&ordine=codice_articolo');
    verifica(str_starts_with($r['corpo'], "\u{FEFF}Codice;Etichetta;Marca;Modello;Giacenza;In giro;Disponibilità;Vita (anni);Anno di scadenza;Scadenza\r\nCASCO-01;"),
        'CSV: intestazioni dell\'originale più la scadenza, filtri e ordine della pagina', $esito, substr($r['corpo'], 0, 120));
    verifica(str_contains($r['corpo'], 'MSCALLPSG2020;Moschettone alluminio HMS (Pera) con ghiera 2020;Petzl;Attache;4;0;4'), 'CSV: riga completa', $esito);

    $r = $admin->get('index.php?p=magazzino-stampa');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'Giacenza del materiale') && substr_count($r['corpo'], '<tr>') === 5 && str_contains($r['corpo'], '<tr class="totale">'),
        'stampa della giacenza: 4 righe, l\'intestazione e il totale', $esito);
    verifica(!str_contains($r['corpo'], 'gic-barra') && str_contains($r['corpo'], 'assets/js/stampa.js'), '...senza il menu, con lo script di stampa in un file (CSP)', $esito);

    // ------------------------------------------------------------------
    echo "\n6. Eliminazioni protette (R-MAG-2)\n";
    $r = $admin->post('index.php?p=articolo&codice=CRDSTT0602024', ['azione' => 'elimina']);
    verifica(str_contains(testo($r), "Impossibile eliminare l'articolo CRDSTT0602024: ha 4 movimenti"), 'articolo con movimenti (3 carico/scarico + 1 consegna): non si elimina', $esito);
    $idCasco = (string) $uno("SELECT id_carico_scarico_materiale FROM carico_scarico_magazzino WHERE codice_articolo = 'CASCO-01'");
    $admin->post('index.php?p=articolo&codice=CASCO-01', ['azione' => 'elimina-movimento', 'id' => $idCasco]);
    verifica((int) $uno("SELECT COUNT(*) FROM carico_scarico_magazzino WHERE codice_articolo = 'CASCO-01'") === 0, 'movimento eliminato', $esito);
    $r = $admin->post('index.php?p=articolo&codice=CASCO-01', ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM materiale WHERE codice_articolo = 'CASCO-01'") === 0, 'senza movimenti: eliminato', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CASCO-01');
    verifica($r['stato'] === 404, 'articolo eliminato: 404', $esito);

    // ------------------------------------------------------------------
    echo "\n7. Magazzinieri (R-MAG-1)\n";
    $r = $admin->get('index.php?p=magazzinieri');
    verifica(str_contains($r['corpo'], 'Rossi, Mario') && !str_contains($r['corpo'], '<option value="1">'), 'Rossi è magazziniere e non è fra i soci proponibili', $esito);
    verifica(str_contains($r['corpo'], '<option value="2">Bianchi, Anna') && !str_contains($r['corpo'], '<option value="3">'), 'si propongono solo soci attivi (non Verdi)', $esito);
    $r = $admin->post('index.php?p=magazzinieri', ['azione' => 'crea', 'id_socio' => '3']);
    verifica(str_contains(testo($r), 'Il socio non è attivo: riattivalo prima'), 'R-MAG-1: socio non attivo rifiutato anche con una POST diretta', $esito);
    $r = $admin->post('index.php?p=magazzinieri', ['azione' => 'crea', 'id_socio' => '1']);
    verifica(str_contains(testo($r), 'già un magazziniere'), 'stesso socio due volte: rifiutato', $esito);
    $admin->post('index.php?p=magazzinieri', ['azione' => 'disattiva', 'id' => '50']);
    verifica((int) $uno('SELECT attivo FROM magazzinieri WHERE id_magazziniere = 50') === 0, 'segnato non attivo', $esito);
    $r = $admin->get('index.php?p=magazzinieri');
    verifica(!str_contains($r['corpo'], 'Rossi, Mario'), 'l\'elenco di serie mostra solo gli attivi', $esito);
    $db->exec('UPDATE soci SET attivo = 0 WHERE id_socio = 1');
    $r = $admin->post('index.php?p=magazzinieri', ['azione' => 'riattiva', 'id' => '50']);
    verifica(str_contains(testo($r), 'Il socio non è attivo'), 'R-MAG-1: non si riattiva il magazziniere di un socio non attivo', $esito);
    $db->exec('UPDATE soci SET attivo = 1 WHERE id_socio = 1');
    $admin->post('index.php?p=magazzinieri', ['azione' => 'riattiva', 'id' => '50']);
    verifica((int) $uno('SELECT attivo FROM magazzinieri WHERE id_magazziniere = 50') === 1, 'socio di nuovo attivo: si riattiva', $esito);
    $r = $admin->post('index.php?p=magazzinieri', ['azione' => 'elimina', 'id' => '50']);
    verifica(str_contains(testo($r), 'collegato ad attività o trasferimenti') && str_contains($r['corpo'], 'value="disattiva"'),
        'magazziniere in un trasferimento: non si elimina, si propone «non attivo»', $esito);

    // ------------------------------------------------------------------
    echo "\n8. Permessi di magazzino\n";
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'anna@prova.it', 'ruolo' => 'utente']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => Browser::passwordTemporanea($r['corpo'])]);
    $anna->get('index.php?p=cambia-password');
    $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Nuova-1', 'conferma' => 'Anna-Nuova-1']);

    $r = $anna->get('index.php?p=magazzino');
    verifica($r['stato'] === 200 && str_contains(testo($r), '3 articoli'), 'un utente vede l\'inventario', $esito);
    verifica(!str_contains($r['corpo'], 'p=articolo-modulo') && !str_contains($r['corpo'], 'p=tipologie'), '...senza «Nuovo articolo» e senza Tipologie nel menu', $esito);
    $r = $anna->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(!str_contains($r['corpo'], 'Registra movimento') && !str_contains($r['corpo'], 'value="elimina"'), 'scheda articolo in sola lettura', $esito);
    $r = $anna->get('index.php?p=articolo-modulo');
    verifica($r['stato'] === 403, 'modulo articolo: 403', $esito, "stato {$r['stato']}");
    $r = $anna->post('index.php?p=movimento', $mov);
    verifica($r['stato'] === 403 && (int) $uno('SELECT COUNT(*) FROM carico_scarico_magazzino') === 4, 'POST di un movimento: 403, niente scritto', $esito);
    $r = $anna->post('index.php?p=articolo&codice=MSCALLPSG2020', ['azione' => 'elimina-movimento',
        'id' => (string) $uno("SELECT id_carico_scarico_materiale FROM carico_scarico_magazzino WHERE codice_articolo = 'MSCALLPSG2020'")]);
    verifica($r['stato'] === 403 && (int) $uno("SELECT COUNT(*) FROM carico_scarico_magazzino WHERE codice_articolo = 'MSCALLPSG2020'") === 1, 'POST di eliminazione di un movimento: 403', $esito);
    $r = $anna->get('index.php?p=tipologie');
    verifica($r['stato'] === 403, 'tipologie: 403', $esito);
    $r = $anna->get('index.php?p=magazzinieri');
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'Nuovo magazziniere'), 'magazzinieri: leggibili, senza pulsanti da admin', $esito);
    $r = $anna->post('index.php?p=magazzinieri', ['azione' => 'crea', 'id_socio' => '2']);
    verifica($r['stato'] === 403 && (int) $uno('SELECT COUNT(*) FROM magazzinieri WHERE id_socio = 2') === 0, '...e non se ne crea uno con una POST diretta', $esito);

    $admin->post('index.php?p=magazzinieri', ['azione' => 'crea', 'id_socio' => '2']);
    $r = $anna->get('index.php?p=articolo&codice=CRDSTT0602024');
    verifica(str_contains($r['corpo'], 'Registra movimento') && str_contains($r['corpo'], 'Modifica articolo'), 'diventata magazziniera: subito i pulsanti di articoli e movimenti', $esito);
    $r = $anna->post('index.php?p=movimento', ['pezzi' => '1'] + $mov);
    verifica($r['stato'] === 302, '...e registra un carico', $esito);
    $r = $anna->get('index.php?p=tipologie');
    verifica($r['stato'] === 403, '...ma le tipologie restano agli admin (livello «admin»)', $esito);
    $db->exec("UPDATE configurazione_permessi SET livello = 'tutti' WHERE chiave = 'tipi_articolo'");
    $r = $anna->get('index.php?p=tipologie');
    verifica($r['stato'] === 200 && preg_match('/aria-current="page"\s+href="index\.php\?p=tipologie"/', $r['corpo']) === 1, 'livello «tutti»: la pagina Tipologie si apre ed entra nel menu', $esito);

    // ------------------------------------------------------------------
    echo "\n9. Rottamazione (R-MAG-6)\n";
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione)
               SELECT 'ROT-1', codice_tipologia, 'Prova', 2010 FROM tipologia_materiale LIMIT 1");
    $rot = static fn(): int => (int) $uno("SELECT rottamato FROM materiale WHERE codice_articolo = 'ROT-1'");
    $giac = static fn(): int => (int) $uno("SELECT COALESCE(SUM(numero_per_giacenza), 0) FROM carico_scarico_magazzino WHERE codice_articolo = 'ROT-1'");
    $url = 'index.php?p=articolo&codice=ROT-1';
    $carico = ['codice_articolo' => 'ROT-1', 'pezzi' => '5'] + $mov;
    $admin->post('index.php?p=movimento', $carico);
    verifica($giac() === 5, 'articolo di prova con 5 pezzi', $esito);
    $db->exec("INSERT INTO trasferimento_materiale_progetto (id_trasferimento_materiale_progetto, id_progetto, id_socio)
               SELECT 'rot-t', id_progetto, 1 FROM progetti LIMIT 1");
    if ((int) $uno("SELECT COUNT(*) FROM trasferimento_materiale_progetto WHERE id_trasferimento_materiale_progetto = 'rot-t'") === 0) {
        $db->exec("INSERT INTO progetti (id_progetto, data_compilazione, descrizione_progetto, data_inizio_progetto) VALUES ('rot-p', CURDATE(), 'Rot', CURDATE())");
        $db->exec("INSERT INTO trasferimento_materiale_progetto (id_trasferimento_materiale_progetto, id_progetto, id_socio) VALUES ('rot-t', 'rot-p', 1)");
    }
    $db->exec("INSERT INTO dettaglio_trasferimento_progetti (id_dettaglio_progetto, id_trasferimento_materiale_progetto, data_trasferimento_materiale, ingresso_uscita, codice_articolo, pezzi_consegnati)
               SELECT 'rot-d', 'rot-t', CURDATE(), 'consegna', 'ROT-1', 2");
    $dati = ['azione' => 'rottama', 'data' => date('Y-m-d'), 'motivo' => 'scaduto', 'nota' => ''];
    $r = $admin->post($url, $dati);
    verifica(str_contains(testo($r), '2 pezzi in giro') && $rot() === 0 && $giac() === 5, 'con pezzi in giro non si rottama', $esito);
    $db->exec("DELETE FROM dettaglio_trasferimento_progetti WHERE id_dettaglio_progetto = 'rot-d'");
    $r = $admin->post($url, ['motivo' => ''] + $dati);
    verifica(str_contains(testo($r), 'Indica il motivo dello scarico') && $rot() === 0 && $giac() === 5, 'senza motivo: niente scarico e niente segno', $esito);
    $r = $admin->post($url, $dati);
    verifica($r['stato'] === 302 && $rot() === 1 && $giac() === 0
          && $uno("SELECT motivo_scarico FROM carico_scarico_magazzino WHERE codice_articolo = 'ROT-1' AND carico_scarico = 'Scarico'") === 'scaduto', 'rottamato, con lo scarico dei 5 pezzi', $esito);
    $r = $admin->get($url);
    verifica(str_contains($r['corpo'], '>Rottamato</span>') && str_contains($r['corpo'], 'data-gic="rimetti-in-uso"') && !str_contains($r['corpo'], 'data-gic="rottama"'), 'la scheda lo mostra e propone di rimetterlo in uso', $esito);
    $r = $admin->get('index.php?p=magazzino&rottamato=rottamati');
    verifica(str_contains($r['corpo'], 'data-articolo="ROT-1"') && substr_count($r['corpo'], 'data-articolo=') === (int) $uno('SELECT COUNT(*) FROM materiale WHERE rottamato = 1'), 'il filtro «Solo rottamati» lo trova', $esito);
    $r = $admin->post('index.php?p=movimento', $carico);
    verifica(str_contains(testo($r), 'rimettilo prima in uso') && $giac() === 0, 'un rottamato non si ricarica', $esito);
    $r = $admin->post($url, $dati);
    verifica(str_contains(testo($r), 'già rottamato'), 'rottamare due volte: rifiutato', $esito);
    $db->exec("UPDATE configurazione_permessi SET livello = 'admin' WHERE chiave = 'articoli'");
    $anna->get('index.php?p=magazzino');
    verifica($anna->post($url, ['azione' => 'rimetti-in-uso'])['stato'] === 403 && $rot() === 1, 'chi non gestisce gli articoli: 403', $esito);
    $r = $admin->post($url, ['azione' => 'rimetti-in-uso']);
    verifica($r['stato'] === 302 && $rot() === 0 && $giac() === 0, 'rimesso in uso; lo scarico resta', $esito);
    $r = $admin->post($url, ['azione' => 'rottama']);
    verifica($r['stato'] === 302 && $rot() === 1, 'senza giacenza si rottama senza motivo', $esito);
    // ------------------------------------------------------------------
    echo "\n10. Articolo nuovo con i pezzi (R-MAG-7)\n";
    $con = ['codice_articolo' => 'NUOVO-1', 'codice_tipologia' => 'DPICSC', 'anno_fabbricazione' => date('Y'), 'pezzi' => '8', 'data_carico' => date('Y-m-d')] + $corda;
    $c = static fn(string $cod): string => (string) $uno("SELECT CONCAT((SELECT COUNT(*) FROM materiale WHERE codice_articolo = '$cod'), ':', (SELECT COALESCE(SUM(numero_per_giacenza), 0) FROM carico_scarico_magazzino WHERE codice_articolo = '$cod'))");
    $r = $admin->get('index.php?p=articolo-modulo');
    verifica(str_contains($r['corpo'], 'name="pezzi"') && str_contains($r['corpo'], 'name="data_carico" value="' . date('Y-m-d') . '"'), 'il modulo chiede i pezzi, con la data di oggi', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', ['pezzi' => 'otto'] + $con);
    verifica(str_contains(testo($r), 'numero di pezzi') && str_contains($r['corpo'], 'value="otto"') && $c('NUOVO-1') === '0:0', 'pezzi sbagliati: non si crea nemmeno l\'articolo, i campi restano', $esito, $c('NUOVO-1'));
    $r = $admin->post('index.php?p=articolo-modulo', ['data_carico' => ''] + $con);
    verifica(str_contains(testo($r), 'data è obbligatoria') && $c('NUOVO-1') === '0:0', 'pezzi senza data: idem', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', $con);
    verifica(codiceDa($r) === 'NUOVO-1' && $c('NUOVO-1') === '1:8' && str_contains(testo($admin->get('index.php?p=articolo&codice=NUOVO-1')), 'creato, con 8 pezzi in magazzino'), 'articolo e carico insieme', $esito, $c('NUOVO-1'));
    $r = $admin->post('index.php?p=articolo-modulo', $con);
    verifica(str_contains(testo($r), 'registra un carico dalla sua scheda') && $c('NUOVO-1') === '1:8', 'articolo già presente: niente carico doppio', $esito);
    $r = $admin->post('index.php?p=articolo-modulo', ['codice_articolo' => 'NUOVO-2', 'pezzi' => ''] + $con);
    verifica($c('NUOVO-2') === '1:0', 'senza pezzi: solo l\'articolo', $esito);
    verifica(!str_contains($admin->get('index.php?p=articolo-modulo&codice=NUOVO-1')['corpo'], 'name="pezzi"'), 'in modifica i pezzi non si chiedono', $esito);
    $db->exec("UPDATE configurazione_permessi SET livello = 'tutti' WHERE chiave = 'articoli'");
    $db->exec("UPDATE configurazione_permessi SET livello = 'admin' WHERE chiave = 'carico_scarico'");
    $r = $anna->get('index.php?p=articolo-modulo');
    $anna->post('index.php?p=articolo-modulo', ['codice_articolo' => 'NUOVO-3'] + $con);
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'name="pezzi"') && $c('NUOVO-3') === '1:0', 'chi non registra i carichi crea solo l\'articolo, anche forzando il campo', $esito, $c('NUOVO-3'));
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
