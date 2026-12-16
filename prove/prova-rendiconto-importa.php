<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-rendiconto-importa.php
 *  Descrizione ..: Prova via HTTP del rendiconto (riepilogo, filtri, conteggi,
 *                  presenze, calendario, materiale in giro, CSV, stampa) e
 *                  dell'importazione delle copie di sicurezza (file
 *                  dell'originale su Supabase e di GIC-PHP, anteprima,
 *                  conferma, annullamento in caso di errore, permessi).
 *
 *                  Uso:
 *                    php prove/prova-rendiconto-importa.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.7.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-rendiconto-importa.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Il numero di un riquadro del riepilogo. */
function riquadro(array $r, string $chiave): ?int
{
    return preg_match('/data-riepilogo="' . $chiave . '".*?<div class="fs-5[^"]*">(\d+)</s', $r['corpo'], $m) ? (int) $m[1] : null;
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
    $db = new PDO("mysql:host=$dbHost;port=$dbPorta;dbname=$sigla;charset=utf8mb4", $dbUtente, $dbPassword,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $uno = static fn(string $sql) => $db->query($sql)->fetchColumn();
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2025, 1), (4, 'Sara', 'Neri', 2018, 1)");
    $db->exec("INSERT INTO soci_periodi_attivita (id_socio, anno_inizio, anno_fine) VALUES (1, 2000, NULL), (2, 2010, 2024), (3, 2025, NULL)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $db->exec("INSERT INTO attivita (id_attivita, data_compilazione, data_attivita, tipo_attivita, topos_attivita, descrizione_attivita, id_socio, organizzatore) VALUES
               ('a-1', '2025-03-10', '2025-03-10', 'Rilievo', 'Grotta Grande', 'Ramo nord', 1, 'Rossi, Mario'),
               ('a-2', '2025-03-20', '2025-03-20', 'Palestra', 'Sasso Bianco', NULL, 1, NULL),
               ('a-3', '2024-12-31', '2024-12-31', 'Rilievo', 'Grotta Vecchia', NULL, 1, NULL)");
    $db->exec("INSERT INTO progetti (id_progetto, data_compilazione, tipo_progetto, topos_progetto, descrizione_progetto, id_socio, data_inizio_progetto, chiuso)
               VALUES ('p-1', '2025-01-01', 'Esplorazione/scavo', 'Monte Prova', 'Campagna Monte Prova', 1, '2025-01-01', 0)");
    $db->exec("INSERT INTO uscite_di_progetto (id_uscita, data_compilazione, progetto_padre, data_uscita, tipo_uscita, topos_uscita, id_socio) VALUES
               ('u-1', '2025-05-05', 'p-1', '2025-05-05', 'Esplorazione/scavo', 'Abisso Prova', 1),
               ('u-2', '2025-05-06', 'p-1', '2025-05-06', 'Rilievo', 'Abisso Prova', 1)");
    $db->exec("INSERT INTO partecipanti (id_attivita, id_uscita, posizione, id_socio, nome_ospite) VALUES
               ('a-1', NULL, 0, 1, NULL), ('a-1', NULL, 1, 2, NULL), ('a-1', NULL, 2, NULL, 'Paolo Esterno'), ('a-2', NULL, 0, 1, NULL),
               (NULL, 'u-1', 0, 2, NULL), (NULL, 'u-1', 1, 3, NULL), (NULL, 'u-2', 0, 2, NULL)");
    $db->exec("INSERT INTO pianificazione (id_pianificazione, data_inizio, data_fine, topos, stato) VALUES ('pi-1', '2025-03-12', '2025-03-13', 'Grotta da vedere', 'programmata')");
    $db->exec("INSERT INTO magazzinieri (id_magazziniere, id_socio) VALUES (50, 1)");
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione) VALUES ('CASCO-01', 'DPICSC', 'Kong', 2022)");
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, codice_articolo, carico_scarico, pezzi_nuovi, data_carico) VALUES ('c1', 'CASCO-01', 'Carico', 5, '2025-01-10')");
    $db->exec("INSERT INTO trasferimento_materiale_progetto VALUES ('t-1', 'p-1', 50, 2)");
    $db->exec("INSERT INTO dettaglio_trasferimento_progetti (id_dettaglio_progetto, id_trasferimento_materiale_progetto, data_trasferimento_materiale, ingresso_uscita, codice_articolo, pezzi_consegnati, pezzi_restituiti)
               VALUES ('d-1', 't-1', '2025-05-05', 'Consegna', 'CASCO-01', 3, 0), ('d-2', 't-1', '2025-05-07', 'Riconsegna', 'CASCO-01', 0, 1)");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    echo "Istanza di prova: $base\n";

    // ------------------------------------------------------------------
    echo "\n1. Rendiconto: riepilogo e filtri\n";
    $r = $admin->get('index.php?p=rendiconto&anno=2025');
    verifica($r['stato'] === 200 && str_contains(testo($r), 'Rendiconto 2025'), 'la pagina si apre sull\'anno scelto', $esito, (string) $r['stato']);
    $atteso = ['totale' => 4, 'attivita' => 2, 'uscite' => 2, 'progetti' => 1, 'partecipazioni' => 7, 'soci' => 3, 'soci_attivi' => 2, 'ospiti' => 1];
    $visti = array_map(static fn(string $k) => riquadro($r, $k), array_combine(array_keys($atteso), array_keys($atteso)));
    verifica($visti === $atteso, 'riepilogo: 4 voci, 2+2, 1 progetto, 7 partecipazioni, 3 soci, 2 attivi nel 2025, 1 ospite', $esito, json_encode($visti));
    verifica(str_contains($r['corpo'], 'href="index.php?p=rendiconto"') && str_contains($r['corpo'], '<option selected>2025</option>') && str_contains($r['corpo'], '<option>2024</option>'),
        'scelta dell\'anno con gli anni che hanno dati', $esito);
    $r = $admin->get('index.php?p=rendiconto&anno=2025&tipo=Rilievo');
    verifica(riquadro($r, 'totale') === 2 && riquadro($r, 'attivita') === 1 && riquadro($r, 'uscite') === 1, 'filtro per tipo: attività e uscite di quel tipo', $esito);
    $r = $admin->get('index.php?p=rendiconto&anno=2025&mesi%5B%5D=3');
    verifica(riquadro($r, 'totale') === 2 && str_contains(testo($r), 'Mesi: marzo'), 'filtro per mese, con l\'etichetta per toglierlo', $esito);
    verifica(preg_match('/title="maggio: 0 attività singole, 2 uscite di progetto"/', $r['corpo']) === 1,
        '...il grafico per mese ignora il proprio filtro (maggio resta visibile)', $esito);
    verifica(str_contains($r['corpo'], 'mesi%5B0%5D=3&amp;mesi%5B1%5D=5') || str_contains($r['corpo'], 'mesi%5B0%5D=3&amp;mesi%5B1%5D=5'),
        '...e cliccando maggio i mesi diventano due', $esito);
    $r = $admin->get('index.php?p=rendiconto&anno=2025&origine=' . rawurlencode('Uscita di progetto') . '&progetti%5B%5D=p-1');
    verifica(riquadro($r, 'totale') === 2 && str_contains(testo($r), 'Progetto: Campagna Monte Prova'), 'origine e progetto', $esito);
    $r = $admin->get('index.php?p=rendiconto&anno=2025&origine=nessuna&mesi%5B%5D=13&anno=20x5');
    verifica($r['stato'] === 200 && riquadro($r, 'totale') === 0, 'filtri non validi ignorati (anno in corso, senza dati)', $esito);

    echo "\n2. Rendiconto: presenze, elenco, calendario, materiale\n";
    $r = $admin->get('index.php?p=rendiconto&anno=2025');
    verifica(preg_match('/Bianchi, Anna<\/td>\s*<td>3<\/td><td>1<\/td><td>2<\/td>/', $r['corpo']) === 1, 'presenze: Bianchi 3 (1 attività, 2 uscite), in testa', $esito);
    verifica(str_contains($r['corpo'], '<span class="gic-ospite">Paolo Esterno</span>'), '...l\'ospite si distingue', $esito);
    verifica(strpos($r['corpo'], 'data-riga="a-1"') < strpos($r['corpo'], 'data-riga="u-2"') && !str_contains($r['corpo'], 'data-riga="a-3"'),
        'elenco dalla più vecchia, solo l\'anno scelto', $esito);
    verifica(str_contains($r['corpo'], 'href="index.php?p=uscita&amp;id=u-1"'), '...le uscite portano alla loro scheda', $esito);
    $r = $admin->get('index.php?p=rendiconto&anno=2025&mese=3&giorno=2025-03-12');
    verifica(str_contains(testo($r), 'Pianificata: Grotta da vedere') && str_contains($r['corpo'], 'href="index.php?p=attivita-scheda&amp;id=a-1"'),
        'calendario: marzo con le attività e la pianificata del giorno scelto', $esito);
    verifica(preg_match('/data-gic="materiale-in-giro".*2025\/01\/01 Esplorazione\/scavo Monte Prova.*Bianchi, Anna \(2\)/s', $r['corpo']) === 1, 'materiale in giro: 2 caschi da Bianchi', $esito);
    $r = $admin->get('index.php?p=rendiconto&giro=attivita');
    verifica(str_contains(testo($r), 'Nessun materiale in giro.'), '...«Solo attività»: niente', $esito);

    echo "\n3. Rendiconto: CSV e stampa\n";
    $r = $admin->get('index.php?p=rendiconto-csv&anno=2025&sezione=mese');
    verifica(str_contains($r['corpo'], 'Mese;Attività singole;Uscite di progetto;Totale') && str_contains($r['corpo'], 'marzo;2;0;2') && str_contains($r['corpo'], 'maggio;0;2;2'),
        'CSV per mese', $esito);
    verifica(str_contains($r['intestazioni'], 'gic_rendiconto_mese_2025_'), '...con il nome dell\'originale', $esito);
    $r = $admin->get('index.php?p=rendiconto-csv&anno=2025&sezione=presenze');
    verifica(str_contains($r['corpo'], 'Paolo Esterno;Ospite;1;1;0') && str_contains($r['corpo'], 'Bianchi, Anna;Socio;3;1;2'), 'CSV delle presenze', $esito);
    $r = $admin->get('index.php?p=rendiconto-csv&anno=2025&sezione=elenco&tipo=Rilievo');
    verifica(substr_count(trim($r['corpo']), "\n") === 2 && str_contains($r['corpo'], '10/03/2025;Attività;Rilievo;Grotta Grande;;Ramo nord;Rossi, Mario;3;'),
        'CSV dell\'elenco filtrato', $esito);
    $r = $admin->get('index.php?p=rendiconto-csv&sezione=giro');
    verifica(str_contains($r['corpo'], 'Tipo;Destinazione;Articolo;Codice;Pezzi in giro;In carico a') && str_contains($r['corpo'], 'CASCO-01;2;'), 'CSV del materiale in giro', $esito);
    $r = $admin->get('index.php?p=rendiconto-csv&sezione=altro');
    verifica($r['stato'] === 404, 'sezione sconosciuta: 404', $esito);
    $r = $admin->get('index.php?p=rendiconto-stampa&anno=2025&mesi%5B%5D=3');
    verifica(str_contains(testo($r), 'Filtri: Mesi: marzo') && str_contains(testo($r), 'Elenco completo (2)') && !str_contains(testo($r), 'Abisso Prova'),
        'stampa: tutti i filtri valgono, anche nei conteggi', $esito);

    // ------------------------------------------------------------------
    echo "\n4. Importazione: controlli del file\n";
    $r = $admin->get('index.php?p=importa');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'name="copia"'), 'pagina di caricamento', $esito);
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'x.json', 'non è json', 'application/json');
    verifica(str_contains(testo($r), 'non è un JSON valido'), 'file non JSON: rifiutato', $esito);
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'x.json', '{"formato":"altro","tabelle":{}}', 'application/json');
    verifica(str_contains(testo($r), 'manca «formato: gestionale-speleo-backup»'), 'formato sbagliato: rifiutato', $esito);
    $r = $admin->get('index.php?p=importa&file=..%2F..%2Fconfig.php');
    verifica(str_contains(testo($r), 'caricalo di nuovo'), 'nome di file inventato: rifiutato', $esito);

    // Una copia nel formato dell'originale, con i tipi di PostgreSQL.
    $supabase = ['formato' => 'gestionale-speleo-backup', 'versione_app' => '1.3.4', 'creato_il' => '2026-11-30T18:00:00.000Z', 'tabelle' => [
        'tipologia_materiale' => [['codice_tipologia' => 'DPICSC', 'tipologia' => 'Casco']],
        'soci' => [['id_socio' => 1, 'nome' => 'Mario', 'cognome' => 'Rossi', 'anno_di_associazione' => 2000, 'attivo' => true, 'label_socio' => 'Rossi, Mario', 'colonna_futura' => 'x'],
                   ['id_socio' => 7, 'nome' => 'Giulia', 'cognome' => 'Gialli', 'anno_di_associazione' => 2019, 'attivo' => false, 'label_socio' => 'Gialli, Giulia']],
        'soci_riservati' => [['id_socio' => 7, 'email' => 'giulia@esempio.it', 'numero_telefono' => null, 'data_di_nascita' => '1990-02-03']],
        'soci_periodi_attivita' => [['id_periodo' => 11, 'id_socio' => 7, 'anno_inizio' => 2019, 'anno_fine' => 2023, 'provvisorio' => false]],
        'magazzinieri' => [['id_magazziniere' => 9, 'attivo' => true, 'id_socio' => 1]],
        'materiale' => [['codice_articolo' => 'DPICSCK2020', 'marca' => 'Kong', 'modello' => null, 'codice_tipologia' => 'DPICSC', 'anno_fabbricazione' => 2020,
                         'lunghezza_corda' => null, 'tipo_ancoraggio' => null, 'forma_moschettone' => null, 'sicura_moschettone' => null, 'note' => null, 'rottamato' => false]],
        'carico_scarico_magazzino' => [['id_carico_scarico_materiale' => 'cs-1', 'carico_scarico' => 'Carico', 'codice_articolo' => 'DPICSCK2020', 'pezzi_nuovi' => 4,
                                        'pezzi_rottamati' => 0, 'data_carico' => '2024-02-01', 'data_scarico' => null, 'numero_per_giacenza' => 4]],
        'progetti' => [['id_progetto' => 'P-S1', 'data_compilazione' => '2024-01-01', 'tipo_progetto' => 'Corso', 'topos_progetto' => null, 'descrizione_progetto' => 'Corso 2024',
                        'id_socio' => 1, 'organizzatore' => 'Rossi, Mario', 'soci_partecipanti' => ['Rossi, Mario'], 'data_inizio_progetto' => '2024-03-01',
                        'data_fine_progetto' => null, 'chiuso' => true, 'note' => null, 'anno_progetto' => 2024, 'id_partecipanti' => [1], 'ospiti_partecipanti' => []]],
        'attivita' => [
            ['id_attivita' => 'A-S1', 'data_compilazione' => '2024-04-01', 'data_attivita' => '2024-04-01', 'tipo_attivita' => 'Rilievo', 'topos_attivita' => 'Buca',
             'descrizione_attivita' => null, 'id_socio' => 7, 'organizzatore' => null, 'soci_partecipanti' => ['Rossi, Mario', 'Gialli, Giulia', 'Ugo Ospite'],
             'note' => null, 'link_allegati' => null, 'id_partecipanti' => [1, 7, 99], 'ospiti_partecipanti' => ['Ugo Ospite']],
            ['id_attivita' => 'A-S2', 'data_compilazione' => '2019-06-01', 'data_attivita' => '2019-06-01', 'tipo_attivita' => 'Palestra', 'topos_attivita' => null,
             'descrizione_attivita' => null, 'id_socio' => null, 'organizzatore' => null, 'soci_partecipanti' => ['gialli, giulia', 'Esterno Vecchio'],
             'note' => null, 'link_allegati' => null, 'id_partecipanti' => [], 'ospiti_partecipanti' => []]],
        'uscite_di_progetto' => [['id_uscita' => 'U-S1', 'data_compilazione' => '2024-03-05', 'progetto_padre' => 'P-S1', 'data_uscita' => '2024-03-05', 'tipo_uscita' => 'Palestra',
                                  'topos_uscita' => null, 'descrizione_uscita' => null, 'id_socio' => 1, 'organizzatore' => null, 'soci_partecipanti' => ['Rossi, Mario'],
                                  'note' => null, 'link_allegati' => null, 'id_partecipanti' => [1], 'ospiti_partecipanti' => []]],
        'pianificazione' => [['id_pianificazione' => 'PI-S1', 'data_compilazione' => '2024-01-01', 'id_socio' => 1, 'data_inizio' => '2024-07-01', 'data_fine' => null,
                              'tipo' => null, 'topos' => 'Grotta futura', 'descrizione' => null, 'organizzatore' => null, 'soci_partecipanti' => [], 'note' => null,
                              'stato' => 'programmata', 'priorita' => 'alta', 'id_progetto' => 'P-S1', 'creata_il' => '2024-01-01T09:30:00.123456+01:00',
                              'modificata_il' => '2024-01-02T10:00:00+00:00', 'id_partecipanti' => [], 'ospiti_partecipanti' => []]],
        'trasferimento_materiale_progetto' => [['id_trasferimento_materiale_progetto' => 'T-S1', 'id_progetto' => 'P-S1', 'id_magazziniere' => 9, 'id_socio' => 7]],
        'dettaglio_trasferimento_progetti' => [['id_dettaglio_progetto' => 'D-S1', 'id_trasferimento_materiale_progetto' => 'T-S1', 'data_trasferimento_materiale' => '2024-03-05',
                                               'ingresso_uscita' => 'Consegna', 'codice_articolo' => 'DPICSCK2020', 'pezzi_consegnati' => 2, 'pezzi_restituiti' => 0, 'numero_per_in_giro' => 2]],
        'configurazione_gruppo' => [['id' => 1, 'nome_gruppo' => 'Gruppo Importato', 'colore_blu_logo' => '#123456', 'colore_giallo_logo' => 'rosso', 'pagina_soci_utenti' => false]],
        'configurazione_permessi' => [['chiave' => 'movimentazione', 'livello' => 'tutti', 'descrizione' => 'x'], ['chiave' => 'articoli', 'livello' => 'chiunque']],
        'profili_utenti' => [['user_id' => 'x', 'id_socio' => 1, 'ruolo' => 'admin']],
        'tabella_misteriosa' => [],
    ]];
    $json = json_encode($supabase, JSON_UNESCAPED_UNICODE);
    $prima = (int) $uno('SELECT COUNT(*) FROM backup_dati');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'backup_GGP.json', $json, 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    verifica($r['stato'] === 302 && $file !== '', 'copia dell\'originale caricata e messa in attesa', $esito, $r['location']);
    clearstatcache();
    verifica(is_file("$cartella/dati/importazioni/$file") && is_file("$cartella/dati/.htaccess"), '...in dati/importazioni/, protetta', $esito);
    $r = $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    verifica(str_contains(testo($r), 'Gestionale Speleo (Supabase), versione 1.3.4') && preg_match('/data-tabella="soci"><td>soci<\/td><td class="text-end">2<\/td><td class="text-end">4<\/td>/', $r['corpo']) === 1,
        'anteprima: origine, righe nel file e attuali', $esito);
    verifica(str_contains(testo($r), 'soci: colonna_futura') && str_contains(testo($r), 'tabella_misteriosa'), '...colonne e tabelle che non si importano', $esito);
    verifica((int) $uno('SELECT COUNT(*) FROM soci') === 4, '...e niente è cambiato', $esito);
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa']);
    verifica(str_contains(testo($r), 'Spunta la casella') && (int) $uno('SELECT COUNT(*) FROM soci') === 4, 'senza la casella: niente', $esito);

    echo "\n5. Importazione di una copia dell'originale\n";
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione completata'), 'importazione riuscita', $esito, mb_substr(testo($r), 0, 300));
    verifica((int) $uno('SELECT COUNT(*) FROM backup_dati') === $prima + 1, '...prima si è creata una copia dei dati di prima', $esito);
    clearstatcache();
    verifica(!is_file("$cartella/dati/importazioni/$file"), '...e il file in attesa è stato cancellato', $esito);
    verifica($uno('SELECT GROUP_CONCAT(id_socio ORDER BY id_socio) FROM soci') === '1,7' && $uno('SELECT COUNT(*) FROM attivita') == 2, 'soci e attività sostituiti', $esito);
    verifica((int) $uno('SELECT attivo FROM soci WHERE id_socio = 7') === 0 && $uno('SELECT label_socio FROM soci WHERE id_socio = 7') === 'Gialli, Giulia', 'vero/falso → 1/0; etichetta ricalcolata', $esito);
    $part = $db->query("SELECT COALESCE(id_socio, nome_ospite) AS p FROM partecipanti WHERE id_attivita = 'A-S1' ORDER BY posizione")->fetchAll(PDO::FETCH_COLUMN);
    verifica($part === ['1', '7', 'Ugo Ospite'], 'array dei partecipanti → righe; il socio 99 inesistente tralasciato', $esito, json_encode($part));
    $part = $db->query("SELECT COALESCE(id_socio, nome_ospite) AS p FROM partecipanti WHERE id_attivita = 'A-S2' ORDER BY posizione")->fetchAll(PDO::FETCH_COLUMN);
    verifica($part === ['7', 'Esterno Vecchio'], 'scheda con i soli nomi: «gialli, giulia» diventa il socio 7 (R-PART-2)', $esito, json_encode($part));
    verifica(str_contains(testo($r), '1 partecipanti rimandavano a soci che nel file non ci sono'), '...e lo si dice', $esito);
    verifica($uno("SELECT creata_il FROM pianificazione WHERE id_pianificazione = 'PI-S1'") === '2024-01-01 08:30:00', 'data-ora con fuso → UTC', $esito);
    verifica((int) $uno("SELECT numero_per_giacenza FROM carico_scarico_magazzino") === 4 && (int) $uno('SELECT SUM(numero_per_in_giro) FROM dettaglio_trasferimento_progetti') === 2,
        'colonne calcolate ricalcolate', $esito);
    verifica($uno('SELECT nome_gruppo FROM configurazione_gruppo') === 'Gruppo Importato' && $uno('SELECT colore_blu_logo FROM configurazione_gruppo') === '#123456'
          && $uno('SELECT colore_giallo_logo FROM configurazione_gruppo') !== 'rosso' && (int) $uno('SELECT pagina_soci_utenti FROM configurazione_gruppo') === 0,
        'configurazione: nome e colori validi copiati, colore non valido scartato', $esito);
    verifica($uno("SELECT livello FROM configurazione_permessi WHERE chiave = 'movimentazione'") === 'tutti'
          && $uno("SELECT livello FROM configurazione_permessi WHERE chiave = 'articoli'") === 'admin_magazzinieri', 'permessi: livello valido copiato, inventato scartato', $esito);
    verifica((int) $uno("SELECT id_socio FROM utenti WHERE email = 'admin@prova.it'") === 1 && (int) $uno('SELECT COUNT(*) FROM utenti') === 1,
        'utenze intatte, ricollegate al loro socio', $esito);
    $r = $admin->get('index.php?p=articolo&codice=DPICSCK2020');
    verifica(str_contains(testo($r), 'In giro: 2') && str_contains(testo($r), 'Gialli, Giulia: 2'), 'i dati importati si vedono nelle pagine', $esito);

    echo "\n6. Errori: annulla tutto\n";
    $rotto = $supabase;
    $rotto['tabelle']['dettaglio_trasferimento_progetti'][0]['id_trasferimento_materiale_progetto'] = 'NON-ESISTE';
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'b.json', json_encode($rotto), 'application/json');
    $file2 = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $db->exec("UPDATE soci SET nome = 'Mariolino' WHERE id_socio = 1");
    $admin->get('index.php?p=importa&file=' . rawurlencode($file2));
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file2), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione annullata, i dati non sono cambiati. Tabella «dettaglio_trasferimento_progetti», riga 1: la riga rimanda a un dato che nel file non c\'è'),
        'riga che rimanda a un trasferimento inesistente: messaggio chiaro', $esito, mb_substr(testo($r), 0, 400));
    verifica($uno('SELECT nome FROM soci WHERE id_socio = 1') === 'Mariolino' && (int) $uno('SELECT COUNT(*) FROM soci') === 2, '...e i dati sono quelli di prima', $esito);
    $admin->post('index.php?p=importa&file=' . rawurlencode($file2), ['azione' => 'scarta']);
    clearstatcache();
    verifica(!is_file("$cartella/dati/importazioni/$file2"), 'Annulla: il file in attesa si cancella', $esito);

    echo "\n7. Giro completo con una copia di GIC-PHP\n";
    $db->exec("INSERT INTO partecipanti (id_progetto, posizione, nome_ospite) VALUES ('P-S1', 5, 'Ospite del progetto')");
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copiaGic = $admin->get($r['location'])['corpo'];
    $partPrima = (int) $uno('SELECT COUNT(*) FROM partecipanti');
    $db->exec("DELETE FROM attivita WHERE id_attivita = 'A-S2'");
    $db->exec("UPDATE soci SET cognome = 'Cambiato' WHERE id_socio = 7");
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $copiaGic, 'application/json');
    $file3 = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $r = $admin->get('index.php?p=importa&file=' . rawurlencode($file3));
    verifica(str_contains(testo($r), 'File di GIC-PHP') && !str_contains(testo($r), 'Colonne del file che GIC-PHP non usa'), 'riconosciuta come copia di GIC-PHP, nessuna colonna ignorata', $esito);
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file3), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione completata') && (int) $uno('SELECT COUNT(*) FROM attivita') === 2
          && $uno('SELECT cognome FROM soci WHERE id_socio = 7') === 'Gialli' && (int) $uno('SELECT COUNT(*) FROM partecipanti') === $partPrima,
        'ripristino: tutto torna com\'era, partecipanti compresi', $esito);

    echo "\n8. Permessi\n";
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '7', 'email' => 'giulia@prova.it', 'ruolo' => 'utente']);
    $giulia = new Browser($base);
    $giulia->get('index.php?p=login');
    $giulia->post('index.php?p=login', ['email' => 'giulia@prova.it', 'password' => Browser::passwordTemporanea($r['corpo'])]);
    $giulia->get('index.php?p=cambia-password');
    $giulia->post('index.php?p=cambia-password', ['nuova' => 'Giulia-Nuova-1', 'conferma' => 'Giulia-Nuova-1']);
    $r = $giulia->get('index.php?p=importa');
    verifica($r['stato'] === 403, 'un utente non apre l\'importazione', $esito, (string) $r['stato']);
    $r = $giulia->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'x.json', $json, 'application/json');
    verifica($r['stato'] === 403, '...né carica un file', $esito);
    $r = $giulia->get('index.php?p=rendiconto&anno=2024');
    verifica($r['stato'] === 200 && riquadro($r, 'totale') === 2 && str_contains($r['corpo'], 'href="index.php?p=rendiconto"'), 'il rendiconto è per tutti, ed è nel menu', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
