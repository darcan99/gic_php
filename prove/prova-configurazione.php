<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-configurazione.php
 *  Descrizione ..: Prova via HTTP della Configurazione: permessi del
 *                  magazzino, nome e colori, loghi (caricamento, controllo
 *                  del tipo, sostituzione, rimozione, accesso diretto
 *                  negato), interruttori dei soci, copie di sicurezza, e che
 *                  niente di tutto questo sia alla portata di un utente.
 *
 *                  Uso:
 *                    php prove/prova-configurazione.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.35.1
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.5.0  2026-12-16  D.Candela  Prima stesura.
 *  0.7.0  2026-12-16  D.Candela  La versione attesa si legge da bootstrap.php.
 *  0.8.0  2026-12-16  D.Candela  L'avvio guidato si dà per concluso (ha la sua prova).
 *  0.35.0 2026-12-23  D.Candela  Controllo del server.
 *  0.35.1 2026-12-23  D.Candela  Direttive dei .htaccess.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-configurazione.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Il file del logo nella cartella dell'istanza, o '' se manca. */
function nomeLogo(PDO $db, string $colonna): string
{
    return (string) $db->query("SELECT $colonna FROM configurazione_gruppo WHERE id = 1")->fetchColumn();
}

$png = (string) file_get_contents(dirname(__DIR__) . '/assets/img/icona.png');
/** La versione scritta in app/bootstrap.php, così la prova non va ritoccata a ogni versione. */
function versioneApp(): string
{
    return preg_match("/define\\('GIC_VERSIONE', '([^']+)'\\)/", (string) file_get_contents(dirname(__DIR__) . '/app/bootstrap.php'), $m) ? $m[1] : '?';
}

