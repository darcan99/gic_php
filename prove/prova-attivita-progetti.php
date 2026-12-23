<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-attivita-progetti.php
 *  Descrizione ..: Prova via HTTP di attività, progetti, uscite, partecipanti
 *                  (R-PART-2, R-USC-1/2), compilatore (R-COMP-1),
 *                  movimentazione del materiale (R-MOV-1/2, R-GIRO-1/2),
 *                  trasformazione in uscita (R-TRAS-1), CSV e permessi.
 *
 *                  Uso:
 *                    php prove/prova-attivita-progetti.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.27.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  Chi può modificare attività, progetti e uscite (R-REL-1).
 *  0.25.0 2026-12-23  D.Candela  Consegna diretta dalla scheda articolo (R-MOV-3).
 *  0.25.1 2026-12-23  D.Candela  Avviso sugli articoli scaduti nella consegna da attività e progetti.
 *  0.26.0 2026-12-23  D.Candela  Consegna di più articoli in una volta (R-MOV-4).
 *  0.27.0 2026-12-23  D.Candela  Riconsegna di tutto il materiale in una volta (R-MOV-5).
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-attivita-progetti.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** Il valore di un parametro nell'indirizzo del reindirizzamento. */
function daLocation(array $r, string $nome): string
{
    return preg_match('/[?&]' . preg_quote($nome, '/') . '=([^&#]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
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
               (1, 'Mario', 'Rossi', 2001, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 0), (4, 'Sara', 'Neri', 2018, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $db->exec("INSERT INTO magazzinieri (id_magazziniere, id_socio) VALUES (50, 1)");
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione) VALUES
               ('CASCO-01', 'DPICSC', 'Kong', 2022), ('CASCO-02', 'DPICSC', 'Petzl', 2021)");
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, codice_articolo, carico_scarico, pezzi_nuovi, data_carico)
               VALUES ('c1', 'CASCO-01', 'Carico', 5, '2026-01-10'), ('c2', 'CASCO-02', 'Carico', 1, '2026-01-10')");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $admin->get('index.php?p=attivita');
    echo "Istanza di prova: $base\n";

    // ------------------------------------------------------------------
    echo "\n1. Attività e partecipanti (R-COMP-1, R-PART-2)\n";
    $att = ['data_attivita' => '2026-03-14', 'tipo_attivita' => 'Rilievo', 'topos_attivita' => 'Grotta Grande - Monte Prova',
            'descrizione_attivita' => 'Rilievo del ramo nord', 'organizzatore' => 'Bianchi, Anna', 'note' => '',
            'link_allegati' => 'esempio.it/foto', 'partecipanti' => ['2', '4'], 'ospiti' => "Paolo Esterno\n  rossi, mario \nPaolo esterno\n"];
    $r = $admin->post('index.php?p=attivita-modulo', ['data_attivita' => ''] + $att);
    verifica(str_contains(testo($r), "La data dell'attività è obbligatoria"), 'data vuota: rifiutata', $esito);
    verifica(str_contains($r['corpo'], 'Grotta Grande - Monte Prova') && str_contains($r['corpo'], 'value="4" id="part-4" checked'), '...e il modulo conserva quanto scritto', $esito);
    $r = $admin->post('index.php?p=attivita-modulo', ['data_attivita' => '2026-02-30'] + $att);
    verifica(str_contains(testo($r), 'obbligatoria'), 'data inesistente (30 febbraio): rifiutata', $esito);
    $r = $admin->post('index.php?p=attivita-modulo', $att);
    $a1 = daLocation($r, 'id');
    verifica($r['stato'] === 302 && $a1 !== '', 'attività registrata', $esito, (string) $r['stato']);
    verifica((int) $uno("SELECT id_socio FROM attivita WHERE id_attivita = '$a1'") === 1, 'R-COMP-1: compilatore = socio dell\'utente', $esito);
    verifica($uno("SELECT link_allegati FROM attivita WHERE id_attivita = '$a1'") === 'https://esempio.it/foto', 'link senza https://: aggiunto', $esito);
    $part = $db->query("SELECT id_socio, nome_ospite FROM partecipanti WHERE id_attivita = '$a1' ORDER BY posizione")->fetchAll();
    verifica(array_column($part, 'id_socio') === [2, 4, 1, null] && $part[3]['nome_ospite'] === 'Paolo Esterno',
        'R-PART-2: soci, poi «rossi, mario» diventa il socio 1, ospite doppio tolto', $esito, json_encode($part));
    $r = $admin->get('index.php?p=attivita-scheda&id=' . $a1);
    verifica($r['stato'] === 200 && str_contains(testo($r), '2026/03/14 Rilievo Grotta Grande - Monte Prova'), 'scheda con l\'etichetta dell\'originale', $esito);
    verifica(str_contains($r['corpo'], 'class="gic-ospite"') && str_contains($r['corpo'], 'href="https://esempio.it/foto"'), '...ospite segnato e link agli allegati', $esito);
    $r = $admin->post('index.php?p=attivita-modulo', ['partecipanti' => ['999']] + $att);
    verifica(str_contains(testo($r), 'non esiste più'), 'socio inesistente fra i partecipanti: rifiutato', $esito);

    $db->exec("UPDATE utenti SET id_socio = 2 WHERE email = 'admin@prova.it'");
    $admin->get('index.php?p=attivita-modulo&id=' . $a1);
    $r = $admin->post('index.php?p=attivita-modulo&id=' . $a1, ['descrizione_attivita' => 'Rilievo del ramo nord, secondo giorno', 'link_allegati' => '', 'ospiti' => ''] + $att);
    verifica($r['stato'] === 302 && (int) $uno("SELECT id_socio FROM attivita WHERE id_attivita = '$a1'") === 1,
        'R-COMP-1: in modifica il compilatore non cambia, anche se cambia chi scrive', $esito);
    verifica($uno("SELECT link_allegati FROM attivita WHERE id_attivita = '$a1'") === null
          && (int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_attivita = '$a1'") === 2, 'link vuoto → nessun link; partecipanti riscritti', $esito);
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");

    $r = $admin->get('index.php?p=attivita-modulo&clona=' . $a1);
    verifica(str_contains($r['corpo'], 'value="' . date('Y-m-d') . '"') && str_contains($r['corpo'], 'Clona attività'), 'clona: data di oggi', $esito);
    $r = $admin->post('index.php?p=attivita-modulo&clona=' . $a1, ['data_attivita' => '2025-07-01', 'tipo_attivita' => 'Palestra',
        'topos_attivita' => 'Palestra di roccia', 'ospiti' => '', 'partecipanti' => ['4']] + $att);
    $a2 = daLocation($r, 'id');
    verifica($a2 !== '' && $a2 !== $a1 && (int) $uno('SELECT COUNT(*) FROM attivita') === 2, '...e la copia è un\'attività nuova', $esito);

    $r = $admin->get('index.php?p=attivita');
    verifica(preg_match_all('/data-attivita="/', $r['corpo']) === 2 && strpos($r['corpo'], $a1) < strpos($r['corpo'], $a2), 'elenco dalla più recente', $esito);
    $r = $admin->get('index.php?p=attivita&anno=2025');
    verifica(preg_match_all('/data-attivita="/', $r['corpo']) === 1 && str_contains($r['corpo'], $a2), 'filtro per anno', $esito);
    $r = $admin->get('index.php?p=attivita&testo=secondo+giorno');
    verifica(preg_match_all('/data-attivita="/', $r['corpo']) === 1 && str_contains($r['corpo'], $a1), 'ricerca nella descrizione', $esito);
    $r = $admin->get('index.php?p=attivita&testo=Neri');
    verifica(preg_match_all('/data-attivita="/', $r['corpo']) === 0, '...la ricerca non guarda i partecipanti, come nell\'originale', $esito);
    $r = $admin->get('index.php?p=attivita-csv&tipo=Rilievo');
    verifica(str_contains($r['corpo'], 'Attività;Data;Tipo;Luogo;Descrizione;Compilatore;Organizzatore;Partecipanti;Note;Link ad allegati')
          && str_contains($r['corpo'], '14/03/2026;Rilievo') && str_contains($r['corpo'], 'Bianchi, Anna; Neri, Sara') && !str_contains($r['corpo'], 'Palestra'),
        'CSV filtrato con le colonne dell\'originale', $esito);
    $r = $admin->get('index.php?p=attivita-scheda&id=' . $a2);
    verifica(str_contains($r['corpo'], 'p=attivita-scheda&amp;id=' . $a1) && str_contains(testo($r), 'Successiva'), 'frecce: dalla più vecchia si va alla successiva', $esito);

    // ------------------------------------------------------------------
    echo "\n2. Movimentazione su un'attività (R-MOV-1/2, R-GIRO)\n";
    // Un trasferimento ancora vuoto, come ne restano dalle versioni precedenti alla 0.26.
    $vuoto = static function (string $tipo, string $dest, int $socio) use ($db): string {
        $id = 'tr-' . bin2hex(random_bytes(8));
        $db->prepare("INSERT INTO trasferimento_materiale_$tipo (id_trasferimento_materiale_$tipo, id_$tipo, id_socio, id_magazziniere) VALUES (?, ?, ?, 50)")->execute([$id, $dest, $socio]);
        return $id;
    };
    $admin->get('index.php?p=trasferimento&tipo=attivita&dest=' . $a1);
    $r = $admin->post('index.php?p=trasferimento&tipo=attivita&dest=' . $a1, ['id_socio' => '', 'id_magazziniere' => '50', 'data' => '2026-03-14', 'pezzi' => ['CASCO-01' => '1'], 'completo' => '1']);
    verifica(str_contains(testo($r), 'socio che preleva è obbligatorio'), 'trasferimento senza socio: rifiutato', $esito);
    $r = $admin->post('index.php?p=trasferimento&tipo=attivita&dest=' . $a1, ['id_socio' => '4', 'id_magazziniere' => '50', 'data' => '2026-03-14', 'pezzi' => ['CASCO-01' => ''], 'completo' => '1']);
    verifica(str_contains(testo($r), 'almeno un articolo') && (int) $uno('SELECT COUNT(*) FROM trasferimento_materiale_attivita') === 0, 'senza articoli: rifiutato, niente trasferimenti vuoti', $esito);
    $t1 = $vuoto('attivita', $a1, 4);
    $r = $admin->get('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1);
    verifica(str_contains(testo($r), 'CASCO-01 (disponibili: 5)'), 'il modulo mostra la disponibilità', $esito);
    $cons = ['codice_articolo' => 'CASCO-01', 'pezzi' => '6', 'data' => '2026-03-14'];
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1, $cons);
    verifica(str_contains(testo($r), 'al massimo 5 pezzi'), 'R-MOV-1: oltre la disponibilità: rifiutata', $esito);
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1, ['pezzi' => '0'] + $cons);
    verifica(str_contains(testo($r), 'intero maggiore di 0'), 'zero pezzi: rifiutato', $esito);
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1, ['pezzi' => '3'] + $cons);
    verifica($r['stato'] === 302 && (int) $uno("SELECT disponibilita FROM (SELECT 5 - COALESCE(SUM(numero_per_in_giro),0) AS disponibilita FROM dettaglio_trasferimento_attivita WHERE codice_articolo='CASCO-01') x") === 2,
        'consegna di 3 caschi: disponibilità 2', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CASCO-01');
    verifica(str_contains(testo($r), 'In giro: 3') && str_contains(testo($r), 'Disponibilità: 2'), 'la scheda articolo vede l\'in giro', $esito);
    verifica(str_contains($r['corpo'], 'data-gic="attivita-progetti"') && str_contains(testo($r), 'Neri, Sara: 3'), '...e la sezione «Attività e progetti» dice dove e chi', $esito);
    $db->exec("UPDATE materiale SET rottamato = 1 WHERE codice_articolo = 'CASCO-02'");
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1, ['codice_articolo' => 'CASCO-02', 'pezzi' => '1', 'data' => '2026-03-14']);
    verifica(str_contains(testo($r), 'rottamato'), 'articolo rottamato: non si consegna', $esito);
    $db->exec("UPDATE materiale SET rottamato = 0 WHERE codice_articolo = 'CASCO-02'");

    $ric = ['codice_articolo' => 'CASCO-01', 'pezzi' => '4', 'data' => '2026-03-15', 'id_magazziniere' => '50'];
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1 . '&riconsegna=1', $ric);
    verifica(str_contains(testo($r), 'al massimo 3 pezzi'), 'R-MOV-2: riconsegna oltre l\'in giro del socio: rifiutata', $esito);
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1 . '&riconsegna=1', ['pezzi' => '2'] + $ric);
    verifica($r['stato'] === 302 && (int) $uno("SELECT SUM(numero_per_in_giro) FROM dettaglio_trasferimento_attivita") === 1, 'riconsegna di 2: in giro 1', $esito);
    $t2 = $vuoto('attivita', $a1, 2);
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t2 . '&riconsegna=1', ['pezzi' => '1'] + $ric);
    verifica(str_contains(testo($r), 'non ha pezzi di questo articolo da riconsegnare'), 'un altro socio non riconsegna il materiale di Neri', $esito);
    $ric2 = ['id_magazziniere' => ''] + $ric;
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&trasf=' . $t1 . '&riconsegna=1', ['pezzi' => '1'] + $ric2);
    verifica((int) $uno("SELECT COUNT(*) FROM trasferimento_materiale_attivita WHERE id_attivita = '$a1' AND id_socio = 4") === 2,
        'riconsegna a un altro magazziniere (nessuno): nuovo trasferimento per lo stesso socio', $esito);
    $consegna = (string) $uno("SELECT id_dettaglio_attivita FROM dettaglio_trasferimento_attivita WHERE ingresso_uscita = 'Consegna'");
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&id=' . $consegna, ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'Non puoi eliminare questa consegna') && (int) $uno("SELECT COUNT(*) FROM dettaglio_trasferimento_attivita") === 3,
        'R-GIRO: la consegna già riconsegnata non si elimina', $esito);
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&id=' . $consegna, ['codice_articolo' => 'CASCO-01', 'pezzi' => '2', 'data' => '2026-03-14']);
    verifica(str_contains(testo($r), 'Non puoi modificare questa consegna'), '...e non si riduce sotto le riconsegne', $esito);
    $r = $admin->post('index.php?p=riga-materiale&tipo=attivita&id=' . $consegna, ['codice_articolo' => 'CASCO-01', 'pezzi' => '5', 'data' => '2026-03-14']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT pezzi_consegnati FROM dettaglio_trasferimento_attivita WHERE id_dettaglio_attivita = '$consegna'") === 5,
        'in modifica i pezzi della riga tornano disponibili: 5 su 5', $esito);
    $r = $admin->post('index.php?p=trasferimento&tipo=attivita&id=' . $t1, ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'Impossibile eliminare il trasferimento') && (int) $uno('SELECT COUNT(*) FROM trasferimento_materiale_attivita') === 3,
        'R-GIRO: il trasferimento con le consegne non si elimina se restano riconsegne', $esito);
    $r = $admin->get('index.php?p=attivita-scheda&id=' . $a1);
    verifica(str_contains($r['corpo'], 'data-riepilogo="CASCO-01"') && preg_match('/data-riepilogo="CASCO-01".*?<td class="text-center">5<\/td><td class="text-center">3<\/td>.*?>2</s', $r['corpo']) === 1,
        'riepilogo: consegnati 5, riconsegnati 3, in giro 2', $esito);
    $r = $admin->get('index.php?p=materiale-csv&tipo=attivita&id=' . $a1);
    verifica(str_contains($r['corpo'], 'Data;Tipo;Articolo;Codice;Pezzi;Nr pezzi consegnati;Nr pezzi riconsegnati;Socio che preleva;Magazziniere')
          && substr_count($r['corpo'], 'CASCO-01') === 3, 'CSV del materiale', $esito);

    // ------------------------------------------------------------------
    echo "\n3. Progetti\n";
    $prog = ['descrizione_progetto' => 'Campagna Monte Prova', 'tipo_progetto' => 'Esplorazione/scavo', 'topos_progetto' => 'Monte Prova',
             'organizzatore' => 'Rossi, Mario', 'data_inizio_progetto' => '2026-04-01', 'data_fine_progetto' => '', 'chiuso' => '0', 'note' => '',
             'partecipanti' => ['1'], 'ospiti' => ''];
    $r = $admin->post('index.php?p=progetto-modulo', ['descrizione_progetto' => ' '] + $prog);
    verifica(str_contains(testo($r), 'titolo del progetto è obbligatorio'), 'titolo vuoto: rifiutato', $esito);
    $r = $admin->post('index.php?p=progetto-modulo', ['data_fine_progetto' => '2026-03-01'] + $prog);
    verifica(str_contains(testo($r), 'non può essere anteriore'), 'fine prima dell\'inizio: rifiutata', $esito);
    $r = $admin->post('index.php?p=progetto-modulo', $prog);
    $p1 = daLocation($r, 'id');
    verifica($p1 !== '' && (int) $uno("SELECT anno_progetto FROM progetti WHERE id_progetto = '$p1'") === 2026, 'progetto creato, anno calcolato', $esito);
    $r = $admin->post('index.php?p=progetto-modulo', ['descrizione_progetto' => 'Corso 2024', 'chiuso' => '1', 'data_inizio_progetto' => '2024-09-01'] + $prog);
    $p2 = daLocation($r, 'id');
    $r = $admin->get('index.php?p=progetti');
    verifica(str_contains($r['corpo'], $p1) && !str_contains($r['corpo'], $p2), 'elenco: di serie solo gli aperti', $esito);
    $r = $admin->get('index.php?p=progetti&stato=tutti');
    verifica(str_contains($r['corpo'], $p1) && str_contains($r['corpo'], $p2), '...«Tutti» mostra anche i chiusi', $esito);
    $r = $admin->get('index.php?p=progetti-csv&stato=tutti');
    verifica(str_contains($r['corpo'], 'Progetto;Titolo;Compilatore;Referente;Partecipanti;Inizio;Fine;Chiuso') && str_contains($r['corpo'], 'Corso 2024;Rossi, Mario;Rossi, Mario;Rossi, Mario;01/09/2024;;Sì'),
        'CSV dei progetti', $esito);
    $r = $admin->get('index.php?p=progetto-modulo&clona=' . $p2);
    verifica(str_contains($r['corpo'], 'value="Corso 2024 (copia)"') && str_contains($r['corpo'], '<option value="0">No</option><option value="1">Sì'), 'clona: titolo « (copia)», aperto', $esito);

    // ------------------------------------------------------------------
    echo "\n4. Uscite (R-USC-1/2)\n";
    $r = $admin->get('index.php?p=uscita&progetto=' . $p1 . '&modifica=1');
    verifica(str_contains($r['corpo'], 'value="Rossi, Mario"') && str_contains($r['corpo'], 'value="1" id="part-1" checked'), 'nuova uscita: parte con referente e partecipanti del progetto', $esito);
    $usc = ['data_uscita' => '2026-04-10', 'tipo_uscita' => 'Esplorazione/scavo', 'topos_uscita' => 'Abisso Prova', 'descrizione_uscita' => '',
            'organizzatore' => 'Rossi, Mario', 'note' => '', 'link_allegati' => 'http://album.it/1', 'partecipanti' => ['1', '2'], 'ospiti' => 'Guida Locale'];
    $r = $admin->post('index.php?p=uscita&progetto=' . $p1 . '&modifica=1', $usc);
    $u1 = (string) $uno("SELECT id_uscita FROM uscite_di_progetto WHERE progetto_padre = '$p1'");
    $r = $admin->get('index.php?p=progetto&id=' . $p1 . '&scheda=uscite');
    verifica(str_contains(testo($r), 'Aggiunti ai partecipanti del progetto: Bianchi, Anna; Guida Locale'), 'R-USC-1: i nuovi entrano nel progetto, e lo si dice', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_progetto = '$p1'") === 3, '...3 partecipanti nel progetto', $esito);
    $r = $admin->post('index.php?p=uscita&progetto=' . $p1 . '&modifica=1', ['data_uscita' => '2026-04-20', 'partecipanti' => ['2'], 'ospiti' => ''] + $usc);
    $u2 = (string) $uno("SELECT id_uscita FROM uscite_di_progetto WHERE progetto_padre = '$p1' AND data_uscita = '2026-04-20'");
    $admin->get('index.php?p=uscita&id=' . $u1 . '&modifica=1');
    $r = $admin->post('index.php?p=uscita&id=' . $u1 . '&modifica=1', ['partecipanti' => ['1'], 'ospiti' => ''] + $usc);
    $r = $admin->get('index.php?p=progetto&id=' . $p1 . '&scheda=uscite');
    verifica(str_contains($r['corpo'], 'data-gic="proposte"') && str_contains(testo($r), 'Guida Locale') && !preg_match('/data-gic="proposte".*Bianchi, Anna.*<\/form>/sU', $r['corpo']),
        'R-USC-2: si propone di togliere l\'ospite, non Anna che è in un\'altra uscita', $esito);
    $r = $admin->post('index.php?p=progetto&id=' . $p1, ['azione' => 'togli-partecipanti', 'chiavi' => ['o:guida locale']]);
    verifica((int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_progetto = '$p1' AND nome_ospite IS NOT NULL") === 0
          && (int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_progetto = '$p1'") === 2, '...confermata: l\'ospite esce dal progetto', $esito);
    $r = $admin->get('index.php?p=progetto&id=' . $p1);
    verifica(!str_contains($r['corpo'], 'data-gic="proposte"') && str_contains($r['corpo'], 'href="http://album.it/1"'), 'proposta chiusa; allegati delle uscite nella scheda', $esito);
    $r = $admin->get('index.php?p=uscita&id=' . $u1);
    verifica(str_contains($r['corpo'], 'p=uscita&amp;id=' . $u2) && str_contains(testo($r), 'Successiva'), 'uscita: freccia verso la successiva', $esito);
    $r = $admin->post('index.php?p=uscita&id=' . $u2, ['azione' => 'elimina']);
    $r = $admin->get('index.php?p=progetto&id=' . $p1 . '&scheda=uscite');
    verifica((int) $uno("SELECT COUNT(*) FROM uscite_di_progetto WHERE progetto_padre = '$p1'") === 1 && str_contains(testo($r), 'Bianchi, Anna'),
        'eliminata l\'uscita di Anna: si propone di toglierla dal progetto', $esito);
    $admin->post('index.php?p=progetto&id=' . $p1, ['azione' => 'tieni-partecipanti']);
    verifica((int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_progetto = '$p1' AND id_socio = 2") === 1, '«Lascia tutto com\'è»: Anna resta', $esito);
    $r = $admin->get('index.php?p=progetti-csv&uscite=' . $p1);
    verifica(str_contains($r['corpo'], 'Data;Tipo;Luogo;Descrizione;Compilatore;Organizzatore;Partecipanti;Note;Link ad allegati') && str_contains($r['corpo'], '10/04/2026;Esplorazione/scavo;Abisso Prova'),
        'CSV delle uscite', $esito);

    // ------------------------------------------------------------------
    echo "\n5. Trasforma in uscita (R-TRAS-1)\n";
    $r = $admin->post('index.php?p=attivita-scheda&id=' . $a1, ['azione' => 'trasforma', 'verso' => 'esistente', 'id_progetto' => '']);
    verifica(str_contains(testo($r), 'Scegli il progetto'), 'verso un progetto esistente senza sceglierlo: rifiutato', $esito);
    $r = $admin->post('index.php?p=attivita-scheda&id=' . $a1, ['azione' => 'trasforma', 'verso' => 'esistente', 'id_progetto' => $p1]);
    verifica($r['stato'] === 302 && daLocation($r, 'id') === $p1, 'trasformata: si apre il progetto', $esito, $r['location']);
    verifica((int) $uno("SELECT COUNT(*) FROM attivita WHERE id_attivita = '$a1'") === 0, 'l\'attività non c\'è più', $esito);
    $nuova = $db->query("SELECT * FROM uscite_di_progetto WHERE progetto_padre = '$p1' AND data_uscita = '2026-03-14'")->fetch();
    verifica($nuova !== false && $nuova['topos_uscita'] === 'Grotta Grande - Monte Prova' && (int) $nuova['id_socio'] === 1 && $nuova['tipo_uscita'] === 'Rilievo',
        'l\'uscita ha i dati e il compilatore dell\'attività', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_progetto = '$p1' AND id_socio = 4") === 1
          && (int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_uscita = '{$nuova['id_uscita']}'") === 2, 'partecipanti aggiunti al progetto e all\'uscita', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM trasferimento_materiale_progetto WHERE id_progetto = '$p1'") === 3
          && (int) $uno('SELECT COUNT(*) FROM dettaglio_trasferimento_progetti') === 3 && (int) $uno('SELECT COUNT(*) FROM trasferimento_materiale_attivita') === 0,
        'il materiale è passato al progetto', $esito);
    $r = $admin->get('index.php?p=articolo&codice=CASCO-01');
    verifica(str_contains(testo($r), 'In giro: 2') && str_contains(testo($r), 'Campagna') === false && str_contains(testo($r), 'Esplorazione/scavo Monte Prova'),
        'l\'articolo ora risulta in giro nel progetto', $esito);
    $r = $admin->post('index.php?p=attivita-scheda&id=' . $a2, ['azione' => 'trasforma', 'verso' => 'nuovo', 'titolo' => '', 'tipo_progetto' => '']);
    verifica(str_contains(testo($r), 'titolo del nuovo progetto è obbligatorio'), 'progetto nuovo senza titolo: rifiutato', $esito);
    $r = $admin->post('index.php?p=attivita-scheda&id=' . $a2, ['azione' => 'trasforma', 'verso' => 'nuovo', 'titolo' => 'Palestra 2025', 'tipo_progetto' => 'Palestra']);
    $p3 = daLocation($r, 'id');
    verifica($p3 !== '' && $uno("SELECT CONCAT(descrizione_progetto, '|', tipo_progetto, '|', data_inizio_progetto, '|', chiuso) FROM progetti WHERE id_progetto = '$p3'") === 'Palestra 2025|Palestra|2025-07-01|0',
        'verso un progetto nuovo: titolo, tipo, inizio = data dell\'attività, aperto', $esito);

    // ------------------------------------------------------------------
    echo "\n6. Eliminazioni protette\n";
    $r = $admin->post('index.php?p=progetto&id=' . $p1, ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'eliminali prima, oppure segna il progetto come chiuso') && str_contains($r['corpo'], 'value="chiudi"'),
        'progetto con uscite: non si elimina, si propone di chiuderlo', $esito);
    $admin->post('index.php?p=progetto&id=' . $p1, ['azione' => 'chiudi']);
    verifica((int) $uno("SELECT chiuso FROM progetti WHERE id_progetto = '$p1'") === 1, '...e si chiude', $esito);
    $admin->get('index.php?p=progetto&id=' . $p2);
    $r = $admin->post('index.php?p=progetto&id=' . $p2, ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM progetti WHERE id_progetto = '$p2'") === 0
          && (int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_progetto = '$p2'") === 0, 'progetto vuoto: eliminato con i suoi partecipanti', $esito);

    // ------------------------------------------------------------------
    echo "\n7. Permessi\n";
    $r = $admin->post('index.php?p=utenze', ['azione' => 'crea', 'id_socio' => '4', 'email' => 'sara@prova.it', 'ruolo' => 'utente']);
    $sara = new Browser($base);
    $sara->get('index.php?p=login');
    $sara->post('index.php?p=login', ['email' => 'sara@prova.it', 'password' => Browser::passwordTemporanea($r['corpo'])]);
    $sara->get('index.php?p=cambia-password');
    $sara->post('index.php?p=cambia-password', ['nuova' => 'Sara-Nuova-1', 'conferma' => 'Sara-Nuova-1']);
    $r = $sara->get('index.php?p=progetto&id=' . $p1 . '&scheda=materiale');
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'Consegna materiale') && !str_contains($r['corpo'], 'Altri articoli') && str_contains($r['corpo'], 'data-riepilogo="CASCO-01"'),
        'un utente vede il materiale ma senza pulsanti', $esito);
    $r = $sara->post('index.php?p=trasferimento&tipo=progetto&dest=' . $p1, ['id_socio' => '4', 'id_magazziniere' => '']);
    verifica($r['stato'] === 403 && (int) $uno('SELECT COUNT(*) FROM trasferimento_materiale_progetto') === 3, 'POST di un trasferimento: 403', $esito);
    $sara->get('index.php?p=attivita-modulo');
    $r = $sara->post('index.php?p=attivita-modulo', $att);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM attivita WHERE id_socio = 4") === 1, 'policy 1: ogni utente crea attività, con sé come compilatore', $esito);
    $r = $sara->get('index.php?p=home');
    verifica(str_contains($r['corpo'], 'href="index.php?p=attivita"') && str_contains($r['corpo'], 'href="index.php?p=progetti"'), 'Attività e Progetti nel menu', $esito);
    $r = $sara->get('index.php?p=socio&id=4');
    verifica(str_contains($r['corpo'], 'p=progetto&amp;id=' . $p1) && str_contains($r['corpo'], 'p=uscita&amp;id='), 'la scheda del socio porta a progetti e uscite', $esito);

    // ------------------------------------------------------------------
    echo "\n8. Chi può modificare (R-REL-1)\n";
    $schedaP = 'index.php?p=progetto&id=' . $p1;
    $conta = static fn(string $t, string $dove = '1'): int => (int) $uno("SELECT COUNT(*) FROM $t WHERE $dove");
    verifica((int) $uno('SELECT relazioni_solo_proprie FROM configurazione_gruppo') === 1, 'di serie ognuno modifica solo le proprie', $esito);
    $db->exec("INSERT INTO attivita (id_attivita, data_compilazione, data_attivita, tipo_attivita, topos_attivita, id_socio) VALUES
        ('rel-mia', CURDATE(), '2026-03-01', 'Rilievo', 'Mia', 4), ('rel-altrui', CURDATE(), '2026-03-02', 'Rilievo', 'Altrui', 1), ('rel-orfana', CURDATE(), '2026-03-03', 'Rilievo', 'Orfana', NULL)");
    $r = $sara->get('index.php?p=attivita-scheda&id=rel-altrui');
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], '> Modifica</a>') && !str_contains($r['corpo'], 'value="elimina"') && !str_contains($r['corpo'], 'data-gic="trasforma"') && str_contains($r['corpo'], '> Clona</a>'),
        'attività di un altro: si legge e si clona, senza Modifica, Trasforma, Elimina', $esito);
    verifica($sara->get('index.php?p=attivita-modulo&id=rel-altrui')['stato'] === 403, '...il modulo di modifica: 403', $esito);
    verifica($sara->get('index.php?p=attivita-modulo&clona=rel-altrui')['stato'] === 200, '...il modulo per clonarla si apre', $esito);
    verifica($sara->post('index.php?p=attivita-modulo&id=rel-altrui', ['topos_attivita' => 'Cambiata'] + $att)['stato'] === 403
          && $uno("SELECT topos_attivita FROM attivita WHERE id_attivita = 'rel-altrui'") === 'Altrui', '...POST di modifica: 403, niente cambia', $esito);
    verifica($sara->post('index.php?p=attivita-scheda&id=rel-altrui', ['azione' => 'elimina'])['stato'] === 403 && $conta('attivita', "id_attivita = 'rel-altrui'") === 1, '...POST di eliminazione: 403', $esito);
    verifica($sara->post('index.php?p=attivita-scheda&id=rel-altrui', ['azione' => 'trasforma', 'verso' => 'nuovo', 'titolo' => 'Rubata'])['stato'] === 403
          && $conta('attivita', "id_attivita = 'rel-altrui'") === 1 && $conta('progetti', "descrizione_progetto = 'Rubata'") === 0, '...POST di trasformazione: 403', $esito);
    verifica($sara->post('index.php?p=attivita-scheda&id=rel-orfana', ['azione' => 'elimina'])['stato'] === 403, 'un\'attività senza compilatore è degli admin', $esito);
    $r = $sara->get('index.php?p=attivita-scheda&id=rel-mia');
    verifica(str_contains($r['corpo'], '> Modifica</a>') && str_contains($r['corpo'], 'value="elimina"'), 'la propria attività ha i pulsanti', $esito);
    $r = $sara->post('index.php?p=attivita-modulo&id=rel-mia', ['topos_attivita' => 'Mia cambiata'] + $att);
    verifica($r['stato'] === 302 && $uno("SELECT topos_attivita FROM attivita WHERE id_attivita = 'rel-mia'") === 'Mia cambiata', '...e si modifica', $esito);

    $r = $sara->get($schedaP);
    verifica(!str_contains($r['corpo'], '> Modifica</a>') && !str_contains($r['corpo'], 'value="elimina"') && str_contains($r['corpo'], 'Registra uscita'), 'progetto di un altro: si può solo registrare un\'uscita', $esito);
    $titolo = $uno("SELECT descrizione_progetto FROM progetti WHERE id_progetto = '$p1'");
    $db->exec("UPDATE progetti SET chiuso = 0 WHERE id_progetto = '$p1'");
    verifica($sara->post('index.php?p=progetto-modulo&id=' . $p1, ['descrizione_progetto' => 'Cambiato', 'data_inizio_progetto' => '2026-01-01'])['stato'] === 403
          && $uno("SELECT descrizione_progetto FROM progetti WHERE id_progetto = '$p1'") === $titolo, '...POST di modifica: 403', $esito);
    verifica($sara->post($schedaP, ['azione' => 'chiudi'])['stato'] === 403 && (int) $uno("SELECT chiuso FROM progetti WHERE id_progetto = '$p1'") === 0, '...POST di chiusura: 403', $esito);
    verifica($sara->post($schedaP, ['azione' => 'elimina'])['stato'] === 403, '...POST di eliminazione: 403', $esito);
    $prima = $conta('partecipanti', "id_progetto = '$p1'");
    $sara->post($schedaP, ['azione' => 'togli-partecipanti', 'chiavi' => ['s:1', 's:2', 's:3']]);
    verifica($prima > 0 && $conta('partecipanti', "id_progetto = '$p1'") === $prima, '...non si tolgono partecipanti che non erano stati proposti', $esito);

    $db->exec("INSERT INTO uscite_di_progetto (id_uscita, data_compilazione, progetto_padre, data_uscita, tipo_uscita, topos_uscita, id_socio) VALUES
        ('relu-altrui', CURDATE(), '$p1', '2026-03-04', 'Rilievo', 'Altrui', 1)");
    $uscita = ['data_uscita' => '2026-03-05', 'tipo_uscita' => 'Rilievo', 'topos_uscita' => 'Di Sara', 'descrizione_uscita' => '', 'organizzatore' => '', 'note' => '', 'link_allegati' => ''];
    verifica($sara->get('index.php?p=uscita&id=relu-altrui')['stato'] === 200 && $sara->get('index.php?p=uscita&id=relu-altrui&modifica=1')['stato'] === 403
          && $sara->post('index.php?p=uscita&id=relu-altrui&modifica=1', $uscita)['stato'] === 403
          && $sara->post('index.php?p=uscita&id=relu-altrui', ['azione' => 'elimina'])['stato'] === 403 && $conta('uscite_di_progetto', "id_uscita = 'relu-altrui' AND topos_uscita = 'Altrui'") === 1,
        'uscita di un altro: si legge, ma non si modifica né si elimina', $esito);
    $sara->get('index.php?p=uscita&progetto=' . $p1 . '&modifica=1');
    $r = $sara->post('index.php?p=uscita&progetto=' . $p1 . '&modifica=1', $uscita);
    $us = (string) $uno("SELECT id_uscita FROM uscite_di_progetto WHERE topos_uscita = 'Di Sara'");
    verifica($r['stato'] === 302 && $us !== '', 'in un progetto altrui si registra la propria uscita', $esito);
    $r = $sara->post('index.php?p=uscita&id=' . $us . '&modifica=1', ['topos_uscita' => 'Di Sara 2'] + $uscita);
    verifica($r['stato'] === 302 && $uno("SELECT topos_uscita FROM uscite_di_progetto WHERE id_uscita = '$us'") === 'Di Sara 2', '...e la si modifica', $esito);
    $db->exec("UPDATE progetti SET id_socio = 4 WHERE id_progetto = '$p1'");
    $r = $sara->post('index.php?p=uscita&id=relu-altrui&modifica=1', ['topos_uscita' => 'Corretta'] + $uscita);
    verifica($r['stato'] === 302 && $uno("SELECT topos_uscita FROM uscite_di_progetto WHERE id_uscita = 'relu-altrui'") === 'Corretta', 'chi ha compilato il progetto modifica tutte le sue uscite', $esito);

    $r = $admin->get('index.php?p=configurazione');
    verifica(preg_match('/data-interruttore="relazioni_solo_proprie".*?aria-checked="true"/s', $r['corpo']) === 1, 'Configurazione: l\'interruttore, acceso', $esito);
    verifica($admin->post('index.php?p=attivita-modulo&id=rel-altrui', ['topos_attivita' => 'Admin'] + $att)['stato'] === 302, 'l\'admin modifica tutto', $esito);
    $sara->get('index.php?p=home');
    verifica($sara->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'relazioni_solo_proprie', 'acceso' => '0'])['stato'] === 403, 'un utente non cambia l\'interruttore', $esito);
    $admin->get('index.php?p=configurazione');
    $admin->post('index.php?p=configurazione', ['azione' => 'interruttore', 'chiave' => 'relazioni_solo_proprie', 'acceso' => '0']);
    $r = $sara->post('index.php?p=attivita-modulo&id=rel-altrui', ['topos_attivita' => 'Di tutti'] + $att);
    verifica($r['stato'] === 302 && $uno("SELECT topos_attivita FROM attivita WHERE id_attivita = 'rel-altrui'") === 'Di tutti' && $sara->post('index.php?p=attivita-scheda&id=rel-orfana', ['azione' => 'elimina'])['stato'] === 302,
        'spento: tutti modificano tutto, come prima', $esito);

    // ------------------------------------------------------------------
    echo "\n9. Consegna dalla scheda dell'articolo (R-MOV-3)\n";
    $cd = 'index.php?p=consegna-articolo&articolo=CASCO-01';
    $r = $admin->get('index.php?p=articolo&codice=CASCO-01');
    verifica(str_contains($r['corpo'], 'data-gic="consegna"'), 'scheda articolo: c\'è il pulsante «Consegna»', $esito);
    $db->exec("INSERT INTO progetti (id_progetto, tipo_progetto, topos_progetto, data_inizio_progetto, chiuso) VALUES
        ('cd-senza', 'Rilievo', 'Senza titolo', '2026-02-01', 0), ('cd-chiuso', 'Rilievo', 'Chiuso', '2026-02-02', 1)");
    $r = $admin->get($cd);
    verifica(str_contains($r['corpo'], 'value="progetto:' . $p1 . '"') && str_contains($r['corpo'], 'value="attivita:rel-mia"') && !str_contains($r['corpo'], 'cd-chiuso'),
        'si propongono progetti aperti e attività, non i progetti chiusi', $esito);
    verifica(str_contains(testo($r), '01/02/2026 Rilievo Senza titolo'), '...un progetto senza titolo si riconosce lo stesso', $esito);
    verifica(str_contains($r['corpo'], 'data-gic="disponibili">3<'), '...e si vedono i pezzi disponibili', $esito);
    verifica(!str_contains($r['corpo'], 'data-gic="avviso-scaduto"'), '...senza avvisi se l\'articolo non è scaduto', $esito);
    $db->exec("UPDATE tipologia_materiale SET vita_anni = 1 WHERE codice_tipologia = 'DPICSC'");
    verifica(str_contains($admin->get($cd)['corpo'], 'data-gic="avviso-scaduto"'), '...se è scaduto lo si dice prima di consegnare', $esito);
    $v = ['destinazione' => 'attivita:rel-mia', 'id_socio' => '4', 'id_magazziniere' => '50', 'pezzi' => '4', 'data' => '2026-05-01'];
    $trasf = static fn(): int => $conta('trasferimento_materiale_attivita', "id_attivita = 'rel-mia'");
    $r = $admin->post($cd, $v);
    verifica(str_contains(testo($r), 'al massimo 3 pezzi') && $trasf() === 0, 'oltre la disponibilità: rifiutata, senza lasciare un trasferimento vuoto', $esito);
    verifica(str_contains($r['corpo'], 'value="attivita:rel-mia" selected'), '...e il modulo resta compilato', $esito);
    foreach ([['destinazione' => ''], ['destinazione' => 'soci:1'], ['destinazione' => 'attivita:inesistente'], ['id_socio' => ''], ['data' => '']] as $male) {
        $r = $admin->post($cd, $male + ['pezzi' => '1'] + $v);
        verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="errore"') && $trasf() === 0, 'rifiutata con ' . json_encode($male), $esito, "stato {$r['stato']}");
    }
    $r = $admin->post($cd, ['pezzi' => '1'] + $v);
    verifica($r['stato'] === 302 && str_contains($r['location'], 'p=articolo&codice=CASCO-01') && $trasf() === 1, 'consegna valida: si torna all\'articolo', $esito, $r['location']);
    $admin->get($cd);
    $admin->post($cd, ['pezzi' => '1'] + $v);
    verifica($trasf() === 1 && $conta('dettaglio_trasferimento_attivita', "codice_articolo = 'CASCO-01'") === 2, 'stesso socio e magazziniere: stesso trasferimento', $esito);
    $admin->get($cd);
    $admin->post($cd, ['destinazione' => 'progetto:' . $p1, 'id_magazziniere' => '', 'pezzi' => '1'] + $v);
    $r = $admin->get('index.php?p=articolo&codice=CASCO-01');
    verifica(str_contains(testo($r), 'Disponibilità: 0') && !str_contains($r['corpo'], 'data-gic="consegna"'), 'finiti i pezzi il pulsante sparisce', $esito);
    // La stessa segnalazione passando dall'attività e dal progetto. CASCO-02: un pezzo solo, reso disponibile ogni volta.
    foreach (['attivita' => 'rel-mia', 'progetto' => $p1] as $tipo => $dest) {
        $riga = "index.php?p=riga-materiale&tipo=$tipo&trasf=" . $vuoto($tipo, $dest, 4);
        $dati = ['codice_articolo' => 'CASCO-02', 'pezzi' => '1', 'data' => '2026-05-02'];
        $t = testo($admin->get($riga));
        verifica(str_contains($t, 'CASCO-02 (disponibili: 1) · SCADUTO (fine 2022)'), "$tipo: l'elenco segna gli articoli scaduti", $esito);
        $r = $admin->post($riga, $dati);
        $c = $admin->get($r['location'])['corpo'];
        verifica($r['stato'] === 302 && substr_count($c, 'è scaduto (fine 2022)') === 1 && strpos($c, 'è scaduto (fine 2022)') > (int) strpos($c, 'id="materiale"'),
            '...la consegna si registra, con un avviso nella sezione Materiale, dove la pagina si ferma', $esito, $r['location']);
        verifica(!str_contains($admin->get($r['location'])['corpo'], 'è scaduto (fine 2022)'), '...e una volta sola', $esito);
        $r = $admin->post($riga . '&riconsegna=1', $dati + ['id_magazziniere' => '50']);
        verifica($r['stato'] === 302 && !str_contains(testo($admin->get($r['location'])), 'è scaduto (fine'), '...la riconsegna non avvisa', $esito);
    }
    $db->exec("UPDATE tipologia_materiale SET vita_anni = 50 WHERE codice_tipologia = 'DPICSC'");
    $r = $admin->post($riga, $dati);
    verifica($r['stato'] === 302 && !str_contains(testo($admin->get($r['location'])), 'è scaduto (fine'), 'articolo non scaduto: nessun avviso', $esito);
    $r = $admin->get($cd);
    verifica(str_contains(testo($r), 'Nessun pezzo disponibile') && !str_contains($r['corpo'], 'name="pezzi"'), '...e la pagina lo dice', $esito);
    verifica($admin->get('index.php?p=consegna-articolo&articolo=NON-ESISTE')['stato'] === 404, 'articolo inesistente: 404', $esito);
    $r = $sara->get('index.php?p=articolo&codice=CASCO-02');
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'data-gic="consegna"'), 'senza permesso «movimentazione»: niente pulsante', $esito);
    $prima = $trasf();
    verifica($sara->get($cd)['stato'] === 403 && $sara->post($cd, ['pezzi' => '1'] + $v)['stato'] === 403 && $trasf() === $prima, '...pagina e POST: 403', $esito);

    // ------------------------------------------------------------------
    echo "\n10. Più articoli in una volta (R-MOV-4)\n";
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione) VALUES
               ('M-A', 'DPICSC', 'Uno', 2024), ('M-B', 'DPICSC', 'Due', 2024), ('77', 'DPICSC', 'Tre', 2024), ('M-ZERO', 'DPICSC', 'Zero', 2024)");
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, codice_articolo, carico_scarico, pezzi_nuovi, data_carico)
               VALUES ('m1', 'M-A', 'Carico', 5, '2026-01-10'), ('m2', 'M-B', 'Carico', 2, '2026-01-10'), ('m3', '77', 'Carico', 3, '2026-01-10')");
    $db->exec("INSERT INTO attivita (id_attivita, data_compilazione, data_attivita, tipo_attivita, topos_attivita, id_socio) VALUES ('molti', CURDATE(), '2026-06-01', 'Rilievo', 'Molti', 1)");
    $schedaM = 'index.php?p=attivita-scheda&id=molti';
    $r = $admin->get($schedaM);
    verifica(str_contains($r['corpo'], '> Consegna materiale</a>') && str_contains($r['corpo'], 'p=trasferimento&amp;tipo=attivita&amp;dest=molti'), 'nella scheda c\'è «Consegna materiale»', $esito);
    $u = 'index.php?p=trasferimento&tipo=attivita&dest=molti';
    $r = $admin->get($u);
    verifica(str_contains($r['corpo'], 'name="pezzi[M-A]"') && str_contains($r['corpo'], 'name="pezzi[77]"') && !str_contains($r['corpo'], 'M-ZERO'), 'il modulo elenca gli articoli disponibili, non quelli a zero', $esito);
    $righeM = static fn(): int => (int) $uno("SELECT COUNT(*) FROM dettaglio_trasferimento_attivita d JOIN trasferimento_materiale_attivita t USING (id_trasferimento_materiale_attivita) WHERE t.id_attivita = 'molti'");
    $trasfM = static fn(): int => $conta('trasferimento_materiale_attivita', "id_attivita = 'molti'");
    $m = ['id_socio' => '4', 'id_magazziniere' => '50', 'data' => '2026-06-01', 'completo' => '1'];
    $r = $admin->post($u, ['pezzi' => ['M-A' => '2', 'M-B' => '9', '77' => '1']] + $m);
    verifica(str_contains(testo($r), '(M-B): Puoi consegnare al massimo 2 pezzi') && $righeM() === 0 && $trasfM() === 0, 'un articolo oltre la disponibilità: si dice quale e non si registra niente', $esito);
    verifica(preg_match('/name="pezzi\[M-A\]"[^>]*value="2"/', $r['corpo']) === 1 && str_contains($r['corpo'], '<option value="4" selected>'), '...il modulo resta compilato', $esito);
    $r = $admin->post($u, ['pezzi' => ['M-A' => 'due']] + $m);
    verifica(str_contains(testo($r), 'intero maggiore di 0') && $righeM() === 0, 'pezzi non numerici: rifiutati', $esito);
    $r = $admin->post($u, ['pezzi' => ['M-A' => '1'], 'completo' => ''] + $m);
    verifica(str_contains(testo($r), 'arrivato incompleto') && $righeM() === 0, 'modulo tagliato dal server: non si registra a metà', $esito);
    $r = $admin->post($u, ['pezzi' => ['M-A' => '2', 'M-B' => '', '77' => '1', 'CASCO-01' => '0']] + $m);
    verifica($r['stato'] === 302 && $righeM() === 2 && $trasfM() === 1, 'due articoli, un trasferimento solo; caselle vuote e a zero ignorate', $esito, "stato {$r['stato']}, righe {$righeM()}");
    $r = $admin->get($schedaM);
    $tm = (string) $uno("SELECT id_trasferimento_materiale_attivita FROM trasferimento_materiale_attivita WHERE id_attivita = 'molti'");
    verifica(str_contains(testo($r), 'Consegna registrata: 2 articoli') && str_contains($r['corpo'], 'data-trasferimento="' . $tm . '" open'), 'la scheda lo dice, e il trasferimento unico è già aperto', $esito);
    verifica(str_contains($admin->get($u)['corpo'], '<option value="4" selected>'), 'la volta dopo il socio è già proposto', $esito);
    $db->exec('UPDATE utenti SET id_socio = NULL WHERE id_socio = 1');
    verifica(str_contains($admin->get($u)['corpo'], '<option value="50" selected>'), '...e, se chi registra non è magazziniere, anche il magazziniere già usato', $esito);
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $ag = 'index.php?p=trasferimento&tipo=attivita&trasf=' . $tm;
    $r = $admin->get($ag);
    verifica(str_contains(testo($r), 'Socio che preleva: Neri, Sara') && !str_contains($r['corpo'], 'name="id_socio"') && !str_contains($r['corpo'], 'name="id_magazziniere"'), '«Altri articoli»: non richiede né socio né magazziniere', $esito);
    $r = $admin->post($ag, ['pezzi' => ['M-B' => '1'], 'data' => '2026-06-02', 'completo' => '1', 'id_socio' => '2']);
    verifica($r['stato'] === 302 && $righeM() === 3 && $trasfM() === 1 && (int) $uno("SELECT id_socio FROM trasferimento_materiale_attivita WHERE id_attivita = 'molti'") === 4, '...e aggiunge allo stesso trasferimento, senza cambiare socio', $esito);
    $admin->get($u);
    $admin->post($u, ['pezzi' => ['M-A' => '1']] + $m);
    $admin->get($u);
    $admin->post($u, ['pezzi' => ['M-A' => '1'], 'id_socio' => '2'] + $m);
    verifica($righeM() === 5 && $trasfM() === 2, 'stesso socio: stesso trasferimento; un altro socio: uno nuovo', $esito);
    verifica(!str_contains($admin->get($u)['corpo'], '" selected>Neri, Sara'), 'con due soci non se ne propone nessuno', $esito);
    $r = $admin->get('index.php?p=trasferimento&tipo=progetto&dest=' . $p1);
    $prima = $conta('dettaglio_trasferimento_progetti', "codice_articolo = 'M-A'");
    $r = $admin->post('index.php?p=trasferimento&tipo=progetto&dest=' . $p1, ['pezzi' => ['M-A' => '1', '77' => '1']] + $m);
    verifica($r['stato'] === 302 && $conta('dettaglio_trasferimento_progetti', "codice_articolo = 'M-A'") === $prima + 1, 'vale anche per i progetti', $esito);
    verifica($admin->get('index.php?p=trasferimento&tipo=attivita&trasf=inesistente')['stato'] === 404, 'trasferimento inesistente: 404', $esito);
    $sara->get('index.php?p=home');
    verifica($sara->get($ag)['stato'] === 403 && $sara->post($ag, ['pezzi' => ['M-A' => '1'], 'data' => '2026-06-02', 'completo' => '1'])['stato'] === 403 && $righeM() === 5, 'senza permesso «movimentazione»: 403', $esito);

    // ------------------------------------------------------------------
    echo "\n11. Riconsegna in una volta (R-MOV-5)\n";
    // Sara (4) ha in giro 3 M-A, 1 M-B e 1 «77»; Anna (2) 1 M-A.
    $giroM = static fn(int $socio): int => (int) $uno("SELECT COALESCE(SUM(numero_per_in_giro), 0) FROM dettaglio_trasferimento_attivita d
        JOIN trasferimento_materiale_attivita t USING (id_trasferimento_materiale_attivita) WHERE t.id_attivita = 'molti' AND t.id_socio = $socio");
    $rc = 'index.php?p=riconsegna&tipo=attivita&trasf=' . $tm;
    $r = $admin->get($schedaM);
    verifica(str_contains(testo($r), 'Riconsegna di Neri, Sara (5)') && str_contains(testo($r), 'Riconsegna di Bianchi, Anna (1)') && substr_count($r['corpo'], 'data-riconsegna="') === 2,
        'un pulsante per ogni socio con materiale in giro, accanto a «Consegna materiale»', $esito);
    $r = $admin->get($rc);
    verifica(preg_match('/name="pezzi\[M-A\]"[^>]*value="3"/', $r['corpo']) === 1 && preg_match('/name="pezzi\[77\]"[^>]*value="1"/', $r['corpo']) === 1 && str_contains(testo($r), 'Neri, Sara'),
        'i pezzi in giro sono già compilati, solo quelli del socio', $esito);
    $q = ['id_magazziniere' => '50', 'data' => '2026-06-05'];
    $r = $admin->post($rc, ['pezzi' => ['M-A' => '4', 'M-B' => '1', '77' => '1']] + $q);
    verifica(str_contains(testo($r), '(M-A): Puoi riconsegnare al massimo 3 pezzi') && $giroM(4) === 5, 'oltre l\'in giro: si dice quale articolo e non si registra niente', $esito);
    $r = $admin->post($rc, ['pezzi' => ['M-A' => '', 'M-B' => '0']] + $q);
    verifica(str_contains(testo($r), 'almeno un articolo') && $giroM(4) === 5, 'tutto vuoto: rifiutata', $esito);
    $r = $admin->post($rc, ['pezzi' => ['CASCO-02' => '1', 'M-A' => '1']] + $q);
    verifica(str_contains(testo($r), 'non ha pezzi di questo articolo') && $giroM(4) === 5, 'un articolo che il socio non ha: rifiutata per intero', $esito);
    verifica($sara->get($rc)['stato'] === 403 && $sara->post($rc, ['pezzi' => ['M-A' => '1']] + $q)['stato'] === 403 && $giroM(4) === 5, 'senza permesso «movimentazione»: 403', $esito);
    $admin->get($rc);
    $r = $admin->post($rc, ['pezzi' => ['M-A' => '2', 'M-B' => '', '77' => '1']] + $q);
    verifica($r['stato'] === 302 && $giroM(4) === 2 && str_contains(testo($admin->get($schedaM)), 'Riconsegna registrata: 2 articoli. Restano in giro 2 pezzi.'), 'riconsegna parziale: si dice quanto resta in giro', $esito);
    $r = $admin->get($rc);
    verifica(preg_match('/name="pezzi\[M-A\]"[^>]*value="1"/', $r['corpo']) === 1 && !str_contains($r['corpo'], 'pezzi[77]'), '...la volta dopo si propone solo il resto', $esito);
    $prima = $trasfM();
    $r = $admin->post($rc, ['pezzi' => ['M-A' => '1', 'M-B' => '1'], 'id_magazziniere' => ''] + $q);
    verifica($giroM(4) === 0 && $trasfM() === $prima + 1 && str_contains(testo($admin->get($schedaM)), 'Il socio ha restituito tutto'), 'tutto restituito; chi riceve è un altro: un trasferimento solo in più', $esito);
    verifica(substr_count($admin->get($schedaM)['corpo'], 'data-riconsegna="') === 1, 'chi ha restituito tutto non ha più il pulsante', $esito);
    verifica($giroM(2) === 1 && str_contains(testo($admin->get($rc)), 'non ha materiale in giro'), 'il materiale dell\'altro socio non si tocca', $esito);
    verifica($admin->get('index.php?p=riconsegna&tipo=attivita&trasf=inesistente')['stato'] === 404, 'trasferimento inesistente: 404', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
