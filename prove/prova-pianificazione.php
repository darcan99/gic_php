<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-pianificazione.php
 *  Descrizione ..: Prova via HTTP della pianificazione: modulo e regole
 *                  (R-PIAN-1, date, materiale), elenco con filtri e ordine,
 *                  scheda (frecce, mappa, materiale sul posto), stati,
 *                  elimina, «Registra come…» nei tre modi con annullamento
 *                  in caso di errore, CSV e stampe.
 *
 *                  Uso:
 *                    php prove/prova-pianificazione.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.9.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-pianificazione.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
}

$sigla = 'gic_prova_' . bin2hex(random_bytes(3));
$cartella = rtrim(str_replace('\\', '/', $radiceWeb), '/') . '/' . $sigla;
$base = rtrim($urlRadice, '/') . '/' . $sigla . '/';
$esito = ['ok' => 0, 'ko' => 0];

function testo(array $r): string
{
    return html_entity_decode(strip_tags($r['corpo']), ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/** L'id della voce dall'indirizzo a cui rimanda il salvataggio. */
function idDa(array $r): string
{
    return preg_match('/[?&]id=([^&#]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
}

/** Gli id delle voci nell'elenco, in ordine. @return list<string> */
function ordine(array $r): array
{
    preg_match_all('/data-voce="([^"]+)"/', $r['corpo'], $m);
    return $m[1];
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
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 1');
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES
               (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1), (3, 'Luca', 'Verdi', 2015, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $db->exec("INSERT INTO magazzinieri (id_magazziniere, id_socio) VALUES (50, 1)");
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione) VALUES
               ('CASCO-01', 'DPICSC', 'Kong', 2022), ('CASCO-02', 'DPICSC', 'Petzl', 2023)");
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione, rottamato) VALUES ('CASCO-OLD', 'DPICSC', 'Vecchio', 1990, 1)");
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, codice_articolo, carico_scarico, pezzi_nuovi, data_carico) VALUES
               ('c1', 'CASCO-01', 'Carico', 10, '2025-01-10'), ('c2', 'CASCO-02', 'Carico', 2, '2025-01-10')");
    $db->exec("INSERT INTO progetti (id_progetto, data_compilazione, tipo_progetto, descrizione_progetto, id_socio, data_inizio_progetto, chiuso) VALUES
               ('p-1', '2025-01-01', 'Esplorazione/scavo', 'Campagna Monte Prova', 1, '2025-01-01', 0),
               ('p-2', '2020-01-01', 'Corso', 'Corso vecchio', 1, '2020-01-01', 1)");
    $db->exec("INSERT INTO partecipanti (id_progetto, posizione, id_socio) VALUES ('p-1', 0, 1)");
    $db->exec("INSERT INTO trasferimento_materiale_progetto VALUES ('t-1', 'p-1', 50, 2)");
    $db->exec("INSERT INTO dettaglio_trasferimento_progetti (id_dettaglio_progetto, id_trasferimento_materiale_progetto, data_trasferimento_materiale, ingresso_uscita, codice_articolo, pezzi_consegnati, pezzi_restituiti)
               VALUES ('d-1', 't-1', '2025-05-05', 'Consegna', 'CASCO-01', 3, 0)");
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    echo "Istanza di prova: $base\n";
    $domani = date('Y-m-d', strtotime('+1 day'));
    $fraUnMese = date('Y-m-d', strtotime('+30 days'));
    $ieri = date('Y-m-d', strtotime('-1 day'));
    $vuoto = ['data_inizio' => '', 'data_fine' => '', 'stato' => '', 'priorita' => '', 'tipo' => '', 'topos' => '', 'descrizione' => '', 'organizzatore' => '',
              'id_progetto' => '', 'materiale_extra' => '', 'perche_interessante' => '', 'note' => '', 'numero_catasto' => '',
              'tipo_coordinate' => 'Gradi decimali (WGS84)', 'coordinate' => '', 'segnalata_da' => '', 'link_allegati' => '', 'ospiti' => ''];

    echo "\n1. Modulo e regole\n";
    $r = $admin->get('index.php?p=pianificazione');
    verifica($r['stato'] === 200 && str_contains(testo($r), 'Nessuna voce con questi filtri.') && str_contains($r['corpo'], 'href="index.php?p=pianificazione"'),
        'pagina vuota, voce nel menu', $esito);
    $r = $admin->get('index.php?p=pianificazione-modulo');
    verifica(str_contains($r['corpo'], 'value="CASCO-01"') && !str_contains($r['corpo'], 'value="CASCO-OLD"') && str_contains(testo($r), 'Rossi, Mario'),
        'il modulo propone gli articoli non rottamati e il compilatore', $esito);
    verifica(str_contains($r['corpo'], '>Campagna Monte Prova<') && !str_contains($r['corpo'], 'Corso vecchio'), '...e solo i progetti aperti', $esito);
    $r = $admin->post('index.php?p=pianificazione-modulo', $vuoto);
    verifica(str_contains(testo($r), 'Indica almeno il luogo o la descrizione.'), 'senza luogo né descrizione: rifiutata', $esito);
    $r = $admin->post('index.php?p=pianificazione-modulo', ['topos' => 'Buca', 'data_fine' => $domani] + $vuoto);
    verifica(str_contains(testo($r), 'serve anche la data di inizio'), 'data di fine senza inizio: rifiutata', $esito);
    $r = $admin->post('index.php?p=pianificazione-modulo', ['topos' => 'Buca', 'data_inizio' => $fraUnMese, 'data_fine' => $domani] + $vuoto);
    verifica(str_contains(testo($r), 'non può essere precedente') && str_contains($r['corpo'], 'value="Buca"'), 'fine prima dell\'inizio: rifiutata, i campi restano', $esito);
    $r = $admin->post('index.php?p=pianificazione-modulo', ['topos' => 'Buca', 'righe' => [['codice_articolo' => 'CASCO-01', 'quantita' => '0']]] + $vuoto);
    verifica(str_contains(testo($r), 'Quantità non valida'), 'quantità zero: rifiutata', $esito);
    $r = $admin->post('index.php?p=pianificazione-modulo', ['topos' => 'Buca', 'righe' => [['codice_articolo' => 'CASCO-01', 'quantita' => '1'], ['codice_articolo' => 'CASCO-01', 'quantita' => '2']]] + $vuoto);
    verifica(str_contains(testo($r), 'indicato due volte'), 'stesso articolo due volte: rifiutato', $esito);
    verifica((int) $uno('SELECT COUNT(*) FROM pianificazione') === 0, '...e niente è stato scritto', $esito);

    // A: programmata fra un mese, nel progetto, con materiale e partecipanti.
    $r = $admin->post('index.php?p=pianificazione-modulo', ['data_inizio' => $fraUnMese, 'stato' => 'da_pianificare', 'priorita' => 'alta', 'tipo' => 'Esplorazione/scavo',
        'topos' => 'Abisso Prova - Monte Prova', 'descrizione' => 'Disostruzione del fondo', 'organizzatore' => 'Rossi, Mario', 'id_progetto' => 'p-1',
        'partecipanti' => ['2'], 'ospiti' => "Paolo Esterno\nbianchi, anna", 'coordinate' => '45.9123, 9.3456', 'numero_catasto' => 'LO 1234',
        'materiale_extra' => 'motosega di Luca', 'segnalata_da' => 'Verdi, Luca', 'link_allegati' => 'esempio.it/rilievo',
        'righe' => [['codice_articolo' => 'CASCO-01', 'quantita' => '5'], ['codice_articolo' => 'CASCO-02', 'quantita' => '4'], ['codice_articolo' => '', 'quantita' => '1']]] + $vuoto);
    $a = idDa($r);
    verifica($r['stato'] === 302 && str_contains($r['location'], 'pianificazione-scheda'), 'voce salvata, si apre la scheda', $esito, $r['location']);
    verifica($uno("SELECT stato FROM pianificazione WHERE id_pianificazione = '$a'") === 'programmata', 'R-PIAN-1: «da pianificare» con la data diventa «programmata»', $esito);
    verifica((int) $uno("SELECT id_socio FROM pianificazione WHERE id_pianificazione = '$a'") === 1 && $uno("SELECT data_compilazione FROM pianificazione WHERE id_pianificazione = '$a'") === date('Y-m-d'),
        'R-COMP-1: compilatore e data di compilazione', $esito);
    verifica($uno("SELECT GROUP_CONCAT(COALESCE(id_socio, nome_ospite) ORDER BY posizione) FROM partecipanti WHERE id_pianificazione = '$a'") === '2,Paolo Esterno',
        'partecipanti previsti; «bianchi, anna» è il socio 2 (R-PART-2), non un doppione', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM pianificazione_materiale WHERE id_pianificazione = '$a'") === 2 && $uno("SELECT link_allegati FROM pianificazione WHERE id_pianificazione = '$a'") === 'https://esempio.it/rilievo',
        'due righe di materiale; https:// aggiunto al link', $esito);

    // B: da pianificare (senza data), priorità media. C: programmata ieri (da registrare). D: senza data, annullata.
    $r = $admin->post('index.php?p=pianificazione-modulo', ['stato' => 'programmata', 'priorita' => 'media', 'topos' => 'Grotta Lontana', 'tipo' => 'Rilievo',
        'tipo_coordinate' => 'UTM WGS84 fuso 32T', 'coordinate' => '530123 5078456'] + $vuoto);
    $b = idDa($r);
    verifica($uno("SELECT stato FROM pianificazione WHERE id_pianificazione = '$b'") === 'da_pianificare', 'R-PIAN-1: «programmata» senza data diventa «da pianificare»', $esito);
    $c = idDa($admin->post('index.php?p=pianificazione-modulo', ['data_inizio' => $ieri, 'topos' => 'Sasso Bianco', 'tipo' => 'Palestra', 'partecipanti' => ['3']] + $vuoto));
    $d = idDa($admin->post('index.php?p=pianificazione-modulo', ['stato' => 'annullata', 'descrizione' => 'Idea scartata', 'coordinate' => '', 'tipo_coordinate' => 'Altro'] + $vuoto));
    verifica($uno("SELECT stato FROM pianificazione WHERE id_pianificazione = '$d'") === 'annullata' && $uno("SELECT tipo_coordinate FROM pianificazione WHERE id_pianificazione = '$d'") === null,
        'annullata resta annullata; senza coordinate il tipo non si salva', $esito);

    echo "\n2. Elenco, filtri, CSV\n";
    $r = $admin->get('index.php?p=pianificazione');
    verifica(ordine($r) === [$a, $b, $c], 'di serie «da fare»: prima le future, poi le senza data, in fondo le passate; niente annullate', $esito, json_encode(ordine($r)));
    verifica(str_contains(testo($r), 'Da registrare') && str_contains(testo($r), 'Da definire') && str_contains(testo($r), Pianificazione_periodo($fraUnMese)),
        'segni «Da registrare» e «Da definire», data con il giorno della settimana', $esito);
    verifica(count(ordine($admin->get('index.php?p=pianificazione&stato=da_registrare'))) === 1 && ordine($admin->get('index.php?p=pianificazione&stato=da_registrare'))[0] === $c,
        'filtro «da registrare»: solo la programmata con la data passata', $esito);
    verifica(ordine($admin->get('index.php?p=pianificazione&stato=annullata')) === [$d], 'filtro per stato', $esito);
    verifica(count(ordine($admin->get('index.php?p=pianificazione&stato=tutti'))) === 4, 'tutti gli stati', $esito);
    verifica(ordine($admin->get('index.php?p=pianificazione&priorita=media')) === [$b] && ordine($admin->get('index.php?p=pianificazione&tipo=Palestra')) === [$c], 'priorità e tipo', $esito);
    verifica(ordine($admin->get('index.php?p=pianificazione&testo=Paolo')) === [$a] && ordine($admin->get('index.php?p=pianificazione&testo=LO+1234')) === [$a]
          && ordine($admin->get('index.php?p=pianificazione&testo=motosega')) === [$a], 'la ricerca guarda partecipanti, catasto, materiale extra', $esito,
        json_encode([ordine($admin->get('index.php?p=pianificazione&testo=Paolo')), ordine($admin->get('index.php?p=pianificazione&testo=LO+1234')), ordine($admin->get('index.php?p=pianificazione&testo=motosega')), $a]));
    $r = $admin->get('index.php?p=pianificazione-csv&stato=tutti');
    verifica(str_contains($r['corpo'], 'Data inizio;Data fine;Stato;Tipo;Luogo;Descrizione;Organizzatore;Partecipanti previsti;Priorità;Progetto;N. catasto;Coordinate;Perché è interessante;Note;Materiale non a magazzino;Segnalata da;Inserita il')
          && str_contains($r['corpo'], '"Bianchi, Anna; Paolo Esterno"') && substr_count(trim($r['corpo']), "\n") === 4, 'CSV con le colonne dell\'originale e i filtri', $esito);

    echo "\n3. Scheda\n";
    $r = $admin->get("index.php?p=pianificazione-scheda&id=$b");
    verifica(str_contains($r['corpo'], 'data-gic="precedente" href="index.php?p=pianificazione-scheda&amp;id=' . $a . '"')
          && str_contains($r['corpo'], 'data-gic="successiva" href="index.php?p=pianificazione-scheda&amp;id=' . $c . '"'), 'precedente e successiva nell\'ordine dell\'elenco', $esito);
    $r = $admin->get("index.php?p=pianificazione-scheda&id=$b&priorita=media");
    verifica(str_contains($r['corpo'], 'data-gic="precedente"') === false && str_contains($r['corpo'], 'aria-disabled="true">Precedente'), '...con i filtri arrivati dall\'elenco', $esito);
    verifica(preg_match('/data-gic="mappa" href="https:\/\/www\.google\.com\/maps\?q=45\.8\d{5},9\.3\d{5}"/', $r['corpo']) === 1, 'UTM fuso 32T → «Apri in mappa» in gradi', $esito);
    $r = $admin->get("index.php?p=pianificazione-scheda&id=$a");
    verifica(str_contains($r['corpo'], 'q=45.912300,9.345600'), 'gradi decimali → mappa', $esito);
    verifica(preg_match('/data-articolo="CASCO-01".*?<td class="text-end">5<\/td><td class="text-end">3<\/td>\s*<td class="text-end fw-semibold">2<\/td>/s', $r['corpo']) === 1,
        'materiale: servono 5 caschi, 3 già sul posto nel progetto, 2 da portare', $esito);
    verifica(preg_match('/data-articolo="CASCO-02".*?fw-semibold">4<\/td>\s*<td class="text-end text-danger fw-semibold">2<\/td>/s', $r['corpo']) === 1, '...e se i disponibili non bastano si vede', $esito);
    verifica(str_contains(testo($r), 'Altro materiale: motosega di Luca') && str_contains($r['corpo'], '<span class="gic-ospite"'), 'materiale extra e ospiti', $esito);
    $r = $admin->get("index.php?p=pianificazione-scheda&id=$c");
    verifica(str_contains(testo($r), 'Data passata: da registrare o annullare'), 'scaduta: invito a registrarla', $esito);
    verifica(str_contains(testo($r), 'Verdi, Luca') && !str_contains(testo($r), 'Paolo Esterno') && !str_contains(testo($admin->get("index.php?p=pianificazione-scheda&id=$b")), 'Partecipanti previsti'),
        'ogni voce mostra solo i suoi partecipanti', $esito);
    verifica($admin->get('index.php?p=pianificazione-scheda&id=inesistente')['stato'] === 404, 'voce inesistente: 404', $esito);

    echo "\n4. Modifica, stati, elimina\n";
    $r = $admin->get("index.php?p=pianificazione-modulo&id=$a");
    verifica(str_contains($r['corpo'], 'value="CASCO-01">') && str_contains(testo($r), 'già sul posto 3 · da portare 2') && !str_contains($r['corpo'], '<option value="CASCO-01">'),
        'modulo di modifica: righe già scelte con «già sul posto», non riproposte tra le aggiungibili', $esito);
    $r = $admin->post("index.php?p=pianificazione-modulo&id=$a", ['data_inizio' => $fraUnMese, 'stato' => 'programmata', 'topos' => 'Abisso Prova - Monte Prova', 'id_progetto' => 'p-1',
        'partecipanti' => ['2'], 'righe' => [['codice_articolo' => 'CASCO-01', 'quantita' => '6'], ['codice_articolo' => 'CASCO-02', 'quantita' => '4', 'togli' => '1'],
        ['codice_articolo' => 'CASCO-OLD', 'quantita' => '1']], 'dopo' => 'altro'] + $vuoto);
    verifica($r['location'] === "index.php?p=pianificazione-modulo&id=$a#materiale", '«Salva e aggiungi altro materiale» riapre il modulo', $esito, $r['location']);
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(codice_articolo, '=', quantita) ORDER BY codice_articolo) FROM pianificazione_materiale WHERE id_pianificazione = '$a'") === 'CASCO-01=6,CASCO-OLD=1',
        'quantità cambiata, riga tolta, aggiunta', $esito);
    $admin->get("index.php?p=pianificazione-scheda&id=$b");
    $admin->post("index.php?p=pianificazione-scheda&id=$b", ['azione' => 'annulla']);
    verifica($uno("SELECT stato FROM pianificazione WHERE id_pianificazione = '$b'") === 'annullata', 'Annulla uscita', $esito);
    $admin->post("index.php?p=pianificazione-scheda&id=$b", ['azione' => 'riprogramma']);
    verifica($uno("SELECT stato FROM pianificazione WHERE id_pianificazione = '$b'") === 'da_pianificare', 'Riporta in programma: senza data torna «da pianificare»', $esito);
    $r = $admin->post("index.php?p=pianificazione-scheda&id=$d", ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && (int) $uno("SELECT COUNT(*) FROM pianificazione WHERE id_pianificazione = '$d'") === 0, 'Elimina', $esito);

    echo "\n5. Registra come…\n";
    $r = $admin->get("index.php?p=pianificazione-registra&id=$c");
    verifica(str_contains($r['corpo'], 'value="' . $ieri . '"') && str_contains($r['corpo'], 'value="Sasso Bianco"') && preg_match('/value="3" id="part-3" checked/', $r['corpo']) === 1,
        'il modulo parte dai dati della voce, partecipanti compresi', $esito);
    verifica(!str_contains($r['corpo'], 'value="uscita"'), '...senza progetto collegato non propone «uscita nel progetto»', $esito);
    $r = $admin->post("index.php?p=pianificazione-registra&id=$c", ['dest' => 'attivita', 'data' => '', 'topos' => 'Sasso Bianco', 'partecipanti' => ['3']]);
    verifica(str_contains(testo($r), 'La data è obbligatoria.') && (int) $uno("SELECT COUNT(*) FROM pianificazione WHERE id_pianificazione = '$c'") === 1, 'senza data: niente', $esito);
    $r = $admin->post("index.php?p=pianificazione-registra&id=$c", ['dest' => 'attivita', 'data' => $ieri, 'tipo' => 'Palestra', 'topos' => 'Sasso Bianco', 'note' => 'fatto', 'partecipanti' => ['2', '3']]);
    $att = idDa($r);
    verifica(str_contains($r['location'], 'attivita-scheda') && $uno("SELECT topos_attivita FROM attivita WHERE id_attivita = '$att'") === 'Sasso Bianco'
          && (int) $uno("SELECT id_socio FROM attivita WHERE id_attivita = '$att'") === 1, 'registrata come attività (compilatore: chi registra)', $esito, $r['location']);
    verifica($uno("SELECT GROUP_CONCAT(id_socio ORDER BY posizione) FROM partecipanti WHERE id_attivita = '$att'") === '2,3'
          && (int) $uno("SELECT COUNT(*) FROM pianificazione WHERE id_pianificazione = '$c'") === 0 && (int) $uno("SELECT COUNT(*) FROM partecipanti WHERE id_pianificazione = '$c'") === 0,
        '...con i partecipanti corretti, e la voce è sparita', $esito);
    $r = $admin->get($r['location']);
    verifica(str_contains(testo($r), 'Registrata come attività. La voce è stata tolta dalla pianificazione.'), '...lo si dice', $esito);

    $admin->get("index.php?p=pianificazione-registra&id=$a");
    $r = $admin->post("index.php?p=pianificazione-registra&id=$a", ['dest' => 'uscita', 'data' => $fraUnMese, 'topos' => 'Abisso Prova', 'partecipanti' => ['2'], 'ospiti' => 'Paolo Esterno']);
    verifica($r['location'] === 'index.php?p=progetto&id=p-1&scheda=materiale' && (int) $uno("SELECT COUNT(*) FROM uscite_di_progetto WHERE progetto_padre = 'p-1'") === 1,
        'registrata come uscita del progetto collegato; si apre il materiale del progetto', $esito, $r['location']);
    verifica($uno("SELECT GROUP_CONCAT(COALESCE(id_socio, nome_ospite) ORDER BY posizione) FROM partecipanti WHERE id_progetto = 'p-1'") === '1,2,Paolo Esterno', 'R-USC-1: i partecipanti entrano nel progetto', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM pianificazione_materiale WHERE id_pianificazione = '$a'") === 0, 'la voce e il suo materiale sono spariti', $esito);

    // Trasforma: prima con un errore (progetto inesistente) → tutto annullato; poi in un progetto nuovo.
    $e1 = idDa($admin->post('index.php?p=pianificazione-modulo', ['data_inizio' => $domani, 'topos' => 'Pozzo Nuovo', 'tipo' => 'Esplorazione/scavo', 'partecipanti' => ['3']] + $vuoto));
    $admin->get("index.php?p=pianificazione-registra&id=$e1");
    $attPrima = (int) $uno('SELECT COUNT(*) FROM attivita');
    $r = $admin->post("index.php?p=pianificazione-registra&id=$e1", ['dest' => 'trasforma', 'modo' => 'esistente', 'progetto' => 'non-esiste', 'data' => $domani, 'topos' => 'Pozzo Nuovo', 'partecipanti' => ['3']]);
    verifica(str_contains(testo($r), 'Progetto non trovato.') && (int) $uno('SELECT COUNT(*) FROM attivita') === $attPrima
          && (int) $uno("SELECT COUNT(*) FROM pianificazione WHERE id_pianificazione = '$e1'") === 1, 'progetto inesistente: niente attività orfana, la voce resta (una transazione)', $esito);
    $r = $admin->post("index.php?p=pianificazione-registra&id=$e1", ['dest' => 'trasforma', 'modo' => 'nuovo', 'titolo' => '', 'data' => $domani, 'topos' => 'Pozzo Nuovo']);
    verifica(str_contains(testo($r), 'Il titolo del nuovo progetto è obbligatorio.'), 'progetto nuovo senza titolo: rifiutato', $esito);
    $r = $admin->post("index.php?p=pianificazione-registra&id=$e1", ['dest' => 'trasforma', 'modo' => 'nuovo', 'titolo' => 'Esplorazione Pozzo Nuovo', 'tipo_progetto' => 'Esplorazione/scavo',
        'data' => $domani, 'topos' => 'Pozzo Nuovo', 'partecipanti' => ['3']]);
    $nuovoProg = $uno("SELECT id_progetto FROM progetti WHERE descrizione_progetto = 'Esplorazione Pozzo Nuovo'");
    verifica($nuovoProg !== false && $r['location'] === 'index.php?p=progetto&id=' . $nuovoProg . '&scheda=uscite', 'registrata come uscita di un progetto nuovo', $esito, $r['location']);
    verifica((int) $uno("SELECT COUNT(*) FROM uscite_di_progetto WHERE progetto_padre = '$nuovoProg'") === 1 && (int) $uno('SELECT COUNT(*) FROM attivita') === $attPrima
          && $uno("SELECT GROUP_CONCAT(id_socio) FROM partecipanti WHERE id_progetto = '$nuovoProg'") === '3', '...l\'attività di passaggio non resta, i partecipanti sì', $esito);
    verifica((int) $uno("SELECT COUNT(*) FROM pianificazione WHERE id_pianificazione = '$e1'") === 0, '...e la voce è sparita', $esito);
    $r = $admin->post("index.php?p=pianificazione-registra&id=$e1", ['dest' => 'attivita', 'data' => $domani]);
    verifica($r['stato'] === 404, 'registrare due volte la stessa voce: non trovata', $esito, (string) $r['stato']);

    echo "\n6. Stampe e collegamenti\n";
    $db->exec("INSERT INTO pianificazione (id_pianificazione, data_inizio, topos, stato, creata_il, modificata_il) VALUES
               ('pr-1', '$domani', 'Nel periodo', 'programmata', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
               ('pr-2', DATE_ADD(CURDATE(), INTERVAL 1 YEAR), 'Fuori periodo', 'programmata', UTC_TIMESTAMP(), UTC_TIMESTAMP()),
               ('pr-3', '$domani', 'Annullata nel periodo', 'annullata', UTC_TIMESTAMP(), UTC_TIMESTAMP())");
    $r = $admin->get('index.php?p=pianificazione-stampa&da=' . date('Y-m-d') . '&a=' . $fraUnMese . '&senza_data=1');
    verifica(str_contains(testo($r), 'Programma attività') && str_contains(testo($r), 'Nel periodo') && str_contains(testo($r), 'Grotta Lontana')
          && !str_contains(testo($r), 'Fuori periodo') && !str_contains(testo($r), 'Annullata nel periodo'), 'programma: periodo e voci senza data, niente annullate', $esito);
    $r = $admin->get('index.php?p=pianificazione-stampa&da=' . date('Y-m-d') . '&a=' . $fraUnMese . '&annullate=1');
    verifica(str_contains($r['corpo'], 'class="annullata"') && !str_contains(testo($r), 'Grotta Lontana'), '...con le annullate (in grigio) e senza le voci senza data', $esito);
    $admin->post('index.php?p=pianificazione-modulo&id=pr-1', ['data_inizio' => $domani, 'topos' => 'Nel periodo', 'righe' => [['codice_articolo' => 'CASCO-02', 'quantita' => '1']], 'materiale_extra' => 'corde di Anna'] + $vuoto);
    $r = $admin->get('index.php?p=pianificazione-stampa&id=pr-1');
    verifica(str_contains(testo($r), 'Materiale da preparare') && str_contains($r['corpo'], 'class="casella"') && str_contains(testo($r), 'corde di Anna')
          && str_contains($r['corpo'], '@page{size:A4 portrait;}'), 'scheda da stampare, verticale, con le caselle del materiale', $esito);
    $r = $admin->get('index.php?p=rendiconto&anno=' . date('Y', strtotime($domani)) . '&mese=' . (int) date('n', strtotime($domani)) . '&giorno=' . $domani);
    verifica(str_contains($r['corpo'], 'href="index.php?p=pianificazione-scheda&amp;id=pr-1"'), 'dal calendario del rendiconto si apre la voce', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);

/** Pianificazione::periodo() per una data sola, senza caricare l'app. */
function Pianificazione_periodo(string $d): string
{
    return ['dom', 'lun', 'mar', 'mer', 'gio', 'ven', 'sab'][(int) date('w', strtotime($d))] . ' ' . date('d/m/Y', strtotime($d));
}