$server = new PDO("mysql:host=$dbHost;port=$dbPorta;charset=utf8mb4", $dbUtente, $dbPassword,
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE `$sigla` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");

try {
    copia(dirname(__DIR__), $cartella);
    @mkdir($cartella . '/dati');   // copia() salta dati/: qui deve nascere vuota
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
    // L'avvio guidato, che dopo l'accesso prenderebbe il posto della pagina
    // iniziale, ha la sua prova (prova-avvio.php): qui lo si dà per concluso.
    $server->exec("UPDATE `$sigla`.configurazione_gruppo SET avvio_completato = 1");
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, 'Mario', 'Rossi', 2001, 1), (2, 'Anna', 'Bianchi', 2010, 1)");
    $db->exec("INSERT INTO soci_riservati (id_socio, email) VALUES (1, 'mario@prova.it'), (2, 'anna.socia@prova.it')");
    echo "Istanza di prova: $base\n";

    // Un utente semplice, per le prove di accesso.
    $admin->get('index.php?p=utenze');   // il gettone cambia col login: si prende quello della pagina
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '2', 'email' => 'anna@prova.it', 'ruolo' => 'utente']);
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => Browser::passwordTemporanea($r['corpo'])]);
    $anna->get('index.php?p=cambia-password');
    $anna->post('index.php?p=cambia-password', ['nuova' => 'Anna-Nuova-1', 'conferma' => 'Anna-Nuova-1']);

    // ------------------------------------------------------------------
    echo "\n1. Solo admin\n";
    $r = $admin->get('index.php?p=configurazione');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'href="index.php?p=configurazione"'), 'l\'admin apre la pagina, e la voce è nel menu', $esito);
    $r = $anna->get('index.php?p=home');
    verifica(!str_contains($r['corpo'], 'p=configurazione'), 'un utente non ha la voce nel menu', $esito);
    $r = $anna->get('index.php?p=configurazione');
    verifica($r['stato'] === 403, 'un utente riceve 403 dalla pagina', $esito, "stato {$r['stato']}");
    foreach ([
        ['azione' => 'livello', 'chiave' => 'tipi_articolo', 'livello' => 'tutti'],
        ['azione' => 'gruppo', 'nome_app' => 'Preso', 'sottotitolo' => '', 'nome_gruppo' => '', 'colore_giallo_logo' => '#000000',
         'colore_giallo_sfondo' => '#000000', 'colore_blu_logo' => '#000000', 'colore_blu_sfondo' => '#000000'],
        ['azione' => 'interruttore', 'chiave' => 'contatti_soci_utenti', 'acceso' => '1'],
        ['azione' => 'crea-backup'],
    ] as $p) {
        $anna->post('index.php?p=configurazione', $p);
    }
    verifica($uno("SELECT livello FROM configurazione_permessi WHERE chiave = 'tipi_articolo'") === 'admin'
          && $uno('SELECT nome_app FROM configurazione_gruppo') === 'Gruppo Grotte Prova'
          && (int) $uno('SELECT contatti_soci_utenti FROM configurazione_gruppo') === 0
          && (int) $uno('SELECT COUNT(*) FROM backup_dati') === 0,
        'le POST dirette di un utente non cambiano niente (permessi, nome, interruttori, copie)', $esito);
    $r = $anna->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo'], 'logo', 'logo.png', $png);
    verifica($r['stato'] === 403 && nomeLogo($db, 'logo_file') === '', '...né caricano un logo', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Permessi del magazzino\n";
    $r = $admin->get('index.php?p=configurazione');
    verifica(substr_count($r['corpo'], 'data-permesso=') === 4 && substr_count($r['corpo'], 'aria-pressed="true"') === 4, 'quattro permessi, ognuno col suo livello evidenziato', $esito);
    $r = $anna->get('index.php?p=tipologie');
    verifica($r['stato'] === 403, 'prima: Tipologie chiusa a un utente', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'livello', 'chiave' => 'tipi_articolo', 'livello' => 'tutti']);
    verifica($r['stato'] === 302 && str_ends_with($r['location'], '#permessi') && $uno("SELECT livello FROM configurazione_permessi WHERE chiave = 'tipi_articolo'") === 'tutti',
        'livello «Tutti gli utenti» salvato, si torna alla sezione', $esito);
    $r = $anna->get('index.php?p=tipologie');
    verifica($r['stato'] === 200, '...e vale subito: l\'utente apre Tipologie', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'livello', 'chiave' => 'tipi_articolo', 'livello' => 'chiunque']);
    verifica(str_contains(testo($r), 'Permesso o livello non riconosciuto') && $uno("SELECT livello FROM configurazione_permessi WHERE chiave = 'tipi_articolo'") === 'tutti',
        'livello inventato: rifiutato', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'livello', 'chiave' => 'password', 'livello' => 'tutti']);
    verifica(str_contains(testo($r), 'Permesso o livello non riconosciuto'), 'chiave inventata: rifiutata', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Nome e colori\n";
    $gruppo = ['azione' => 'gruppo', 'nome_app' => 'GGP', 'sottotitolo' => 'Gestionale del gruppo', 'nome_gruppo' => 'Gruppo Grotte Prova',
               'colore_giallo_logo' => '#aa0000', 'colore_giallo_sfondo' => '#FFEEEE', 'colore_blu_logo' => '#003300', 'colore_blu_sfondo' => '#EEFFEE'];
    $r = $admin->post('index.php?p=configurazione', $gruppo);
    verifica($r['stato'] === 302 && $uno('SELECT colore_giallo_logo FROM configurazione_gruppo') === '#AA0000', 'salvati; colore portato in maiuscolo', $esito);
    $r = $admin->get('index.php?p=home');
    verifica(str_contains($r['corpo'], '--gic-blu:#003300;') && str_contains($r['corpo'], '<title>Pagina iniziale · GGP</title>')
          && str_contains(testo($r), 'Gestionale del gruppo'), 'colori, nome dell\'app e sottotitolo nel layout', $esito);
    $r = (new Browser($base))->get('index.php?p=login');
    verifica(str_contains($r['corpo'], '--gic-blu:#003300;') && str_contains($r['corpo'], '· GGP</title>'), '...anche nella pagina di accesso, senza sessione', $esito);
    $r = $admin->post('index.php?p=configurazione', ['colore_blu_logo' => 'red;}body{display:none'] + $gruppo);
    verifica(str_contains(testo($r), 'Colore non valido per «Blu del logo»') && $uno('SELECT colore_blu_logo FROM configurazione_gruppo') === '#003300',
        'colore non #RRGGBB: rifiutato', $esito);
    $r = $admin->post('index.php?p=configurazione', ['nome_app' => '  ', 'sottotitolo' => 'Bozza conservata'] + $gruppo);
    verifica(str_contains(testo($r), 'nome dell\'app è obbligatorio') && str_contains($r['corpo'], 'value="Bozza conservata"'),
        'nome dell\'app vuoto: rifiutato, il modulo conserva quanto scritto', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'colori-originali'] + $gruppo);
    verifica($uno('SELECT colore_blu_logo FROM configurazione_gruppo') === '#1F3A5F' && $uno('SELECT colore_giallo_logo FROM configurazione_gruppo') === '#F5C400'
          && $uno('SELECT nome_app FROM configurazione_gruppo') === 'GGP', '«Colori originali»: colori di serie, nomi intatti', $esito);

    // ------------------------------------------------------------------
    echo "\n4. Loghi\n";
    $r = $admin->get('index.php?p=home');
    verifica(str_contains($r['corpo'], 'src="assets/img/icona.png" alt="" class="gic-logo"') && str_contains($r['corpo'], 'rel="icon" type="image/png" href="assets/img/icona.png"'),
        'senza logo caricato: quello predefinito, nella barra e come icona', $esito);
    $r = (new Browser($base))->get('index.php?p=logo&tipo=schermo');
    verifica($r['stato'] === 302 && $r['location'] === 'assets/img/icona.png', 'la pagina «logo» rimanda al predefinito', $esito);

    $r = $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo'], 'logo', 'logo.png', "non sono un'immagine");
    verifica(str_contains(testo($r), 'deve essere un file PNG') && nomeLogo($db, 'logo_file') === '', 'un file di testo chiamato .png: rifiutato', $esito);
    $gif = "GIF89a\x01\x00\x01\x00\x80\x00\x00\x00\x00\x00\xff\xff\xff!\xf9\x04\x01\x00\x00\x00\x00,\x00\x00\x00\x00\x01\x00\x01\x00\x00\x02\x02D\x01\x00;";
    $r = $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo'], 'logo', 'logo.png', $gif);
    verifica(str_contains(testo($r), 'deve essere un file PNG'), 'una GIF vera con nome e tipo da PNG: rifiutata', $esito);
    $r = $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo'], 'logo', 'grande.png', $png . str_repeat("\0", 2 * 1024 * 1024));
    verifica(str_contains(testo($r), 'troppo pesante: massimo 2 MB'), 'oltre 2 MB: rifiutato', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo']);
    verifica(str_contains(testo($r), 'Scegli un file PNG'), 'nessun file: rifiutato', $esito);
    $r = $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => '../../index'], 'logo', 'logo.png', $png);
    verifica(str_contains(testo($r), 'Logo non riconosciuto'), 'tipo di logo inventato: rifiutato', $esito);

    $r = $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo'], 'logo', 'Il mio logo.png', $png);
    $nome1 = nomeLogo($db, 'logo_file');
    verifica($r['stato'] === 302 && preg_match('/^logo-schermo-\d{14}-[0-9a-f]{8}\.png$/', $nome1) === 1
          && is_file("$cartella/dati/loghi/$nome1"), 'PNG caricato, con un nome scelto dal server', $esito, $nome1);
    verifica(is_file("$cartella/dati/.htaccess"), '...e dati/ protetta da .htaccess', $esito);
    $r = $admin->get('index.php?p=home');
    verifica(str_contains($r['corpo'], 'src="index.php?p=logo&amp;tipo=schermo&amp;v=1"'), 'la barra usa il logo caricato (versione 1)', $esito);
    $r = (new Browser($base))->get('index.php?p=logo&tipo=schermo&v=1');
    verifica($r['stato'] === 200 && $r['corpo'] === $png && str_contains($r['intestazioni'], 'Content-Type: image/png'),
        'la pagina «logo» lo serve anche senza accesso, identico', $esito);
    $r = (new Browser($base))->get("dati/loghi/$nome1");
    verifica($r['stato'] === 403, 'aperto direttamente da dati/loghi/: 403', $esito, "stato {$r['stato']}");

    $r = $admin->get('index.php?p=magazzino-stampa');
    verifica(str_contains($r['corpo'], 'src="index.php?p=logo&amp;tipo=schermo&amp;v=1" alt="" class="logo"'), 'la stampa usa il logo dell\'app finché non c\'è quello di stampa', $esito);
    $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'stampa'], 'logo', 'stampa.png', $png);
    $r = $admin->get('index.php?p=magazzino-stampa');
    verifica(str_contains($r['corpo'], 'tipo=stampa&amp;v=1" alt="" class="logo"'), '...poi il suo', $esito);

    sleep(1);   // il nome contiene i secondi: due caricamenti nello stesso secondo differiscono solo per la parte casuale
    $admin->postFile('index.php?p=configurazione', ['azione' => 'carica-logo', 'tipo' => 'schermo'], 'logo', 'nuovo.png', $png);
    $nome2 = nomeLogo($db, 'logo_file');
    verifica($nome2 !== $nome1 && is_file("$cartella/dati/loghi/$nome2") && !is_file("$cartella/dati/loghi/$nome1")
          && (int) $uno('SELECT logo_versione FROM configurazione_gruppo') === 2, 'sostituito: file nuovo, il vecchio cancellato, versione 2', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'rimuovi-logo', 'tipo' => 'schermo']);
    clearstatcache();   // PHP ricorda l'ultimo is_file(): senza, il file sembrerebbe ancora lì
    $r = $admin->get('index.php?p=home');
    verifica(nomeLogo($db, 'logo_file') === '' && !is_file("$cartella/dati/loghi/$nome2") && str_contains($r['corpo'], 'src="assets/img/icona.png"'),
        'rimosso: file cancellato, si torna al predefinito', $esito);
    $db->exec("UPDATE configurazione_gruppo SET logo_file = '../../config.php'");
    $r = (new Browser($base))->get('index.php?p=logo&tipo=schermo');
    verifica($r['stato'] === 302 && !str_contains($r['corpo'], '<?php'), 'un nome manomesso nel database non fa uscire dalla cartella', $esito);
    $db->exec('UPDATE configurazione_gruppo SET logo_file = NULL');

    // ------------------------------------------------------------------
    echo "\n5. Visibilità dei soci\n";
    $r = $anna->get('index.php?p=home');
    verifica(str_contains($r['corpo'], 'href="index.php?p=soci"'), 'di serie un utente ha la voce Soci', $esito);
    $admin->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'pagina_soci_utenti', 'acceso' => '0']);
    $r = $anna->get('index.php?p=home');
    verifica((int) $uno('SELECT pagina_soci_utenti FROM configurazione_gruppo') === 0 && !str_contains($r['corpo'], 'href="index.php?p=soci"'),
        'spenta: la voce sparisce per l\'utente', $esito);
    $r = $admin->get('index.php?p=configurazione');
    verifica(preg_match('/data-interruttore="pagina_soci_utenti".*?aria-checked="false"/s', $r['corpo']) === 1, '...e l\'interruttore lo mostra spento', $esito);
    $r = $anna->get('index.php?p=socio&id=1');
    verifica($r['stato'] === 403, '...e con lei la scheda degli altri soci (la propria resta)', $esito, "stato {$r['stato']}");
    $admin->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'pagina_soci_utenti', 'acceso' => '1']);
    $r = $anna->get('index.php?p=socio&id=1');
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'mario@prova.it'), 'riaccesa: la scheda si apre, ma i contatti degli altri restano nascosti di serie', $esito);
    $admin->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'contatti_soci_utenti', 'acceso' => '1']);
    $r = $anna->get('index.php?p=socio&id=1');
    verifica(str_contains($r['corpo'], 'mario@prova.it'), 'accesa: l\'utente vede l\'email degli altri', $esito);
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'avvio_completato', 'acceso' => '1']);
    verifica(str_contains(testo($r), 'Impostazione non riconosciuta'), 'interruttore inventato: rifiutato', $esito);

    // ------------------------------------------------------------------
    echo "\n6. Copie di sicurezza\n";
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains(testo($r), 'Non è ancora stata fatta nessuna copia'), 'avviso: nessuna copia', $esito);
    $db->exec("INSERT INTO tentativi_accesso (chiave) VALUES ('prova')");
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $id = (int) $uno('SELECT MAX(id) FROM backup_dati');
    verifica($r['stato'] === 302 && $r['location'] === "index.php?p=backup-scarica&id=$id", 'creata, e si va subito allo scaricamento', $esito, $r['location']);
    $r = $admin->get("index.php?p=backup-scarica&id=$id");
    $json = json_decode($r['corpo'], true);
    verifica(is_array($json) && str_contains($r['intestazioni'], 'attachment; filename="backup_gruppo-grotte-prova_' . date('Y-m-d_')), 'un file JSON con il nome del gruppo e la data', $esito, substr($r['intestazioni'], -200));
    verifica(($json['formato'] ?? '') === 'gestionale-speleo-backup' && ($json['versione_app'] ?? '') === versioneApp()
          && preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/', (string) ($json['creato_il'] ?? '')) === 1, 'formato dell\'originale: formato, versione, data ISO', $esito);
    $tab = $json['tabelle'] ?? [];
    verifica(count($tab['soci'] ?? []) === 2 && count($tab['tipologia_materiale'] ?? []) === 19 && isset($tab['configurazione_gruppo'], $tab['attivita']),
        'dentro tutte le tabelle, vuote comprese', $esito, implode(',', array_keys($tab)));
    verifica(!isset($tab['backup_dati']) && !isset($tab['tentativi_accesso']), 'fuori le copie stesse e i tentativi di accesso', $esito);
    verifica(count($tab['utenti'] ?? []) === 2 && !array_key_exists('password_hash', $tab['utenti'][0]) && !str_contains($r['corpo'], '$2y$') && !str_contains($r['corpo'], '$argon'),
        'utenti sì, password no (nemmeno cifrate)', $esito);
    $somma = array_sum(array_map('count', $tab));
    verifica((int) $uno("SELECT righe FROM backup_dati WHERE id = $id") === $somma, "righe contate: $somma", $esito);
    $r = $admin->get('index.php?p=configurazione');
    verifica(!str_contains(testo($r), 'Non è ancora stata fatta') && substr_count($r['corpo'], 'data-backup=') === 1, 'nell\'elenco, avviso sparito', $esito);
    $db->exec("UPDATE backup_dati SET creato_il = UTC_TIMESTAMP() - INTERVAL 40 DAY");
    $r = $admin->get('index.php?p=configurazione');
    verifica(str_contains(testo($r), "L'ultima copia risale a 40 giorni fa"), 'copia di 40 giorni fa: avviso', $esito);
    for ($i = 0; $i < 11; $i++) {
        $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    }
    verifica((int) $uno('SELECT COUNT(*) FROM backup_dati') === 10 && (int) $uno("SELECT COUNT(*) FROM backup_dati WHERE id = $id") === 0,
        'dopo 12 copie ne restano 10, le più recenti', $esito);
    $ultima = (int) $uno('SELECT MAX(id) FROM backup_dati');
    $r = $anna->get("index.php?p=backup-scarica&id=$ultima");
    verifica($r['stato'] === 403 && !str_contains($r['corpo'], 'gestionale-speleo-backup'), 'un utente non scarica una copia: 403', $esito, "stato {$r['stato']}");
    $r = $anna->post('index.php?p=configurazione', ['azione' => 'elimina-backup', 'id' => (string) $ultima]);
    verifica((int) $uno("SELECT COUNT(*) FROM backup_dati WHERE id = $ultima") === 1, '...né la elimina', $esito);
    $admin->post('index.php?p=configurazione', ['azione' => 'elimina-backup', 'id' => (string) $ultima]);
    verifica((int) $uno('SELECT COUNT(*) FROM backup_dati') === 9, 'l\'admin la elimina', $esito);
    $r = $admin->get('index.php?p=backup-scarica&id=999999');
    verifica($r['stato'] === 404, 'copia inesistente: 404', $esito);
    // ------------------------------------------------------------------
    echo "\nControllo del server (0.35.0)\n";
    $r = $admin->get('index.php?p=controllo');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'PHP 8.1') && !str_contains($r['corpo'], '>manca<'), 'l\'admin apre il controllo: niente di indispensabile manca', $esito, "stato {$r['stato']}");
    verifica($anna->get('index.php?p=controllo')['stato'] === 403, 'un utente no: 403', $esito);
    preg_match_all('/data-protetto="([^"]+)"/', $r['corpo'], $m);
    $aperti = array_filter($m[1], static fn(string $u): bool => $admin->get($u)['stato'] !== 403);
    verifica(count($m[1]) === 4 && $aperti === [] && is_file($cartella . '/dati/controllo/prova.txt'), 'i quattro file di prova esistono e da fuori danno 403', $esito, implode(', ', $aperti));
    require_once $cartella . '/app/lib/Schema.php';
    $v = array_map([Schema::class, 'versioneIdonea'], ['8.0.36', '8.4.3-commercial', '10.4.32-MariaDB', '5.5.5-10.11.6-MariaDB-log', '5.7.44-log', '8.0.15', '10.3.39-MariaDB', '5.5.5-10.1.48-MariaDB']);
    verifica($v === [true, true, true, true, false, false, false, false], 'versioni del database riconosciute, anche con «5.5.5-» davanti', $esito, json_encode($v));
    $senza = static fn(string $spento, string $codice): string => (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . $spento . ' -r ' . escapeshellarg($codice) . ' 2>&1');
    $o = $senza('-d disable_functions=set_time_limit,ini_set,mail', "require '$cartella/app/bootstrap.php'; var_dump(@set_time_limit(9), @mail('a','b','c')); echo 'FINE';");
    verifica(substr_count($o, 'bool(false)') === 2 && str_contains($o, 'FINE'), 'con set_time_limit, ini_set e mail disattivate non si ferma', $esito, $o);
    $o = $senza('-n', "require '$cartella/app/requisiti.php'; foreach (gicRequisitiMancanti(gicRequisiti('$cartella')) as \$x) echo \$x['nome'], ';';");
    verifica(str_contains($o, 'pdo_mysql') && !str_contains($o, 'curl') && !str_contains($o, 'PHP 8.1'), 'senza estensioni: dice quelle indispensabili, non le facoltative', $esito, $o);
    $h = array_filter([$cartella . '/.htaccess', ...glob($cartella . '/*/.htaccess')], static fn(string $x): bool => preg_match('/^\s*(Options|DirectoryIndex|php_)/mi', (string) file_get_contents($x)) === 1);
    verifica($h === [], 'nei .htaccess niente direttive che alcuni hosting rifiutano con un 500', $esito, implode(', ', $h));

    // Su Windows «config.php» in .gitignore nascondeva anche app/lib/Config.php: su GitHub mancava.
    $radice = dirname(__DIR__);
    if (is_dir($radice . '/.git')) {
        $fuori = trim((string) shell_exec('git -C ' . escapeshellarg($radice) . ' ls-files --others --ignored --exclude-standard'));
        $fuori = array_filter(explode("\n", $fuori), static fn(string $x): bool => $x !== '' && $x !== 'config.php' && !str_starts_with($x, 'dati/') && !in_array(basename($x), ['.DS_Store', 'Thumbs.db'], true));
        verifica($fuori === [] && trim((string) shell_exec('git -C ' . escapeshellarg($radice) . ' ls-files app/lib/Config.php')) !== '', 'nessun file del programma è escluso dal repository', $esito, implode(', ', $fuori));
    }
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
