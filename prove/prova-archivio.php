<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-archivio.php
 *  Descrizione ..: Prova dell'archivio documenti (R-ARCH-1…6) su un'istanza
 *                  vera: installa in una cartella e in un database
 *                  temporanei, carica, sposta e scarica file dal browser,
 *                  controlla le cartelle sul disco, poi cancella tutto.
 *  Versione .....: 0.19.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 *
 *  Uso: php prove/prova-archivio.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-archivio.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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

/** Un PDF minimo ma valido, diverso per ogni testo. */
function pdf(string $testo): string
{
    return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj 2 0 obj<</Type/Pages/Kids[]/Count 0>>endobj\n% $testo\ntrailer<</Root 1 0 R>>\n%%EOF\n";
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
               (1, '001', 'Mario', 'Rossi', 2000, 1), (2, '002', 'Anna', 'Bianchi', 2010, 1), (3, '003', 'Luca', 'Verdi', 2015, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    foreach ([['u-anna', 'anna', 2], ['u-luca', 'luca', 3]] as [$idU, $nome, $socio]) {
        $hash = password_hash('Socio-Prova-1', PASSWORD_DEFAULT);
        $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('$idU', '$nome@prova.it', '$hash', 'utente', $socio, 0)");
    }
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, modello, anno_fabbricazione) VALUES ('CRD-01', 'CRDSTT', 'Beal', 'Antipodes', 2020)");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Socio-Prova-1']);
    $luca = new Browser($base);
    $luca->get('index.php?p=login');
    $luca->post('index.php?p=login', ['email' => 'luca@prova.it', 'password' => 'Socio-Prova-1']);
    $disco = $cartella . '/dati/archivio';
    $id = static fn(string $titolo) => (string) $uno("SELECT id_documento FROM documenti WHERE titolo = " . $db->quote($titolo));
    $percorso = static fn(string $titolo) => (string) $uno("SELECT file_percorso FROM documenti WHERE titolo = " . $db->quote($titolo));
    $cart = static fn(string $codice) => (string) $uno("SELECT id_cartella FROM archivio_cartelle WHERE codice = " . $db->quote($codice));

    // ------------------------------------------------------------------
    echo "\n1. L'archivio e le cartelle\n";
    $r = $anna->get('index.php?p=archivio');
    verifica($r['stato'] === 200 && preg_match('/href="index\.php\?p=archivio"/', $r['corpo']) === 1 && substr_count($r['corpo'], 'data-cartella=') === 8,
        'ogni socio apre l\'archivio dal menu: 8 cartelle pronte', $esito);
    verifica(!str_contains($r['corpo'], 'p=archivio-cartelle') && !str_contains($r['corpo'], 'data-gic="zip"'), '...ma cartelle e ZIP sono degli admin', $esito);
    verifica($anna->get('index.php?p=archivio-cartelle')['stato'] === 403 && $anna->get('index.php?p=archivio-zip')['stato'] === 403, '...anche dall\'indirizzo: 403', $esito);
    $admin->get('index.php?p=archivio-cartelle');
    $r = $admin->post('index.php?p=archivio-cartelle', ['nome' => 'Scuola di speleologia', 'codice' => '']);
    verifica($r['stato'] === 302 && $cart('scuola-di-speleologia') !== '', 'nuova cartella: il codice viene dal nome', $esito, errore($r));
    $r = $admin->post('index.php?p=archivio-cartelle', ['nome' => 'X', 'codice' => 'Con Spazi']);
    verifica(str_contains(errore($r), 'solo lettere minuscole'), 'codice non valido: rifiutato', $esito, errore($r));
    $r = $admin->post('index.php?p=archivio-cartelle', ['id_cartella' => $cart('scuola-di-speleologia'), 'nome' => 'Scuola', 'posizione' => '9']);
    verifica($uno("SELECT CONCAT(nome, '|', codice) FROM archivio_cartelle WHERE id_cartella = " . $cart('scuola-di-speleologia')) === 'Scuola|scuola-di-speleologia',
        'rinominata: il codice (la cartella sul disco) resta', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Caricare (R-ARCH-3, R-ARCH-5)\n";
    $admin->get('index.php?p=documento-modulo');
    $campi = ['azione' => 'salva', 'titolo' => 'Verbale assemblea di marzo', 'id_cartella' => $cart('verbali'), 'data_documento' => '2025-03-10',
              'anno' => '', 'descrizione' => 'Approvazione del bilancio', 'visibilita' => '', 'collegamento' => '', 'rif_tipo' => '', 'rif_id' => ''];
    $r = $admin->postFile('index.php?p=documento-modulo', $campi, 'file', 'verbale.pdf', pdf('uno'), 'application/pdf');
    $p = $percorso('Verbale assemblea di marzo');
    verifica($r['stato'] === 302 && preg_match('~^verbali/2025/verbale-assemblea-di-marzo-[0-9a-f]{8}\.pdf$~', $p) === 1 && is_file("$disco/$p"),
        "il file va in verbali/2025/ con il nome dal titolo: $p", $esito, errore($r));
    verifica(file_get_contents("$disco/$p") === pdf('uno') && $uno("SELECT CONCAT(anno, visibilita, nome_originale) FROM documenti WHERE titolo = 'Verbale assemblea di marzo'") === '2025sociverbale.pdf',
        '...contenuto intatto, anno dalla data, per tutti i soci', $esito);
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Copia'] + $campi, 'file', 'altro.pdf', pdf('uno'), 'application/pdf');
    verifica(str_contains(errore($r), 'già nell\'archivio: «Verbale assemblea di marzo»'), 'lo stesso file due volte: rifiutato, dice dov\'è', $esito, errore($r));
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Script'] + $campi, 'file', 'x.php', '<?php echo 1;', 'text/plain');
    verifica(str_contains(errore($r), 'Tipo di file non ammesso (.php)'), 'un .php: rifiutato', $esito, errore($r));
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Finto'] + $campi, 'file', 'x.pdf', "<?php system('x'); ?>", 'application/pdf');
    verifica(str_contains(errore($r), 'non è ammesso'), 'PHP travestito da PDF: rifiutato', $esito, errore($r));
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Finto'] + $campi, 'file', 'x.pdf', 'testo qualunque', 'application/pdf');
    verifica(str_contains(errore($r), 'non corrisponde a un file .pdf'), 'un .pdf che non è un PDF: rifiutato', $esito, errore($r));
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Pagina'] + $campi, 'file', 'x.txt', "<html><script>alert(1)</script>", 'text/plain');
    verifica(str_contains(errore($r), 'non è ammesso'), 'una pagina web travestita da testo: rifiutata', $esito, errore($r));
    $r = $admin->post('index.php?p=documento-modulo', ['titolo' => 'Vuoto'] + $campi);
    verifica(str_contains(errore($r), 'Carica un file o indica un collegamento'), 'senza file né collegamento: rifiutato', $esito, errore($r));
    $r = $admin->post('index.php?p=documento-modulo', ['titolo' => 'Link', 'collegamento' => 'javascript:alert(1)'] + $campi);
    verifica(str_contains(errore($r), 'http:// o https://'), 'collegamento non web: rifiutato', $esito, errore($r));
    $r = $admin->post('index.php?p=documento-modulo', ['titolo' => 'Statuto su Drive', 'id_cartella' => $cart('statuto'), 'data_documento' => '', 'anno' => '2019',
        'collegamento' => 'https://drive.google.com/file/d/abc/view'] + $campi);
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(anno, collegamento) FROM documenti WHERE titolo = 'Statuto su Drive' AND file_percorso IS NULL") === '2019https://drive.google.com/file/d/abc/view',
        'solo il collegamento esterno (Google Drive): accettato', $esito, errore($r));
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Bilancio 2025', 'id_cartella' => $cart('contabilita'), 'data_documento' => '2026-04-30'] + $campi, 'file', 'bilancio.pdf', pdf('bilancio'), 'application/pdf');
    verifica($r['stato'] === 302 && $uno("SELECT visibilita FROM documenti WHERE titolo = 'Bilancio 2025'") === 'admin', 'nella cartella riservata nasce «solo admin»', $esito, errore($r));
    $r = $admin->postFile('index.php?p=documento-modulo', ['titolo' => 'Rilievo grotta', 'id_cartella' => $cart('attivita'), 'anno' => '2024'] + $campi, 'file', 'rilievo.th', "survey grotta\nendsurvey\n", 'text/plain');
    verifica($r['stato'] === 302 && str_ends_with($percorso('Rilievo grotta'), '.th'), 'un rilievo Therion (.th): accettato', $esito, errore($r));

    // ------------------------------------------------------------------
    echo "\n3. Chi vede cosa (R-ARCH-2)\n";
    $r = $anna->get('index.php?p=archivio');
    verifica(str_contains(testo($r), 'Verbale assemblea di marzo') && !str_contains(testo($r), 'Bilancio 2025'), 'Anna vede il verbale, non il documento riservato', $esito);
    $r = $anna->get('index.php?p=documento-file&id=' . $id('Verbale assemblea di marzo'));
    verifica($r['stato'] === 200 && $r['corpo'] === pdf('uno') && str_contains($r['intestazioni'], 'Content-Type: application/pdf') && str_contains($r['intestazioni'], 'Content-Disposition: inline')
          && str_contains($r['intestazioni'], 'X-Content-Type-Options: nosniff') && str_contains($r['intestazioni'], 'sandbox'), '...il PDF si apre nel browser, protetto', $esito, $r['intestazioni']);
    $r = $anna->get('index.php?p=documento-file&id=' . $id('Rilievo grotta'));
    verifica(str_contains($r['intestazioni'], 'Content-Disposition: attachment') && str_contains($r['intestazioni'], 'rilievo.th'), 'il resto si scarica, col nome originale', $esito, $r['intestazioni']);
    verifica($anna->get('index.php?p=documento-file&id=' . $id('Bilancio 2025'))['stato'] === 404, 'il riservato, dall\'indirizzo: 404', $esito);
    $r = $anna->get('index.php?p=archivio&testo=marzo');
    verifica(str_contains(testo($r), 'Verbale assemblea di marzo') && str_contains(testo($r), '1 documenti'), 'ricerca nel titolo', $esito);
    $r = $anna->get('index.php?p=archivio&testo=Approvazione');
    verifica(str_contains(testo($r), '3 documenti') && !str_contains(testo($r), 'Bilancio 2025'), '...e nella descrizione, senza i riservati', $esito);
    $r = $admin->get('index.php?p=archivio&anno=2024');
    verifica(str_contains(testo($r), 'Rilievo grotta') && str_contains(testo($r), '1 documenti') && str_contains($r['corpo'], 'archivio/attivita/2024/'), 'filtro per anno; l\'admin vede dove sta il file', $esito);

    // ------------------------------------------------------------------
    echo "\n4. Spostare e sostituire\n";
    $vecchio = $percorso('Verbale assemblea di marzo');
    $admin->get('index.php?p=documento-modulo&id=' . $id('Verbale assemblea di marzo'));
    $r = $admin->post('index.php?p=documento-modulo&id=' . $id('Verbale assemblea di marzo'), ['titolo' => 'Verbale assemblea 10 marzo', 'id_cartella' => $cart('statuto'), 'data_documento' => '2025-03-10'] + $campi);
    $nuovo = $percorso('Verbale assemblea 10 marzo');
    clearstatcache();
    verifica($r['stato'] === 302 && str_starts_with($nuovo, 'statuto/2025/verbale-assemblea-10-marzo-') && is_file("$disco/$nuovo") && !is_file("$disco/$vecchio"),
        "cambiati titolo e cartella: il file si sposta in $nuovo", $esito, errore($r));
    verifica(!is_dir("$disco/verbali/2025"), '...e la cartella rimasta vuota sparisce', $esito);
    $r = $admin->postFile('index.php?p=documento-modulo&id=' . $id('Verbale assemblea 10 marzo'), ['titolo' => 'Verbale assemblea 10 marzo', 'id_cartella' => $cart('statuto'), 'data_documento' => '2025-03-10'] + $campi,
        'file', 'verbale-firmato.pdf', pdf('firmato'), 'application/pdf');
    $sost = $percorso('Verbale assemblea 10 marzo');
    clearstatcache();
    verifica($r['stato'] === 302 && $sost !== $nuovo && !is_file("$disco/$nuovo") && file_get_contents("$disco/$sost") === pdf('firmato')
          && $uno("SELECT nome_originale FROM documenti WHERE titolo = 'Verbale assemblea 10 marzo'") === 'verbale-firmato.pdf', 'file sostituito: il vecchio si cancella', $esito, errore($r));

    // ------------------------------------------------------------------
    echo "\n5. Documenti collegati e del socio (R-ARCH-4, R-ARCH-6)\n";
    $r = $admin->get('index.php?p=socio&id=3');
    verifica(str_contains($r['corpo'], 'data-gic="documenti-collegati"') && str_contains($r['corpo'], 'rif_tipo=socio&amp;rif_id=3'), 'scheda del socio: riquadro Documenti con «Aggiungi»', $esito);
    $admin->get('index.php?p=documento-modulo&rif_tipo=socio&rif_id=3');
    $r = $admin->postFile('index.php?p=documento-modulo&rif_tipo=socio&rif_id=3', ['titolo' => 'Certificato medico Luca', 'id_cartella' => $cart('soci'), 'data_documento' => '2026-01-15', 'visibilita' => 'soci', 'rif_tipo' => 'socio', 'rif_id' => '3'] + $campi,
        'file', 'certificato.pdf', pdf('luca'), 'application/pdf');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=socio&id=3') && $uno("SELECT CONCAT(rif_tipo, rif_id, visibilita) FROM documenti WHERE titolo = 'Certificato medico Luca'") === 'socio3admin',
        'collegato a un socio: si torna alla scheda, e resta riservato anche se chiesto «per tutti»', $esito, errore($r));
    $r = $luca->get('index.php?p=socio&id=3');
    verifica(str_contains(testo($r), 'Certificato medico Luca') && $luca->get('index.php?p=documento-file&id=' . $id('Certificato medico Luca'))['stato'] === 200, 'Luca lo vede nella sua scheda e lo apre', $esito);
    verifica(!str_contains(testo($anna->get('index.php?p=archivio&cartella=' . $cart('soci'))), 'Certificato medico Luca') && $anna->get('index.php?p=documento-file&id=' . $id('Certificato medico Luca'))['stato'] === 404,
        'Anna no', $esito);
    $anna->get('index.php?p=documento-modulo');
    $r = $anna->postFile('index.php?p=documento-modulo', ['titolo' => 'Autocertificazione Anna', 'id_cartella' => $cart('soci'), 'visibilita' => 'soci', 'rif_tipo' => 'socio', 'rif_id' => '3'] + $campi,
        'file', 'autocert.pdf', pdf('anna'), 'application/pdf');
    verifica($r['stato'] === 302 && $uno("SELECT CONCAT(rif_tipo, rif_id, visibilita, caricato_da) FROM documenti WHERE titolo = 'Autocertificazione Anna'") === 'socio2adminu-anna',
        'Anna carica un suo documento: va sulla sua scheda, riservato, anche se prova a legarlo a Luca', $esito, errore($r));
    verifica($anna->get('index.php?p=documento-modulo&id=' . $id('Autocertificazione Anna'))['stato'] === 200
          && $anna->get('index.php?p=documento-modulo&id=' . $id('Verbale assemblea 10 marzo'))['stato'] === 403, '...lo modifica; i documenti del gruppo no', $esito);
    verifica($luca->get('index.php?p=documento-modulo&id=' . $id('Certificato medico Luca'))['stato'] === 403, 'Luca non modifica ciò che ha caricato l\'admin sulla sua scheda', $esito);
    $admin->get('index.php?p=socio&id=3');
    $r = $admin->post('index.php?p=socio&id=3', ['azione' => 'elimina']);
    verifica(str_contains(testo($admin->get('index.php?p=socio&id=3')) . errore($r), 'ha 1 documenti nell\'archivio') && (int) $uno('SELECT COUNT(*) FROM soci WHERE id_socio = 3') === 1,
        'un socio con documenti non si elimina', $esito, errore($r));
    $admin->get('index.php?p=documento-modulo&rif_tipo=articolo&rif_id=CRD-01');
    $r = $admin->postFile('index.php?p=documento-modulo&rif_tipo=articolo&rif_id=CRD-01', ['titolo' => 'Scheda tecnica Antipodes', 'id_cartella' => $cart('materiale'), 'rif_tipo' => 'articolo', 'rif_id' => 'CRD-01'] + $campi,
        'file', 'scheda.pdf', pdf('scheda'), 'application/pdf');
    verifica($r['stato'] === 302 && str_contains(testo($anna->get('index.php?p=articolo&codice=CRD-01')), 'Scheda tecnica Antipodes'), 'scheda tecnica collegata all\'articolo: la vedono tutti', $esito, errore($r));
    $r = $admin->post('index.php?p=articolo&codice=CRD-01', ['azione' => 'elimina']);
    verifica(str_contains(errore($r), 'ha 1 documenti nell\'archivio'), 'un articolo con documenti non si elimina', $esito, errore($r));
    $r = $admin->post('index.php?p=documento-modulo', ['titolo' => 'Fantasma', 'collegamento' => 'https://x.it', 'rif_tipo' => 'socio', 'rif_id' => '99'] + $campi);
    verifica(str_contains(errore($r), 'non esiste'), 'collegamento a un socio inesistente: rifiutato', $esito, errore($r));

    // ------------------------------------------------------------------
    echo "\n6. ZIP, eliminazione, cartelle\n";
    $r = $admin->get('index.php?p=archivio-zip');
    $zipFile = tempnam(sys_get_temp_dir(), 'z');
    file_put_contents($zipFile, $r['corpo']);
    $zip = new ZipArchive();
    $aperto = $zip->open($zipFile) === true;
    verifica($aperto && $zip->locateName('archivio/indice.csv') !== false && $zip->locateName('archivio/' . $percorso('Rilievo grotta')) !== false
          && $zip->getFromName('archivio/' . $percorso('Verbale assemblea 10 marzo')) === pdf('firmato'), 'ZIP: le stesse cartelle del disco, più indice.csv', $esito);
    verifica($aperto && str_contains((string) $zip->getFromName('archivio/indice.csv'), 'Statuto su Drive') && str_contains((string) $zip->getFromName('archivio/indice.csv'), 'https://drive.google.com'),
        '...l\'indice elenca anche i documenti con il solo collegamento', $esito);
    if ($aperto) {
        $zip->close();
    }
    @unlink($zipFile);
    $p = $percorso('Rilievo grotta');
    clearstatcache();
    $admin->get('index.php?p=documento-modulo&id=' . $id('Rilievo grotta'));
    $r = $admin->post('index.php?p=documento-modulo&id=' . $id('Rilievo grotta'), ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && $id('Rilievo grotta') === '' && !is_file("$disco/$p") && !is_dir("$disco/attivita"), 'eliminato: via la scheda, il file e le cartelle vuote', $esito, errore($r));
    $admin->get('index.php?p=archivio-cartelle');
    $r = $admin->post('index.php?p=archivio-cartelle', ['azione' => 'elimina', 'id_cartella' => $cart('statuto')]);
    verifica(str_contains(errore($r), 'contiene 2 documenti'), 'una cartella con documenti non si elimina', $esito, errore($r));
    $r = $admin->post('index.php?p=archivio-cartelle', ['azione' => 'elimina', 'id_cartella' => $cart('scuola-di-speleologia')]);
    verifica($r['stato'] === 302 && $cart('scuola-di-speleologia') === '', '...una vuota sì', $esito, errore($r));
    verifica(is_file($cartella . '/dati/.htaccess') && str_contains((string) file_get_contents($cartella . '/dati/.htaccess'), 'Require all denied'), 'dati/ resta chiusa all\'accesso diretto dal web', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
