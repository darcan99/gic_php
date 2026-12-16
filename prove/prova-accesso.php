<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-accesso.php
 *  Descrizione ..: Prova via HTTP di installazione, accesso, password,
 *                  utenze e permessi. Prova il GESTO, non le classi: copia
 *                  l'applicativo in una cartella usa e getta sotto la radice
 *                  web, lo installa dal browser su un database usa e getta, e
 *                  lo usa come lo userebbe una persona.
 *
 *                  Uso:
 *                    php prove/prova-accesso.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *                  Esempio con XAMPP:
 *                    php prove/prova-accesso.php C:/xampp/htdocs http://localhost 127.0.0.1 3306 root
 *
 *                  Alla fine cancella la copia e il database, anche se una
 *                  prova fallisce. Mai contro un server di produzione.
 *  Versione .....: 0.2.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}
[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-accesso.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

require __DIR__ . '/Browser.php';
require dirname(__DIR__) . '/app/lib/Freno.php';   // solo per leggere la soglia

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function verifica(bool $condizione, string $titolo, array &$esito, string $dettaglio = ''): void
{
    if ($condizione) {
        $esito['ok']++;
        echo "  ok    $titolo\n";
    } else {
        $esito['ko']++;
        echo "  FALLITA  $titolo" . ($dettaglio !== '' ? "\n          $dettaglio" : '') . "\n";
    }
}

/** Copia l'applicativo, senza .git e senza un eventuale config.php locale. */
function copia(string $da, string $a): void
{
    mkdir($a, 0777, true);
    foreach (scandir($da) as $voce) {
        if (in_array($voce, ['.', '..', '.git', 'config.php'], true)) {
            continue;
        }
        is_dir("$da/$voce") ? copia("$da/$voce", "$a/$voce") : copy("$da/$voce", "$a/$voce");
    }
}

function elimina(string $percorso): void
{
    if (is_dir($percorso)) {
        foreach (scandir($percorso) as $voce) {
            if ($voce !== '.' && $voce !== '..') {
                elimina("$percorso/$voce");
            }
        }
        rmdir($percorso);
    } elseif (is_file($percorso)) {
        unlink($percorso);
    }
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    copia(dirname(__DIR__), $cartella);
    echo "Istanza di prova: $base\n";

    // ------------------------------------------------------------------
    echo "\n1. Installazione\n";
    $admin = new Browser($base);
    $r = $admin->get('index.php');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'installa.php'), 'senza config.php si va all\'installazione', $esito);

    $r = $admin->get('installa.php');
    $campi = ['host' => $dbHost, 'porta' => $dbPorta, 'nome' => $sigla, 'utente' => $dbUtente,
              'password_db' => $dbPassword, 'nome_gruppo' => 'Gruppo Grotte Prova',
              'email' => 'admin@prova.it', 'password' => 'Admin-Prova-1', 'conferma' => 'Admin-Prova-1'];

    $r = $admin->post('installa.php', ['password' => 'corta', 'conferma' => 'corta'] + $campi);
    verifica(str_contains($r['corpo'], 'almeno 8 caratteri'), 'password dell\'admin troppo corta: rifiutata', $esito);
    $tabelle = (int) $server->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$sigla'")->fetchColumn();
    verifica($tabelle === 0, '...e il database non è stato toccato', $esito, "tabelle: $tabelle");

    $r = $admin->post('installa.php', ['password_db' => 'sbagliata-di-sicuro'] + $campi);
    verifica(str_contains($r['corpo'], 'Connessione al database non riuscita') && !str_contains($r['corpo'], 'sbagliata-di-sicuro'),
        'credenziali del database sbagliate: messaggio chiaro, password non ripetuta', $esito);

    $r = $admin->post('installa.php', $campi);
    verifica(str_contains($r['corpo'], 'Installazione completata'), 'installazione riuscita', $esito, substr(strip_tags($r['corpo']), 0, 300));
    verifica(is_file("$cartella/config.php"), 'config.php scritto', $esito);

    $r = $admin->get('installa.php');
    verifica($r['stato'] === 403, 'a installazione fatta, installa.php rifiuta', $esito, "stato {$r['stato']}");

    // ------------------------------------------------------------------
    echo "\n2. File che non si devono servire\n";
    foreach (['config.php', 'config.php.dist', 'app/lib/Auth.php', 'app/bootstrap.php', 'database/001_installazione.sql',
              'prove/prova-accesso.php', 'docs/ANALISI.md', 'README.md'] as $f) {
        $r = (new Browser($base))->get($f);
        verifica($r['stato'] === 403, "$f negato", $esito, "stato {$r['stato']}");
    }
    $r = (new Browser($base))->get('assets/vendor/bootstrap-5.3.8/css/bootstrap.min.css');
    verifica($r['stato'] === 200, 'i file di assets/ invece si servono', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Accesso\n";
    $r = $admin->get('index.php');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=login'), 'senza sessione si va al login', $esito);
    $r = $admin->get('index.php?p=login');
    verifica(str_contains($r['corpo'], 'Gruppo Grotte Prova'), 'il login mostra il nome del gruppo (policy 43)', $esito);
    verifica(str_contains($r['intestazioni'], "Content-Security-Policy: default-src 'self'"), 'intestazione CSP presente', $esito);

    $r = $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1', '_token' => 'falso'], false);
    verifica($r['stato'] === 403, 'login con gettone falso: 403', $esito, "stato {$r['stato']}");

    $r = $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'sbagliata']);
    verifica(str_contains($r['corpo'], 'Email o password non corrette'), 'password sbagliata: messaggio generico', $esito);
    $r = $admin->post('index.php?p=login', ['email' => 'nessuno@prova.it', 'password' => 'sbagliata']);
    verifica(str_contains($r['corpo'], 'Email o password non corrette'), 'email inesistente: STESSO messaggio', $esito);

    $r = $admin->post('index.php?p=login', ['email' => 'ADMIN@prova.it', 'password' => 'Admin-Prova-1']);
    verifica($r['stato'] === 302, 'login giusto (email in maiuscolo)', $esito, "stato {$r['stato']}");
    $r = $admin->get('index.php');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="permessi"'), 'pagina iniziale dopo l\'accesso', $esito);
    verifica(substr_count($r['corpo'], 'data-valore="si"') === 4, 'l\'admin ha tutti e 4 i permessi di magazzino', $esito);
    verifica(str_contains($r['corpo'], 'non è collegato a nessun socio'), 'avviso: admin non collegato a un socio', $esito);
    verifica(str_contains($r['corpo'], 'Codice sorgente (AGPL-3.0)'), 'collegamento al sorgente nel piede (AGPL)', $esito);

    // Due soci, come li creerà la pagina Soci quando ci sarà.
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione) VALUES (1, 'Mario', 'Rossi', 2001), (2, 'Anna', 'Bianchi', 2010), (3, 'Luca', 'Verdi', 2015)");
    $db->exec("INSERT INTO soci_riservati (id_socio, email) VALUES (2, 'anna@prova.it')");

    // ------------------------------------------------------------------
    echo "\n4. Utenze\n";
    $r = $admin->get('index.php?p=utenze');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'Bianchi, Anna'), 'l\'admin vede l\'elenco dei soci', $esito);
    verifica(str_contains($r['corpo'], 'value="anna@prova.it"'), 'l\'email proposta viene dai dati riservati del socio', $esito);

    $r = $admin->post('index.php?p=utenze', ['azione' => 'collega', 'id_socio' => '1']);
    verifica($r['stato'] === 302, 'l\'admin si collega al socio Rossi (F-27)', $esito);
    $collegato = $db->query("SELECT id_socio FROM utenti WHERE email = 'admin@prova.it'")->fetchColumn();
    verifica((int) $collegato === 1, '...e nel database risulta collegato', $esito);

    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'non-una-email', 'ruolo' => 'utente']);
    verifica(str_contains($r['corpo'], 'indirizzo email valido'), 'email non valida: rifiutata', $esito);
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'admin@prova.it', 'ruolo' => 'utente']);
    verifica(str_contains($r['corpo'], 'già usata'), 'email già usata da un\'altra utenza: rifiutata', $esito);
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'anna@prova.it', 'ruolo' => 'capo']);
    verifica(str_contains($r['corpo'], 'Ruolo non valido'), 'ruolo inventato: rifiutato', $esito);

    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'anna@prova.it', 'ruolo' => 'utente']);
    $temporanea = Browser::passwordTemporanea($r['corpo']);
    verifica(strlen($temporanea) === 12, 'utenza creata, password temporanea di 12 caratteri mostrata', $esito);
    verifica(!preg_match('/[0O1lI]/', $temporanea), '...senza caratteri che si confondono', $esito, $temporanea);
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'altra@prova.it', 'ruolo' => 'utente']);
    // L'apostrofo arriva codificato (&#039;): si cerca nel testo come lo legge chi guarda la pagina.
    verifica(str_contains(html_entity_decode($r['corpo'], ENT_QUOTES), 'ha già un\'utenza'), 'seconda utenza per lo stesso socio: rifiutata', $esito);

    $r = $admin->post('index.php?p=utenze', ['azione' => 'revoca', 'id_socio' => '1']);
    verifica(str_contains($r['corpo'], 'Non puoi revocare la tua utenza'), 'l\'admin non può revocare sé stesso', $esito);

    // ------------------------------------------------------------------
    echo "\n5. Primo accesso con password temporanea\n";
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $r = $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => $temporanea]);
    verifica($r['stato'] === 302, 'Anna entra con la temporanea', $esito);
    $r = $anna->get('index.php');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'cambia-password'), 'ogni pagina la rimanda al cambio password', $esito);
    $r = $anna->get('index.php?p=cambia-password');
    verifica(!str_contains($r['corpo'], 'name="attuale"'), 'il cambio obbligatorio non chiede la password attuale', $esito);
    $r = $anna->post('index.php?p=cambia-password', ['nuova' => 'corta', 'conferma' => 'corta']);
    verifica(str_contains($r['corpo'], 'almeno 8 caratteri'), 'nuova password corta: rifiutata', $esito);
    $r = $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Nuova-1', 'conferma' => 'Anna-Nuova-2']);
    verifica(str_contains($r['corpo'], 'non coincidono'), 'conferma diversa: rifiutata', $esito);
    $r = $anna->post('index.php?p=cambia-password', ['nuova' => str_repeat('à', 40), 'conferma' => str_repeat('à', 40)]);
    verifica(str_contains($r['corpo'], 'troppo lunga'), 'oltre 72 byte: rifiutata (bcrypt la troncherebbe)', $esito);
    $r = $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Nuova-1', 'conferma' => 'Anna-Nuova-1']);
    verifica($r['stato'] === 302, 'nuova password accettata', $esito);
    $r = $anna->get('index.php');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'Bianchi, Anna'), 'ora Anna arriva alla pagina iniziale', $esito);

    $r = $anna->get('index.php?p=cambia-password');
    verifica(str_contains($r['corpo'], 'name="attuale"'), 'il cambio facoltativo chiede la password attuale', $esito);
    $r = $anna->post('index.php?p=cambia-password', ['attuale' => 'sbagliata', 'nuova' => 'Anna-Terza-1', 'conferma' => 'Anna-Terza-1']);
    verifica(str_contains($r['corpo'], 'attuale non è corretta'), '...e la rifiuta se sbagliata', $esito);

    // ------------------------------------------------------------------
    echo "\n6. Permessi\n";
    $r = $anna->get('index.php');
    $no = substr_count($r['corpo'], 'data-valore="no"');
    verifica($no === 4, 'un utente normale non ha permessi di magazzino', $esito, "no: $no");
    $r = $anna->get('index.php?p=utenze');
    verifica($r['stato'] === 403, 'un utente normale non apre la pagina Utenze', $esito, "stato {$r['stato']}");
    $r = $anna->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '3', 'email' => 'luca@prova.it', 'ruolo' => 'admin']);
    $creata = (int) $db->query('SELECT COUNT(*) FROM utenti WHERE id_socio = 3')->fetchColumn();
    verifica($r['stato'] === 403 && $creata === 0, '...né crea utenze con una POST diretta', $esito, "stato {$r['stato']}, create $creata");

    $db->exec('INSERT INTO magazzinieri (id_socio) VALUES (2)');
    $r = $anna->get('index.php');
    verifica(str_contains($r['corpo'], 'data-permesso="articoli" data-valore="si"')
          && str_contains($r['corpo'], 'data-permesso="movimentazione" data-valore="si"'),
        'diventata magazziniera: articoli e movimentazione sì (livello admin_magazzinieri)', $esito);
    verifica(str_contains($r['corpo'], 'data-permesso="tipi_articolo" data-valore="no"'), '...tipi di articolo ancora no (livello admin)', $esito);

    $db->exec("UPDATE configurazione_permessi SET livello = 'tutti' WHERE chiave = 'tipi_articolo'");
    $db->exec('UPDATE magazzinieri SET attivo = 0 WHERE id_socio = 2');
    $r = $anna->get('index.php');
    verifica(str_contains($r['corpo'], 'data-permesso="tipi_articolo" data-valore="si"'), 'livello «tutti»: tipi di articolo sì per chiunque', $esito);
    verifica(str_contains($r['corpo'], 'data-permesso="articoli" data-valore="no"'), 'magazziniere disattivato: articoli torna no', $esito);

    $db->exec("UPDATE utenti SET ruolo = 'admin' WHERE email = 'anna@prova.it'");
    $r = $anna->get('index.php?p=utenze');
    verifica($r['stato'] === 200, 'promossa admin: la pagina Utenze si apre SUBITO, senza rientrare', $esito, "stato {$r['stato']}");
    $db->exec("UPDATE utenti SET ruolo = 'utente' WHERE email = 'anna@prova.it'");

    // ------------------------------------------------------------------
    echo "\n7. Reimpostazione e revoca\n";
    $r = $admin->post('index.php?p=utenze', ['azione' => 'reimposta', 'id_socio' => '2']);
    $seconda = Browser::passwordTemporanea($r['corpo']);
    verifica(strlen($seconda) === 12, 'l\'admin reimposta la password di Anna', $esito);
    $r = $anna->get('index.php');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=login'), 'la sessione aperta di Anna decade subito', $esito);
    $r = $anna->get('index.php?p=login');
    verifica(str_contains($r['corpo'], 'non è più valida'), '...e il login le dice perché', $esito);
    $r = $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Anna-Nuova-1']);
    verifica(str_contains($r['corpo'], 'non corrette'), 'la password vecchia non funziona più', $esito);
    $r = $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => $seconda]);
    $r2 = $anna->get('index.php');
    verifica(str_contains($r2['location'], 'cambia-password'), 'con la nuova temporanea rientra, e deve cambiarla', $esito);
    $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Terza-1', 'conferma' => 'Anna-Terza-1']);

    $r = $admin->post('index.php?p=utenze', ['azione' => 'revoca', 'id_socio' => '2']);
    verifica($r['stato'] === 302, 'l\'admin revoca l\'utenza di Anna', $esito);
    $socio = (int) $db->query('SELECT COUNT(*) FROM soci WHERE id_socio = 2')->fetchColumn();
    verifica($socio === 1, '...il socio resta', $esito);
    $r = $anna->get('index.php');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=login'), '...e Anna, che era dentro, è fuori alla richiesta successiva', $esito);

    // ------------------------------------------------------------------
    echo "\n8. Freno ai tentativi\n";
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '3', 'email' => 'luca@prova.it', 'ruolo' => 'utente']);
    $luca = Browser::passwordTemporanea($r['corpo']);
    $intruso = new Browser($base);
    $intruso->get('index.php?p=login');
    for ($i = 0; $i < Freno::MASSIMO_EMAIL; $i++) {
        $intruso->post('index.php?p=login', ['email' => 'luca@prova.it', 'password' => "tentativo-$i"]);
    }
    $r = $intruso->post('index.php?p=login', ['email' => 'luca@prova.it', 'password' => $luca]);
    verifica(str_contains($r['corpo'], 'Troppi tentativi'), 'dopo 5 errori anche la password giusta è bloccata', $esito);
    $chiaro = (int) $db->query("SELECT COUNT(*) FROM tentativi_accesso WHERE chiave LIKE '%luca%'")->fetchColumn();
    verifica($chiaro === 0, 'nella tabella dei tentativi niente email in chiaro', $esito);
    for ($i = 0; $i < Freno::MASSIMO_EMAIL; $i++) {
        $intruso->post('index.php?p=login', ['email' => 'fantasma@prova.it', 'password' => "x-$i"]);
    }
    $r = $intruso->post('index.php?p=login', ['email' => 'fantasma@prova.it', 'password' => 'x']);
    verifica(str_contains($r['corpo'], 'Troppi tentativi'), 'il blocco scatta anche su un\'email inesistente (non rivela chi esiste)', $esito);

    $r = $admin->post('index.php?p=utenze', ['azione' => 'reimposta', 'id_socio' => '3']);
    $luca = Browser::passwordTemporanea($r['corpo']);
    $r = $intruso->post('index.php?p=login', ['email' => 'luca@prova.it', 'password' => $luca]);
    verifica($r['stato'] === 302, 'la reimpostazione dell\'admin toglie il blocco', $esito, "stato {$r['stato']}");

    // ------------------------------------------------------------------
    echo "\n9. Uscita\n";
    $r = $admin->get('index.php?p=esci');
    $r = $admin->get('index.php');
    verifica($r['stato'] === 200, 'un GET su «esci» non fa uscire (servono POST e gettone)', $esito);
    $r = $admin->post('index.php?p=esci', []);
    $r = $admin->get('index.php');
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=login'), 'POST su «esci»: fuori', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
