<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-contabilita.php
 *  Descrizione ..: Prova via HTTP della contabilità e delle ricevute:
 *                  aggiornamento automatico dello schema, conti, prima nota
 *                  con le regole R-CONT, ricevute con numerazione, bollo e
 *                  annullamento (R-RIC), Modello D con quadratura, CSV,
 *                  stampe, importazione di una copia, accesso riservato.
 *
 *                  Uso:
 *                    php prove/prova-contabilita.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0 2026-12-17  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  29 tabelle; il database della 0.9.0 prende anche i rimborsi.
 *  0.13.0 2026-12-17  D.Candela  37 tabelle; il database della 0.9.0 prende anche organi e riunioni.
 *  0.14.0 2026-12-17  D.Candela  39 tabelle; il database della 0.9.0 prende anche le email.
 *  0.15.0 2026-12-17  D.Candela  41 tabelle; il database della 0.9.0 prende anche anagrafica e tesseramenti.
 *  0.16.0 2026-12-17  D.Candela  I soci consultano prima nota e rendiconto e vedono solo le proprie ricevute.
 *  0.17.0 2026-12-17  D.Candela  Il database della 0.9.0 prende anche motivo degli scarichi e vita delle tipologie.
 *  0.19.0 2026-12-17  D.Candela  Il database della 0.9.0 prende anche l'archivio documenti.
 *  0.20.0 2026-12-17  D.Candela  52 tabelle: la simulazione della 0.9.0 toglie anche la scuola.
 *  0.21.0 2026-12-17  D.Candela  56 tabelle: la simulazione della 0.9.0 toglie anche lo specchio su Drive.
 *  0.23.0 2026-12-23  D.Candela  La simulazione della 0.9.0 toglie anche relazioni_solo_proprie.
 *  0.24.0 2026-12-23  D.Candela  La simulazione della 0.9.0 toglie gli organi con la loro spunta «contabilita».
 *  0.28.0 2026-12-23  D.Candela  60 tabelle; i dati dell'ente si salvano in Associazione.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-contabilita.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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
    $Y = (int) date('Y');
    $P = $Y - 1;
    $oggi = date('Y-m-d');

    echo "\n1. Schema\n";
    verifica((int) $uno("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$sigla'") === 60, 'installazione nuova: 60 tabelle, contabilità, rimborsi, organi, email, tesseramenti, archivio, scuola e Drive compresi', $esito);
    verifica($uno('SELECT GROUP_CONCAT(nome ORDER BY id_conto) FROM contabilita_conti') === 'Cassa,Banca', '...con i conti Cassa e Banca', $esito);
    // Un database della 0.9.0: senza le tabelle nuove. Alla prima richiesta si aggiorna da sé.
    $db->exec('DROP TABLE materiale_previsto, affiliazioni_pagamenti, affiliazioni');
    $db->exec('ALTER TABLE soci DROP FOREIGN KEY soci_tipologia_fk, DROP COLUMN id_tipologia');
    $db->exec('DROP TABLE tipologie_socio');
    $db->exec('ALTER TABLE configurazione_gruppo DROP COLUMN relazioni_solo_proprie');
    $db->exec('DROP TABLE drive_coda, drive_file, drive_cartelle, drive_impostazioni');
    $db->exec('DROP TABLE corsi_pagamenti, corsi_lezioni_istruttori, corsi_presenze, corsi_lezioni, corsi_iscritti, allievi, corsi_istruttori, corsi, scuola_qualifiche');
    $db->exec('DROP TABLE documenti, archivio_cartelle');
    $db->exec('ALTER TABLE carico_scarico_magazzino DROP CONSTRAINT carico_scarico_motivo_check, DROP COLUMN motivo_scarico, DROP COLUMN nota_scarico');
    $db->exec('ALTER TABLE tipologia_materiale DROP CONSTRAINT tipologia_materiale_vita_check, DROP COLUMN vita_anni');
    $db->exec('DROP TABLE iscrizioni_enti, enti');
    $db->exec('ALTER TABLE soci DROP INDEX soci_codice_uq, DROP COLUMN codice_socio');
    $db->exec('ALTER TABLE soci_riservati DROP CONSTRAINT soci_riservati_cf_check, DROP INDEX soci_riservati_cf_uq, DROP COLUMN sesso, DROP COLUMN luogo_nascita, DROP COLUMN provincia_nascita, DROP COLUMN codice_fiscale, DROP COLUMN cf_forzato, DROP COLUMN indirizzo, DROP COLUMN cap, DROP COLUMN comune, DROP COLUMN provincia, DROP COLUMN foto_file');
    $db->exec('DROP TABLE email_invii, email_impostazioni');
    $db->exec('DROP TABLE cariche, presenze, delibere, riunioni_punti, riunioni, organi_ruoli, organi, organi_impostazioni');
    $db->exec('DROP TABLE note_spese_righe, note_spese');
    $db->exec('ALTER TABLE materiale DROP FOREIGN KEY materiale_movimento_acquisto_fk');
    $db->exec('ALTER TABLE materiale DROP CONSTRAINT materiale_anno_acquisto_check, DROP COLUMN id_movimento_acquisto, DROP COLUMN anno_acquisto');
    $db->exec('DROP TABLE ricevute, contabilita_movimenti, contabilita_conti, contabilita_impostazioni');
    $db->exec('UPDATE configurazione_gruppo SET avvio_completato = 1');
    $r = $admin->get('index.php?p=login');
    verifica($r['stato'] === 200 && (int) $uno("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '$sigla'") === 60
          && (int) $uno("SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = '$sigla' AND table_name = 'materiale' AND column_name = 'anno_acquisto'") === 1,
        'database della 0.9.0: le tabelle si creano alla prima richiesta', $esito);
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (1, 'Mario', 'Rossi', 2000, 1), (2, 'Anna', 'Bianchi', 2010, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $r = $admin->get('index.php?p=contabilita');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'href="index.php?p=contabilita"') && str_contains(testo($r), 'Nessun movimento con questi filtri.'),
        'pagina della contabilità, voce nel menu', $esito);

    echo "\n2. Configurazione e conti\n";
    $admin->get('index.php?p=configurazione');
    $ente = ['denominazione' => 'Gruppo Grotte Prova APS', 'codice_fiscale' => '12345', 'sede' => 'Via delle Grotte 1, Roma', 'iscrizione_runts' => 'RUNTS rep. 999'];
    $imp = ['azione' => 'contabilita', 'firmatario' => 'Il Tesoriere', 'regime_bollo' => 'dovuto',
            'dicitura_esenzione' => 'Esente da imposta di bollo ai sensi dell\'art. 82, comma 5, del D.Lgs. 117/2017.',
            'soglia_bollo' => '77,47', 'importo_bollo' => '2,00', 'bollo_virtuale' => '', 'testo_liberalita' => 'Erogazione liberale senza controprestazione.'];
    $r = $admin->post('index.php?p=associazione-modulo', $ente);
    verifica(str_contains(testo($r), 'codice fiscale dell\'ente non è valido') && str_contains($r['corpo'], 'value="Gruppo Grotte Prova APS"'), 'codice fiscale sbagliato: rifiutato, i campi restano', $esito);
    $r = $admin->post('index.php?p=associazione-modulo', ['codice_fiscale' => '97000000001'] + $ente);
    verifica($r['location'] === 'index.php?p=associazione' && $uno('SELECT codice_fiscale FROM contabilita_impostazioni') === '97000000001', 'dati dell\'ente salvati', $esito, $r['location']);
    $r = $admin->post('index.php?p=configurazione', $imp);
    verifica($r['location'] === 'index.php?p=configurazione#contabilita' && $uno('SELECT denominazione FROM contabilita_impostazioni') === 'Gruppo Grotte Prova APS', 'le impostazioni delle ricevute non toccano i dati dell\'ente', $esito, $r['location']);

    $admin->get('index.php?p=contabilita-conti');
    $r = $admin->post('index.php?p=contabilita-conti', ['id_conto' => '1', 'nome' => 'Cassa', 'tipo' => 'cassa', 'saldo_iniziale' => '-5', 'data_saldo_iniziale' => "$P-01-01", 'attivo' => '1']);
    verifica(str_contains(testo($r), 'Una cassa non può partire da un saldo negativo.'), 'cassa con saldo negativo: rifiutata', $esito);
    $admin->post('index.php?p=contabilita-conti', ['id_conto' => '1', 'nome' => 'Cassa', 'tipo' => 'cassa', 'saldo_iniziale' => '100', 'data_saldo_iniziale' => "$P-01-01", 'attivo' => '1']);
    $admin->post('index.php?p=contabilita-conti', ['id_conto' => '2', 'nome' => 'Banca', 'tipo' => 'banca', 'saldo_iniziale' => '1.000,00', 'data_saldo_iniziale' => "$P-01-01", 'attivo' => '1']);
    $r = $admin->post('index.php?p=contabilita-conti', ['id_conto' => '0', 'nome' => 'Banca', 'tipo' => 'banca', 'saldo_iniziale' => '0', 'data_saldo_iniziale' => "$Y-01-01", 'attivo' => '1']);
    verifica(str_contains(testo($r), 'Esiste già un conto «Banca»'), 'nome di conto doppio: rifiutato', $esito);
    $admin->post('index.php?p=contabilita-conti', ['id_conto' => '0', 'nome' => 'Posta vecchia', 'tipo' => 'banca', 'saldo_iniziale' => '0', 'data_saldo_iniziale' => "$Y-01-01"]);
    verifica($uno('SELECT CONCAT(saldo_iniziale, \'|\', data_saldo_iniziale) FROM contabilita_conti WHERE id_conto = 2') === "1000.00|$P-01-01"
          && $uno("SELECT attivo FROM contabilita_conti WHERE nome = 'Posta vecchia'") == 0, 'saldi iniziali salvati; conto nuovo non in uso', $esito);

    echo "\n3. Prima nota\n";
    $mov = static fn(string $tipo, array $d): array => $admin->post("index.php?p=contabilita-movimento&tipo=$tipo", $d + ['dopo' => 'scheda']);
    $admin->get('index.php?p=contabilita-movimento&tipo=entrata');
    $r = $mov('entrata', ['data' => "$P-06-01", 'importo' => '300', 'voce' => '', 'id_conto' => '2', 'descrizione' => 'Quote']);
    verifica(str_contains(testo($r), 'Scegli la voce del rendiconto'), 'entrata senza voce: rifiutata', $esito);
    $r = $mov('entrata', ['data' => "$P-06-01", 'importo' => '300', 'voce' => 'U-A2', 'id_conto' => '2', 'descrizione' => 'Quote']);
    verifica(str_contains(testo($r), 'Scegli la voce del rendiconto'), 'R-CONT-1: voce di uscita su un\'entrata: rifiutata', $esito);
    $r = $mov('entrata', ['data' => ($P - 1) . '-12-31', 'importo' => '300', 'voce' => 'E-A1', 'id_conto' => '2', 'descrizione' => 'Quote']);
    verifica(str_contains(testo($r), 'parte dal 01/01/' . $P), 'R-CONT-2: prima del saldo iniziale: rifiutata', $esito);
    $r = $mov('uscita', ['data' => $oggi, 'importo' => '150', 'voce' => 'U-A1', 'id_conto' => '1', 'descrizione' => 'Troppo']);
    verifica(str_contains(testo($r), 'andrebbe sotto zero') && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti') === 0, 'R-CONT-3: la cassa non va sotto zero', $esito);
    $r = $mov('uscita', ['data' => $oggi, 'importo' => '5', 'voce' => 'U-A1', 'id_conto' => '3', 'descrizione' => 'Conto chiuso']);
    verifica(str_contains(testo($r), 'non è più in uso'), 'conto non in uso: rifiutato', $esito);
    $r = $mov('entrata', ['data' => "$P-06-01", 'importo' => '300', 'voce' => 'E-A1', 'id_conto' => '2', 'descrizione' => 'Quote ' . $P, 'id_socio' => '1', 'metodo' => 'bonifico']);
    verifica($r['stato'] === 302 && str_contains($r['location'], 'contabilita-movimento&id='), 'entrata registrata', $esito, $r['location']);
    $mov('uscita', ['data' => "$P-07-01", 'importo' => '200', 'voce' => 'U-A2', 'id_conto' => '2', 'descrizione' => 'Assicurazione']);
    $libero = idDa($mov('entrata', ['data' => $oggi, 'importo' => '1.234,56', 'voce' => 'E-A4', 'id_conto' => '1', 'descrizione' => 'Donazione', 'controparte' => 'Paolo Esterno']));
    $mov('uscita', ['data' => $oggi, 'importo' => '34,56', 'voce' => 'U-A1', 'id_conto' => '1', 'descrizione' => 'Corde', 'documento' => 'Fatt. 12']);
    $r = $admin->post('index.php?p=contabilita-movimento&tipo=giroconto', ['data' => $oggi, 'importo' => '500', 'id_conto' => '1', 'id_conto_destinazione' => '1', 'descrizione' => 'Versamento']);
    verifica(str_contains(testo($r), 'fra due conti diversi'), 'giroconto sullo stesso conto: rifiutato', $esito);
    $giro = idDa($admin->post('index.php?p=contabilita-movimento&tipo=giroconto', ['data' => $oggi, 'importo' => '500', 'id_conto' => '1', 'id_conto_destinazione' => '2', 'descrizione' => 'Versamento in banca', 'voce' => 'E-A1']));
    verifica($uno("SELECT voce FROM contabilita_movimenti WHERE id_movimento = '$giro'") === null, 'giroconto registrato, senza voce', $esito);
    $r = $mov('uscita', ['data' => $oggi, 'importo' => '10', 'voce' => 'U-IMP', 'id_conto' => '2', 'descrizione' => 'IRAP', 'dopo' => 'altro']);
    verifica($r['location'] === 'index.php?p=contabilita-movimento&tipo=uscita', '«Salva e registra un altro» riapre il modulo vuoto', $esito, $r['location']);
    $mov('uscita', ['data' => $oggi, 'importo' => '100', 'voce' => 'U-I1', 'id_conto' => '2', 'descrizione' => 'Trapano']);
    $r = $admin->get("index.php?p=contabilita&anno=$Y");
    verifica(substr_count($r['corpo'], 'data-movimento=') === 5 && str_contains(testo($r), '€ 1.234,56') && str_contains(testo($r), 'Cassa → Banca'), 'prima nota dell\'anno, con il giroconto', $esito);
    verifica(preg_match('/data-conto="1">.*?€ 800,00/s', $r['corpo']) === 1 && preg_match('/data-conto="2">.*?€ 1\.490,00/s', $r['corpo']) === 1, 'saldi di oggi: cassa 800, banca 1.490', $esito);
    verifica(preg_match('/data-gic="totali">.*?€ 1\.234,56.*?€ 144,56/s', $r['corpo']) === 1, 'totali: entrate e uscite, il giroconto escluso', $esito);
    verifica(substr_count($admin->get("index.php?p=contabilita&anno=$Y&testo=fatt.+12")['corpo'], 'data-movimento=') === 1
          && substr_count($admin->get("index.php?p=contabilita&anno=$Y&conto=1")['corpo'], 'data-movimento=') === 3
          && substr_count($admin->get("index.php?p=contabilita&anno=$P&voce=E-A1")['corpo'], 'data-movimento=') === 1, 'filtri: testo, conto (anche come destinazione), voce, anno', $esito);
    $r = $admin->get("index.php?p=contabilita-csv&anno=$Y");
    verifica(str_contains($r['corpo'], 'Data;Tipo;Codice voce;Voce Modello D;') && str_contains($r['corpo'], ';E-A4;A4 Erogazioni liberali;Donazione;Paolo Esterno;;Cassa;;1.234,56;'), 'CSV della prima nota', $esito);
    $admin->get("index.php?p=contabilita-movimento&id=$libero");
    $r = $admin->post("index.php?p=contabilita-movimento&id=$libero", ['azione' => 'elimina']);
    verifica(str_contains(testo($r), 'andrebbe sotto zero') && (int) $uno("SELECT COUNT(*) FROM contabilita_movimenti WHERE id_movimento = '$libero'") === 1, 'eliminare l\'entrata che copre le uscite: la cassa andrebbe sotto zero, rifiutato', $esito);

    echo "\n4. Ricevute\n";
    $ric = static fn(array $d, string $q = ''): array => $admin->post('index.php?p=ricevuta-modulo' . $q, $d);
    $r = $admin->get('index.php?p=ricevuta-modulo');
    verifica(str_contains(testo($r), "Sarà la n. 1/$Y") && str_contains(testo($r), 'Sopra € 77,47 la ricevuta porta il bollo da € 2,00'), 'modulo: prossimo numero e regola del bollo', $esito);
    $r = $ric(['tipo' => 'quota', 'id_socio' => '', 'intestatario' => 'X', 'causale' => 'Quota', 'data' => $oggi, 'importo' => '50', 'id_conto' => '1', 'metodo' => 'contanti']);
    verifica(str_contains(testo($r), 'sceglilo dall\'elenco'), 'quota senza socio: rifiutata', $esito);
    $r = $ric(['tipo' => 'quota', 'id_socio' => '1', 'intestatario' => '', 'causale' => "Quota associativa $Y", 'data' => date('Y-m-d', strtotime('+1 day')), 'importo' => '50', 'id_conto' => '1', 'metodo' => 'contanti']);
    verifica(str_contains(testo($r), 'non può essere futura') && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti') === 7, 'data futura: rifiutata, e nessuna entrata orfana', $esito);
    $r = $ric(['tipo' => 'quota', 'id_socio' => '1', 'intestatario' => '', 'causale' => "Quota associativa $Y", 'data' => $oggi, 'importo' => '50', 'id_conto' => '1', 'metodo' => 'contanti']);
    $r1 = idDa($r);
    verifica(str_contains($r['location'], 'p=ricevuta&id=') && $uno("SELECT CONCAT(numero, '/', anno, '|', intestatario, '|', bollo) FROM ricevute WHERE id_ricevuta = '$r1'") === "1/$Y|Mario Rossi|nessuno",
        'quota: n. 1, nome dal socio, sotto soglia niente bollo', $esito);
    verifica($uno("SELECT CONCAT(m.voce, '|', m.importo, '|', m.id_socio) FROM ricevute r JOIN contabilita_movimenti m ON m.id_movimento = r.id_movimento WHERE r.id_ricevuta = '$r1'") === 'E-A1|50.00|1',
        '...e l\'entrata è nella prima nota, voce A1', $esito);
    $r = $admin->get($r['location']);
    verifica(str_contains(testo($r), "Ricevuta n. 1/$Y emessa e entrata registrata nella prima nota.") && str_contains(testo($r), 'cinquanta/00'), 'scheda della ricevuta, importo in lettere', $esito);
    $r = $ric(['tipo' => 'liberalita', 'id_socio' => '', 'intestatario' => 'Paola Donatrice', 'codice_fiscale' => 'ABC', 'causale' => 'Contributo', 'data' => $oggi, 'importo' => '100', 'id_conto' => '2', 'metodo' => 'bonifico']);
    verifica(str_contains(testo($r), 'codice fiscale di chi versa non è valido'), 'codice fiscale sbagliato: rifiutato', $esito);
    $r2 = idDa($ric(['tipo' => 'liberalita', 'id_socio' => '', 'intestatario' => 'Paola Donatrice', 'codice_fiscale' => 'dnt pla 80a41 h501x', 'causale' => 'Contributo', 'data' => $oggi, 'importo' => '100', 'id_conto' => '2', 'metodo' => 'bonifico']));
    verifica($uno("SELECT CONCAT(numero, '|', codice_fiscale, '|', bollo, '|', testo_bollo) FROM ricevute WHERE id_ricevuta = '$r2'") === "2|DNTPLA80A41H501X|marca|Marca da bollo da € 2,00 applicata sull'originale."
          && $uno("SELECT m.voce FROM ricevute r JOIN contabilita_movimenti m ON m.id_movimento = r.id_movimento WHERE r.id_ricevuta = '$r2'") === 'E-A4',
        'erogazione liberale sopra soglia: n. 2, marca da bollo, voce A4', $esito);
    if (date('m-d') !== '01-01') {
        $r = $ric(['tipo' => 'corso', 'id_socio' => '2', 'intestatario' => '', 'causale' => 'Corso', 'data' => date('Y-m-d', strtotime('-1 day')), 'importo' => '80', 'id_conto' => '1', 'metodo' => 'contanti']);
        verifica(str_contains(testo($r), "La ricevuta n. 2/$Y è del") && str_contains(testo($r), 'la numerazione segue le date'), 'R-RIC-2: data anteriore all\'ultima ricevuta: rifiutata', $esito);
    }
    // Esenzione: le ricevute nuove la riportano, quelle già emesse no (R-RIC-5).
    $admin->post('index.php?p=configurazione', ['regime_bollo' => 'esente', 'codice_fiscale' => '97000000001'] + $imp);
    $r = $admin->get("index.php?p=contabilita-movimento&id=$libero");
    verifica(str_contains($r['corpo'], 'data-gic="emetti"'), 'un\'entrata senza ricevuta propone «Emetti ricevuta»', $esito);
    $r = $admin->get("index.php?p=ricevuta-modulo&movimento=$libero");
    verifica(str_contains(testo($r), 'Esente da bollo') && str_contains(testo($r), '€ 1.234,56') && !str_contains($r['corpo'], 'name="importo"'), 'dalla prima nota: data e importo sono quelli dell\'entrata', $esito);
    $r = $ric(['tipo' => 'liberalita', 'intestatario' => 'Paolo Esterno', 'causale' => 'Donazione', 'metodo' => 'carta'], '&movimento=' . rawurlencode($libero));
    $r3 = idDa($r);
    verifica($uno("SELECT CONCAT(numero, '|', importo, '|', bollo, '|', id_movimento) FROM ricevute WHERE id_ricevuta = '$r3'") === "3|1234.56|esente|$libero"
          && $uno("SELECT metodo FROM contabilita_movimenti WHERE id_movimento = '$libero'") === 'carta', 'ricevuta per un\'entrata già registrata: n. 3, esente; il mezzo di pagamento va anche sull\'entrata', $esito);
    $r = $admin->get("index.php?p=ricevuta-modulo&movimento=$libero");
    verifica($r['stato'] === 302 && $r['location'] === 'index.php?p=ricevuta&id=' . $r3, 'R-RIC-4: un\'entrata con ricevuta rimanda alla ricevuta', $esito, $r['location']);
    $r = $admin->post("index.php?p=contabilita-movimento&id=$libero", ['data' => $oggi, 'importo' => '1.000,00', 'voce' => 'E-A4', 'id_conto' => '1', 'descrizione' => 'Donazione']);
    verifica(str_contains(testo($r), 'data, importo e tipo non si cambiano'), 'R-CONT-4: l\'importo di un\'entrata con ricevuta non cambia', $esito);
    $r = $admin->post("index.php?p=contabilita-movimento&id=$libero", ['data' => $oggi, 'importo' => '1.234,56', 'voce' => 'E-A6', 'id_conto' => '1', 'descrizione' => 'Donazione di Paolo']);
    verifica($r['stato'] === 302 && $uno("SELECT voce FROM contabilita_movimenti WHERE id_movimento = '$libero'") === 'E-A6', '...descrizione e voce sì', $esito);
    $admin->post("index.php?p=contabilita-movimento&id=$libero", ['data' => $oggi, 'importo' => '1.234,56', 'voce' => 'E-A4', 'id_conto' => '1', 'descrizione' => 'Donazione di Paolo']);

    $r = $admin->get("index.php?p=ricevuta-stampa&id=$r2");
    verifica(str_contains(testo($r), "Ricevuta n. 2/$Y") && str_contains(testo($r), 'Gruppo Grotte Prova APS') && str_contains(testo($r), 'C.F. 97000000001')
          && str_contains(testo($r), 'euro cento/00') && str_contains(testo($r), 'Marca da bollo da € 2,00') && str_contains(testo($r), 'Erogazione liberale senza controprestazione.'),
        'stampa: ente, importo in lettere, bollo e testo della liberalità fissati all\'emissione', $esito);
    $r = $admin->get("index.php?p=ricevuta-stampa&id=$r1");
    verifica(!str_contains(testo($r), 'Erogazione liberale senza') && !str_contains($r['corpo'], 'data-gic="bollo"'), '...una quota non ha testo di liberalità né bollo', $esito);
    verifica(str_contains(testo($admin->get("index.php?p=ricevuta-stampa&id=$r3")), 'Esente da imposta di bollo ai sensi dell\'art. 82'), '...una esente riporta la dicitura', $esito);

    echo "\n5. Rendiconto per cassa (Modello D)\n";
    $r = $admin->get("index.php?p=contabilita-rendiconto&anno=$Y");
    verifica(preg_match('/data-voce="E-A4"><td><a href="index\.php\?p=contabilita&amp;anno=' . $Y . '&amp;voce=E-A4">4\) Erogazioni liberali<\/a><\/td><td[^>]*><span>1\.334,56<\/span><\/td><td[^>]*><span>0,00/', $r['corpo']) === 1,
        'erogazioni liberali: 1.334,56 quest\'anno, 0 l\'anno prima, con il link alla prima nota', $esito);
    $csv = $admin->get("index.php?p=contabilita-rendiconto-csv&anno=$Y")['corpo'];
    $riga = static function (string $voce) use ($csv): string {
        foreach (explode("\r\n", $csv) as $l) {
            $c = str_getcsv($l, ';');
            if (($c[3] ?? '') === $voce) {
                return $c[4] . '|' . $c[5];
            }
        }
        return '?';
    };
    verifica($riga('1) Entrate da quote associative e apporti dei fondatori') === '50,00|300,00' && $riga('2) Servizi') === '0,00|200,00', 'colonne dell\'anno e dell\'anno prima', $esito);
    verifica($riga('Avanzo/disavanzo attività di interesse generale') === '1.350,00|100,00', 'avanzo delle attività di interesse generale', $esito, $riga('Avanzo/disavanzo attività di interesse generale'));
    verifica($riga('Avanzo/disavanzo d\'esercizio prima delle imposte') === '1.350,00|100,00'
          && $riga('Avanzo/disavanzo d\'esercizio prima di investimenti e disinvestimenti patrimoniali, e finanziamenti') === '1.340,00|100,00', 'imposte sottratte', $esito);
    verifica($riga('Avanzo/disavanzo da entrate e uscite per investimenti e disinvestimenti patrimoniali e finanziamenti') === '-100,00|0,00'
          && $riga('Avanzo/disavanzo complessivo') === '1.240,00|100,00', 'investimenti e avanzo complessivo', $esito);
    verifica($riga('Cassa') === '850,00|100,00' && $riga('Depositi bancari e postali') === '1.590,00|1.100,00', 'cassa e banca a fine anno', $esito, $riga('Cassa') . ' ' . $riga('Depositi bancari e postali'));
    verifica(str_contains(testo($r), "Nel $P la variazione di cassa e banca differisce dall'avanzo complessivo di") && !str_contains(testo($r), "Nel $Y la variazione"),
        'quadratura: torna quest\'anno; l\'anno prima no, per i saldi iniziali', $esito);
    $r = $admin->get("index.php?p=contabilita-rendiconto-stampa&anno=$Y");
    verifica(str_contains(testo($r), "Rendiconto per cassa — esercizio $Y") && str_contains($r['corpo'], 'data-gic="riepilogo"') && !str_contains($r['corpo'], 'p=contabilita&amp;anno='), 'stampa del Modello D, senza link', $esito);

    echo "\n6. Annullamento e registro\n";
    $r = $admin->post("index.php?p=ricevuta&id=$r1", ['motivo' => '']);
    verifica(str_contains(testo($r), 'Scrivi il motivo'), 'annullare senza motivo: rifiutato', $esito);
    $admin->post("index.php?p=ricevuta&id=$r1", ['motivo' => 'Importo sbagliato']);
    verifica((int) $uno("SELECT annullata FROM ricevute WHERE id_ricevuta = '$r1'") === 1, 'R-RIC-3: ricevuta annullata', $esito);
    $quota = $uno("SELECT id_movimento FROM ricevute WHERE id_ricevuta = '$r1'");
    $r = $admin->post("index.php?p=contabilita-movimento&id=$quota", ['azione' => 'elimina']);
    verifica($r['stato'] === 302 && $uno("SELECT id_movimento FROM ricevute WHERE id_ricevuta = '$r1'") === null, 'annullata la ricevuta, l\'entrata si elimina; la ricevuta resta', $esito);
    $r4 = idDa($ric(['tipo' => 'quota', 'id_socio' => '1', 'intestatario' => '', 'causale' => "Quota associativa $Y", 'data' => $oggi, 'importo' => '40', 'id_conto' => '1', 'metodo' => 'contanti']));
    verifica((int) $uno("SELECT numero FROM ricevute WHERE id_ricevuta = '$r4'") === 4, 'il numero dell\'annullata non si riusa: la nuova è la 4', $esito);
    $r = $admin->get("index.php?p=ricevute&anno=$Y");
    verifica(substr_count($r['corpo'], 'data-ricevuta=') === 4 && preg_match('/data-gic="totale">€ 1\.374,56/', $r['corpo']) === 1, 'registro: 4 numeri, totale delle sole valide', $esito);
    verifica(substr_count($admin->get("index.php?p=ricevute&anno=$Y&stato=annullate")['corpo'], 'data-ricevuta=') === 1, 'filtro annullate', $esito);
    $r = $admin->get("index.php?p=ricevuta-stampa&id=$r1");
    verifica(str_contains(testo($r), 'ANNULLATA — Importo sbagliato'), 'la stampa di un\'annullata lo dice', $esito);
    $r = $admin->get("index.php?p=ricevute-csv&anno=$Y");
    verifica(str_contains($r['corpo'], "1/$Y;") && str_contains($r['corpo'], 'Annullata;Importo sbagliato'), 'CSV del registro', $esito);

    echo "\n7. Copia di sicurezza e importazione\n";
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $copiaGic = $admin->get($r['location'])['corpo'];
    verifica(str_contains($copiaGic, '"ricevute"') && str_contains($copiaGic, '"contabilita_movimenti"'), 'la copia contiene la contabilità', $esito);
    $db->exec("UPDATE contabilita_impostazioni SET denominazione = 'Cambiato'");
    $db->exec('DELETE FROM ricevute WHERE numero = 4');
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'gic.json', $copiaGic, 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $r = $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    verifica(str_contains(testo($r), 'ricevute') && !str_contains(testo($r), 'Il file non contiene la contabilità'), 'anteprima: la contabilità c\'è', $esito);
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione completata') && (int) $uno('SELECT COUNT(*) FROM ricevute') === 4
          && $uno('SELECT denominazione FROM contabilita_impostazioni') === 'Gruppo Grotte Prova APS' && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti WHERE id_socio = 1') === 2,
        'ripristino: ricevute, impostazioni e legami ai soci tornano com\'erano', $esito, mb_substr(testo($r), 0, 300));
    $vecchia = ['formato' => 'gestionale-speleo-backup', 'versione_app' => '1.3.4', 'tabelle' => ['soci' => [['id_socio' => 1, 'nome' => 'Mario', 'cognome' => 'Rossi', 'attivo' => true]]]];
    $admin->get('index.php?p=importa');
    $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'vecchia.json', json_encode($vecchia), 'application/json');
    $file = preg_match('/file=([^&]+)/', $r['location'], $m) ? rawurldecode($m[1]) : '';
    $r = $admin->get('index.php?p=importa&file=' . rawurlencode($file));
    verifica(str_contains(testo($r), 'Il file non contiene la contabilità'), 'copia senza contabilità: l\'anteprima avvisa', $esito);
    $r = $admin->post('index.php?p=importa&file=' . rawurlencode($file), ['azione' => 'importa', 'capito' => '1']);
    verifica(str_contains(testo($r), 'Importazione completata') && (int) $uno('SELECT COUNT(*) FROM ricevute') === 4 && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti') === 9
          && str_contains(testo($r), 'erano legati a un socio'), '...la contabilità resta; si dice dei legami ai soci persi', $esito, mb_substr(testo($r), 0, 400));

    echo "\n8. Consultazione da parte dei soci\n";
    // Dopo l'importazione le ricevute hanno perso il socio: la quota $r4 diventa di Anna.
    $db->exec("INSERT INTO soci (id_socio, nome, cognome, anno_di_associazione, attivo) VALUES (2, 'Anna', 'Bianchi', 2010, 1)");
    $db->exec("UPDATE ricevute SET id_socio = 2 WHERE id_ricevuta = '$r4'");
    $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('u-2', 'anna@prova.it', '" . password_hash('Anna-Prova-1', PASSWORD_DEFAULT) . "', 'utente', 2, 0)");
    $anna = new Browser($base);
    $anna->get('index.php?p=login');
    $anna->post('index.php?p=login', ['email' => 'anna@prova.it', 'password' => 'Anna-Prova-1']);
    $r = $anna->get('index.php?p=home');
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'p=contabilita"'), 'utente semplice: la voce Contabilità c\'è', $esito);
    $r = $anna->get("index.php?p=contabilita&anno=$Y");
    verifica($r['stato'] === 200 && str_contains($r['corpo'], 'data-gic="prima-nota"') && str_contains($r['corpo'], 'data-gic="sola-lettura"')
          && str_contains(testo($r), 'Paola Donatrice') && !str_contains($r['corpo'], 'p=contabilita-movimento') && !str_contains($r['corpo'], 'p=ricevuta-modulo')
          && !str_contains($r['corpo'], 'p=contabilita-conti'), 'prima nota in lettura, nomi compresi, senza pulsanti di modifica', $esito);
    verifica(!str_contains($r['corpo'], 'p=ricevuta&amp;id=' . rawurlencode($r2)), '...la ricevuta di un altro non si apre dalla prima nota', $esito);
    foreach (["contabilita-csv&anno=$Y", "contabilita-rendiconto&anno=$Y", "contabilita-rendiconto-stampa&anno=$Y", "contabilita-rendiconto-csv&anno=$Y"] as $p) {
        $x = $anna->get("index.php?p=$p");
        verifica($x['stato'] === 200, "il socio apre $p", $esito, (string) $x['stato']);
    }
    foreach (['contabilita-movimento&tipo=entrata', 'contabilita-conti', 'ricevuta-modulo', 'ricevute-csv'] as $p) {
        $x = $anna->get("index.php?p=$p");
        verifica($x['stato'] === 403, "...non $p", $esito, (string) $x['stato']);
    }
    $r = $anna->get("index.php?p=ricevute&anno=$Y");
    verifica($r['stato'] === 200 && str_contains(testo($r), 'Le mie ricevute') && substr_count($r['corpo'], 'data-ricevuta=') === 1
          && !str_contains(testo($r), 'Paola Donatrice') && !str_contains($r['corpo'], 'ricevute-csv'), 'ricevute: solo la propria', $esito);
    $r = $anna->get('index.php?p=ricevuta&id=' . rawurlencode($r4));
    verifica($r['stato'] === 200 && !str_contains($r['corpo'], 'name="motivo"') && !str_contains($r['corpo'], 'contabilita-movimento'), '...che si apre in lettura', $esito, (string) $r['stato']);
    $r = $anna->get('index.php?p=ricevuta-stampa&id=' . rawurlencode($r4));
    verifica($r['stato'] === 200, '...e si ristampa', $esito, (string) $r['stato']);
    foreach (['ricevuta', 'ricevuta-stampa'] as $p) {
        $x = $anna->get("index.php?p=$p&id=" . rawurlencode($r2));
        verifica($x['stato'] === 404 && !str_contains($x['corpo'], 'Paola Donatrice'), "la ricevuta di un altro no ($p)", $esito, (string) $x['stato']);
    }
    $anna->get('index.php?p=ricevuta&id=' . rawurlencode($r4));
    $x = $anna->post('index.php?p=ricevuta&id=' . rawurlencode($r4), ['motivo' => 'prova']);
    verifica($x['stato'] === 403 && (int) $uno("SELECT annullata FROM ricevute WHERE id_ricevuta = '$r4'") === 0, 'il socio non annulla nemmeno la propria', $esito, (string) $x['stato']);
    $x = $anna->post('index.php?p=contabilita-movimento&tipo=entrata', ['data' => $oggi, 'importo' => '1', 'voce' => 'E-A1', 'id_conto' => '1', 'descrizione' => 'x', 'metodo' => 'contanti']);
    verifica($x['stato'] === 403, '...e non registra movimenti', $esito, (string) $x['stato']);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
