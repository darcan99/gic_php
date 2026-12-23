<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: prove/prova-associazione.php
 *  Descrizione ..: Prova di dati associativi, tipologie di socio, quote
 *                  incassate in blocco, affiliazioni e materiale previsto dalla
 *                  pianificazione (R-QUO-1…4, R-AFF-1…3, R-MOV-6).
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */

require __DIR__ . '/comune.php';
require __DIR__ . '/Browser.php';

[$radiceWeb, $urlRadice, $dbHost, $dbPorta, $dbUtente, $dbPassword] = array_pad(array_slice($argv, 1), 6, '');
if ($dbUtente === '') {
    exit("Uso: php prove/prova-associazione.php RADICE_WEB URL_RADICE DB_HOST DB_PORTA DB_UTENTE [DB_PASSWORD]\n");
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
               (1, '001', 'Mario', 'Rossi', 2000, 1), (2, '002', 'Anna', 'Bianchi', 2010, 1), (3, '003', 'Luca', 'Verdi', 2015, 1), (4, '004', 'Sara', 'Neri', 2024, 1)");
    $db->exec("UPDATE utenti SET id_socio = 1 WHERE email = 'admin@prova.it'");
    $utenti = [];
    foreach ([['u-anna', 'anna', 2], ['u-luca', 'luca', 3], ['u-sara', 'sara', 4]] as [$idU, $nome, $socio]) {
        $hash = password_hash('Socio-Prova-1', PASSWORD_DEFAULT);
        $db->exec("INSERT INTO utenti (id_utente, email, password_hash, ruolo, id_socio, deve_cambiare_password) VALUES ('$idU', '$nome@prova.it', '$hash', 'utente', $socio, 0)");
    }
    $admin->get('index.php?p=login');
    $admin->post('index.php?p=login', ['email' => 'admin@prova.it', 'password' => 'Admin-Prova-1']);
    foreach (['anna', 'luca', 'sara'] as $nome) {
        $$nome = new Browser($base);
        $$nome->get('index.php?p=login');
        $$nome->post('index.php?p=login', ['email' => "$nome@prova.it", 'password' => 'Socio-Prova-1']);
    }

    $Y = (int) date('Y');
    $oggi = date('Y-m-d');
    $stato = static fn(Browser $b, string $p): int => $b->get('index.php?p=' . $p)['stato'];
    // Anna è la tesoriera, Luca un socio qualunque.
    $db->exec("INSERT INTO cariche (id_carica, id_ruolo, id_socio, nome_socio, dal) SELECT 'c-t', id_ruolo, 2, 'Bianchi, Anna', '2020-01-01' FROM organi_ruoli WHERE nome = 'Tesoriere'");
    $db->exec('UPDATE soci SET id_tipologia = 1');
    $db->exec("INSERT INTO soci_riservati (id_socio, codice_fiscale, indirizzo, cap, comune, provincia) VALUES (3, 'VRDLCU96S02L182X', 'Via del Colle 3', '00019', 'Tivoli', 'RM')");

    echo "\n1. Dati dell'associazione\n";
    $dati = ['denominazione' => 'Gruppo Grotte Prova APS', 'codice_fiscale' => '97000000001', 'partita_iva' => '', 'sede' => 'Roma', 'iscrizione_runts' => '', 'data_costituzione' => '1985-05-04',
             'email' => 'info@example.org', 'pec' => '', 'telefono' => '', 'sito' => 'example.org', 'iban' => 'it60 x054 2811 1010 0000 0123 456'];
    $anna->get('index.php?p=associazione-modulo');
    $r = $anna->post('index.php?p=associazione-modulo', ['iban' => 'IT60X0542811101000000123457'] + $dati);
    verifica(str_contains(errore($r), 'IBAN non è valido') && str_contains($r['corpo'], 'value="Gruppo Grotte Prova APS"'), 'IBAN con una cifra sbagliata: rifiutato, i campi restano', $esito, errore($r));
    verifica(str_contains(errore($anna->post('index.php?p=associazione-modulo', ['email' => 'non-valida'] + $dati)), 'email non è un indirizzo valido'), 'email non valida: rifiutata', $esito);
    $r = $anna->post('index.php?p=associazione-modulo', $dati);
    verifica($r['location'] === 'index.php?p=associazione' && $uno('SELECT CONCAT(iban, sito) FROM contabilita_impostazioni') === 'IT60X0542811101000000123456https://example.org', 'la tesoriera li salva', $esito, errore($r));
    $r = $luca->get('index.php?p=associazione');
    verifica($r['stato'] === 200 && str_contains(testo($r), 'IT60 X054 2811 1010 0000 0123 456') && !str_contains($r['corpo'], '<form method="post" action="index.php?p=associazione"') && !str_contains($r['corpo'], 'p=associazione-modulo'), 'un socio li legge e non li cambia', $esito);
    verifica($stato($luca, 'associazione-modulo') === 403 && $stato($luca, 'quote') === 403 && $stato($luca, 'affiliazione') === 403, '...né apre le pagine di gestione', $esito);
    $luca->get('index.php?p=associazione');
    verifica($luca->post('index.php?p=associazione', ['azione' => 'tipologia', 'id_tipologia' => '1', 'nome' => 'Ordinario', 'quota' => '1'])['stato'] === 403, '...né le tipologie', $esito);

    echo "\n2. Tipologie di socio\n";
    $r = $anna->get('index.php?p=quote');
    verifica(str_contains($r['corpo'], 'data-gic="da-impostare"') && str_contains(testo($r), 'Manca l\'importo della quota per: Ordinario'), 'senza importo si dice quale manca', $esito);
    $tip = static function (string $id, string $nome, string $quota, string $azione = 'tipologia') use ($anna): array {
        $anna->get('index.php?p=associazione');
        return $anna->post('index.php?p=associazione', ['azione' => $azione, 'id_tipologia' => $id, 'nome' => $nome, 'quota' => $quota]);
    };
    verifica(str_contains(errore($tip('1', 'Ordinario', '-5')), 'non può essere negativo'), 'quota negativa: rifiutata', $esito);
    verifica(str_contains(errore($tip('', 'giovane', '5')), 'Esiste già la tipologia'), 'nome doppio: rifiutato', $esito);
    $tip('1', 'Ordinario', '40');
    $tip('2', 'Giovane', '20,50');
    $tip('', 'Familiare', '30');
    $fam = (string) $uno("SELECT id_tipologia FROM tipologie_socio WHERE nome = 'Familiare'");
    verifica($uno('SELECT GROUP_CONCAT(quota ORDER BY id_tipologia) FROM tipologie_socio') === '40.00,20.50,0.00,30.00', 'quote modificate, tipologia aggiunta', $esito);
    verifica(str_contains(errore($tip('1', '', '', 'elimina-tipologia')), 'Ci sono soci di questa tipologia'), 'in uso: non si elimina', $esito);
    $tip($fam, '', '', 'elimina-tipologia');
    verifica((int) $uno('SELECT COUNT(*) FROM tipologie_socio') === 3, 'senza soci: si elimina', $esito);
    $r = $admin->get('index.php?p=socio-modulo');
    verifica(preg_match('/<option value="1" selected>Ordinario/', $r['corpo']) === 1, 'un socio nuovo parte da «Ordinario»', $esito);
    $r = $admin->post('index.php?p=socio-modulo', ['codice_socio' => '005', 'nome' => 'Zoe', 'cognome' => 'Onori', 'anno_di_associazione' => '1980', 'attivo' => '1', 'id_tipologia' => '3']);
    verifica((int) $uno("SELECT id_tipologia FROM soci WHERE cognome = 'Onori'") === 3, '...e si sceglie un\'altra tipologia', $esito, errore($r));
    $zoe = (int) $uno("SELECT id_socio FROM soci WHERE cognome = 'Onori'");
    $db->exec('UPDATE soci SET id_tipologia = 2 WHERE id_socio = 4');

    echo "\n3. Incasso delle quote\n";
    $r = $anna->get('index.php?p=quote');
    $r2 = static fn(array $r, int $id): string => preg_match('/data-socio="' . $id . '" data-stato="([a-z_]+)"/', $r['corpo'], $m) ? $m[1] : '';
    verifica($r2($r, 1) === 'da_pagare' && $r2($r, $zoe) === 'non_dovuta' && preg_match('/name="importo\[4\]"[^>]*value="20,50"/s', $r['corpo']) === 1, 'ognuno ha l\'importo della sua tipologia; l\'onorario non paga', $esito);
    $q = static fn(array $soci, array $altro = [], ?int $anno = null): array => $anna->post('index.php?p=quote&anno=' . ($anno ?? $Y), $altro + ['soci' => $soci, 'importo' => ['1' => '40,00', '2' => '40,00', '3' => '40,00', '4' => '20,50'], 'data' => $oggi, 'metodo' => 'contanti', 'id_conto' => '1', 'completo' => '1']);
    verifica(str_contains(errore($q([])), 'Spunta almeno un socio'), 'nessuno spuntato', $esito);
    verifica(str_contains(errore($q(['3'], ['metodo' => ''])), 'Indica come'), 'senza metodo', $esito);
    verifica(str_contains(errore($q(['3'], ['completo' => ''])), 'incompleto'), 'modulo arrivato a metà: niente', $esito);
    $r = $q(['3', '4'], ['importo' => ['3' => '40', '4' => 'boh']]);
    verifica(str_contains(errore($r), 'Neri, Sara') && (int) $uno('SELECT COUNT(*) FROM ricevute') === 0 && (int) $uno('SELECT COUNT(*) FROM contabilita_movimenti') === 0 && str_contains($r['corpo'], 'id="q-3" checked'),
        'un importo sbagliato: dice di chi, non registra niente, le spunte restano', $esito, errore($r));
    $r = $q(['3', '4']);
    verifica($r['stato'] === 302 && $uno("SELECT GROUP_CONCAT(CONCAT(numero, ':', id_socio, ':', importo, ':', anno_quota) ORDER BY numero) FROM ricevute") === "1:4:20.50:$Y,2:3:40.00:$Y", 'due quote, due ricevute', $esito, errore($r));
    verifica($uno("SELECT CONCAT(COUNT(*), ':', SUM(importo), ':', MIN(voce)) FROM contabilita_movimenti WHERE tipo = 'entrata'") === '2:60.50:E-A1', '...e due entrate nella prima nota', $esito);
    verifica($uno('SELECT CONCAT(intestatario, codice_fiscale, indirizzo, causale) FROM ricevute WHERE id_socio = 3') === "Luca VerdiVRDLCU96S02L182XVia del Colle 3, 00019 Tivoli (RM)Quota associativa $Y", 'nome, codice fiscale e indirizzo vengono dalla scheda del socio', $esito, (string) $uno('SELECT CONCAT_WS("|", intestatario, codice_fiscale, indirizzo, causale) FROM ricevute WHERE id_socio = 3'));
    $r = $anna->get('index.php?p=quote');
    verifica(str_contains(testo($r), '2 quote incassate: ricevute dalla n. 1 alla n. 2/' . $Y) && str_contains(testo($r), '2 pagate (€ 60,50) · 2 da pagare · 1 non dovute'), 'esito e conteggi', $esito);
    verifica(str_contains(errore($q(['3'])), 'risulta già incassata') && (int) $uno('SELECT COUNT(*) FROM ricevute') === 2, 'una quota già incassata non si incassa due volte', $esito);
    $r = $q(['3'], [], $Y + 1);
    verifica($r['stato'] === 302 && $uno('SELECT CONCAT(anno, anno_quota) FROM ricevute WHERE numero = 3') === $Y . ($Y + 1), 'la quota dell\'anno prossimo si paga già adesso', $esito, errore($r));

    echo "\n4. Ricevuta annullata, entrate senza ricevuta, voto\n";
    $luca3 = (string) $uno("SELECT id_ricevuta FROM ricevute WHERE id_socio = 3 AND anno_quota = $Y");
    $mov3 = (string) $uno("SELECT id_movimento FROM ricevute WHERE id_ricevuta = '$luca3'");
    $anna->get('index.php?p=ricevuta&id=' . $luca3);
    $anna->post('index.php?p=ricevuta&id=' . $luca3, ['motivo' => 'Nome sbagliato']);
    $r = $anna->get('index.php?p=quote');
    verifica($r2($r, 3) === 'senza_ricevuta' && str_contains($r['corpo'], 'movimento=' . $mov3), 'ricevuta annullata: il denaro resta, si propone solo di rifare la ricevuta', $esito, $r2($r, 3));
    verifica(str_contains(errore($q(['3'])), 'risulta già incassata'), '...e non si incassa di nuovo', $esito);
    verifica(preg_match('/name="anno_quota"[^>]*value="' . $Y . '"/', $anna->get('index.php?p=ricevuta-modulo&movimento=' . $mov3)['corpo']) === 1, '...il modulo riparte dallo stesso anno', $esito);
    $r = $anna->post('index.php?p=ricevuta-modulo&movimento=' . $mov3, ['tipo' => 'quota', 'id_socio' => '3', 'causale' => 'Quota', 'anno_quota' => (string) $Y]);
    verifica($r2($anna->get('index.php?p=quote'), 3) === 'pagata', '...rifatta: di nuovo pagata', $esito, errore($r));
    $db->exec('UPDATE organi_impostazioni SET voto_solo_quota = 1');
    $admin->get('index.php?p=riunione-modulo');
    $r = $admin->post('index.php?p=riunione-modulo', ['chi' => 'assemblea', 'prima_data' => $oggi, 'prima_ora' => '21:00', 'seconda_data' => '', 'seconda_ora' => '', 'luogo' => 'Sede', 'punti' => 'Varie', 'collegamento' => '', 'note_convocazione' => '']);
    $c = $admin->get((string) $r['location'])['corpo'];
    preg_match_all('/name="modo\[(\d+)\]"/', $c, $votano);
    sort($votano[1]);
    verifica($votano[1] === ['3', '4', (string) $zoe], 'vota chi ha pagato la quota e chi non la deve; gli altri no', $esito, errore($r) . $r['location']);

    echo "\n5. Affiliazioni\n";
    $anna->get('index.php?p=affiliazione');
    $aff = ['azione' => 'salva', 'sigla' => 'SSI', 'nome' => 'Società Speleologica Italiana', 'stato' => 'attiva', 'codice' => '12', 'dal_anno' => '1990', 'costo' => '120', 'note' => ''];
    $anna->post('index.php?p=affiliazione', $aff);
    verifica(str_contains(errore($anna->post('index.php?p=affiliazione', $aff)), 'c\'è già'), 'lo stesso ente due volte: rifiutato', $esito);
    $anna->post('index.php?p=affiliazione', ['sigla' => 'FSL', 'nome' => 'Federazione Speleologica del Lazio', 'stato' => 'in_corso', 'codice' => '', 'dal_anno' => '', 'costo' => ''] + $aff);
    $sit = static fn(string $s): string => preg_match('/data-affiliazione="' . $s . '" data-situazione="([a-z_]+)"/', $luca->get('index.php?p=associazione')['corpo'], $m) ? $m[1] : '';
    verifica($sit('SSI') === 'da_pagare' && $sit('FSL') === 'no', 'l\'affiliazione attiva è da pagare, la domanda in corso no; i soci le vedono', $esito, $sit('SSI') . $sit('FSL'));
    $r = $anna->get('index.php?p=affiliazione&id=1');
    verifica(preg_match('/id="importo"[^>]*value="120,00"/', $r['corpo']) === 1 && preg_match('/id="anno"[^>]*value="' . $Y . '"/', $r['corpo']) === 1, 'anno e costo sono già compilati', $esito);
    $paga = ['azione' => 'paga', 'anno' => (string) $Y, 'importo' => '120', 'data' => $oggi, 'id_conto' => '2', 'metodo' => 'bonifico'];
    $db->exec("UPDATE contabilita_conti SET saldo_iniziale = 1000 WHERE id_conto = 2");
    $r = $anna->post('index.php?p=affiliazione&id=1', $paga);
    verifica($sit('SSI') === 'pagata' && $uno("SELECT CONCAT(importo, voce, id_conto, descrizione) FROM contabilita_movimenti WHERE tipo = 'uscita'") === "120.00U-A52Affiliazione SSI $Y", 'il pagamento scrive l\'uscita in prima nota', $esito, errore($r));
    verifica(str_contains(errore($anna->post('index.php?p=affiliazione&id=1', $paga)), 'già pagata') && (int) $uno("SELECT COUNT(*) FROM contabilita_movimenti WHERE tipo = 'uscita'") === 1, 'lo stesso anno due volte: rifiutato, nessuna uscita doppia', $esito);
    verifica(str_contains(errore($anna->post('index.php?p=affiliazione&id=1', ['azione' => 'elimina'])), 'Ci sono pagamenti'), 'con pagamenti non si elimina', $esito);
    $r = $anna->post('index.php?p=affiliazione&id=2', ['importo' => '50'] + $paga);
    verifica($uno("SELECT CONCAT(stato, dal_anno) FROM affiliazioni WHERE sigla = 'FSL'") === "attiva$Y", 'pagare la domanda in corso la rende attiva', $esito, errore($r));
    $u = (string) $uno("SELECT id_movimento FROM affiliazioni_pagamenti WHERE id_affiliazione = 1");
    $anna->get("index.php?p=contabilita-movimento&id=$u");
    $anna->post("index.php?p=contabilita-movimento&id=$u", ['azione' => 'elimina']);
    verifica($sit('SSI') === 'da_pagare', 'eliminata l\'uscita, l\'anno torna da pagare', $esito, $sit('SSI'));

    echo "\n6. Materiale previsto dalla pianificazione\n";
    $db->exec("INSERT INTO materiale (codice_articolo, codice_tipologia, marca, anno_fabbricazione) VALUES ('CASCO-01', 'DPICSC', 'Kong', $Y), ('CASCO-02', 'DPICSC', 'Petzl', $Y)");
    $db->exec("INSERT INTO carico_scarico_magazzino (id_carico_scarico_materiale, codice_articolo, carico_scarico, pezzi_nuovi, data_carico) VALUES ('c1', 'CASCO-01', 'Carico', 10, '$oggi'), ('c2', 'CASCO-02', 'Carico', 2, '$oggi')");
    $pian = static function (string $id) use ($db, $oggi): void {
        $db->exec("INSERT INTO pianificazione (id_pianificazione, data_compilazione, id_socio, data_inizio, topos, stato, materiale_extra) VALUES ('$id', '$oggi', 1, '$oggi', 'Abisso', 'programmata', 'trapano')");
        $db->exec("INSERT INTO pianificazione_materiale VALUES ('$id-a', '$id', 'CASCO-01', 4), ('$id-b', '$id', 'CASCO-02', 5)");
    };
    $pian('p1');
    $r = $admin->get('index.php?p=pianificazione-registra&id=p1');
    verifica(str_contains(testo($r), 'Altro materiale previsto: trapano'), 'l\'altro materiale passa nelle note', $esito);
    $r = $admin->post('index.php?p=pianificazione-registra&id=p1', ['dest' => 'attivita', 'data' => $oggi, 'topos' => 'Abisso']);
    $att = (string) $uno('SELECT id_attivita FROM attivita');
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(codice_articolo, quantita) ORDER BY codice_articolo) FROM materiale_previsto WHERE id_attivita = '$att'") === 'CASCO-014,CASCO-025', 'l\'elenco passa all\'attività', $esito, errore($r));
    verifica(str_contains($luca->get("index.php?p=attivita-scheda&id=$att")['corpo'], 'data-gic="previsto"') && !str_contains($luca->get("index.php?p=attivita-scheda&id=$att")['corpo'], 'scarta-previsto'), 'si legge nella scheda; chi non gestisce il materiale non lo tocca', $esito);
    $r = $admin->get("index.php?p=trasferimento&tipo=attivita&dest=$att");
    verifica(preg_match('/name="pezzi\[CASCO-01\]"[^>]*value="4"/', $r['corpo']) === 1 && preg_match('/name="pezzi\[CASCO-02\]"[^>]*value="2"/', $r['corpo']) === 1 && str_contains(testo($r), 'ne servono 5, disponibili 2'), 'la consegna si apre già compilata e dice che cosa non basta', $esito);
    $r = $admin->post("index.php?p=trasferimento&tipo=attivita&dest=$att", ['id_socio' => '3', 'id_magazziniere' => '', 'data' => $oggi, 'pezzi' => ['CASCO-01' => '4', 'CASCO-02' => '2'], 'completo' => '1']);
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(codice_articolo, quantita)) FROM materiale_previsto WHERE id_attivita = '$att'") === 'CASCO-023', 'quello che esce si toglie dall\'elenco; resta quello che manca', $esito, errore($r));
    $admin->get("index.php?p=attivita-scheda&id=$att");
    $admin->post("index.php?p=trasferimento&tipo=attivita&dest=$att", ['azione' => 'scarta-previsto']);
    verifica((int) $uno('SELECT COUNT(*) FROM materiale_previsto') === 0 && !str_contains($admin->get("index.php?p=attivita-scheda&id=$att")['corpo'], 'data-gic="previsto"'), '«Non serve più» lo toglie', $esito);
    $pian('p2');
    $admin->get('index.php?p=pianificazione-registra&id=p2');
    $admin->post('index.php?p=pianificazione-registra&id=p2', ['dest' => 'trasforma', 'modo' => 'nuovo', 'titolo' => 'Progetto Abisso', 'data' => $oggi, 'topos' => 'Abisso']);
    verifica($uno("SELECT GROUP_CONCAT(CONCAT(m.codice_articolo, m.quantita) ORDER BY m.codice_articolo) FROM materiale_previsto m JOIN progetti p ON p.id_progetto = m.id_progetto") === 'CASCO-014,CASCO-025', 'in un progetto nuovo l\'elenco lo segue', $esito);
    $prog = (string) $uno('SELECT id_progetto FROM progetti');
    $pian('p3');
    $admin->post('index.php?p=pianificazione-registra&id=p3', ['dest' => 'attivita', 'data' => $oggi, 'topos' => 'Abisso due']);
    $att2 = (string) $uno("SELECT id_attivita FROM attivita WHERE topos_attivita = 'Abisso due'");
    $admin->post("index.php?p=attivita-scheda&id=$att2", ['azione' => 'trasforma', 'verso' => 'esistente', 'id_progetto' => $prog]);
    verifica($uno("SELECT GROUP_CONCAT(quantita ORDER BY codice_articolo) FROM materiale_previsto WHERE id_progetto = '$prog'") === '8,10', 'trasformando un\'attività le quantità si sommano a quelle del progetto', $esito);

    echo "\n7. Copia e reimportazione\n";
    $q1 = "SELECT CONCAT_WS('|', (SELECT GROUP_CONCAT(id_tipologia ORDER BY id_socio) FROM soci), (SELECT COUNT(*) FROM affiliazioni), (SELECT COUNT(*) FROM affiliazioni_pagamenti), (SELECT SUM(quantita) FROM materiale_previsto), (SELECT GROUP_CONCAT(anno_quota ORDER BY anno, numero) FROM ricevute))";
    $prima = $uno($q1);
    $admin->get('index.php?p=configurazione');
    $r = $admin->post('index.php?p=configurazione', ['azione' => 'crea-backup']);
    $dati = json_decode($admin->get((string) $r['location'])['corpo'], true);
    verifica(is_array($dati) && isset($dati['tabelle']['affiliazioni'], $dati['tabelle']['tipologie_socio'], $dati['tabelle']['materiale_previsto']), 'la copia contiene le tabelle nuove', $esito, $r['location']);
    $importa = static function (array $dati) use ($admin): string {
        $admin->get('index.php?p=importa');
        $r = $admin->postFile('index.php?p=importa', ['azione' => 'carica'], 'copia', 'copia.json', json_encode($dati, JSON_UNESCAPED_UNICODE), 'application/json');
        $anteprima = testo($admin->get((string) $r['location']));
        return $anteprima . testo($admin->post((string) $r['location'], ['azione' => 'importa', 'capito' => '1']));
    };
    $db->exec('DELETE FROM affiliazioni_pagamenti');
    $db->exec('DELETE FROM affiliazioni');
    $db->exec('DELETE FROM materiale_previsto');
    $db->exec('UPDATE soci SET id_tipologia = 1');
    $r = $importa($dati);
    verifica($prima !== null && $uno($q1) === $prima, 'reimportata: tipologie, affiliazioni, pagamenti, anni di quota e materiale previsto come prima', $esito, $uno($q1) . ' / ' . $prima . ' ' . mb_substr($r, 0, 300));
    verifica(!str_contains($r, 'non conosce'), '...e nessuna tabella è sconosciuta', $esito);
    // Una copia della 0.27: niente tabelle nuove, niente anno della quota.
    unset($dati['tabelle']['tipologie_socio'], $dati['tabelle']['affiliazioni'], $dati['tabelle']['affiliazioni_pagamenti'], $dati['tabelle']['materiale_previsto']);
    foreach ($dati['tabelle']['soci'] as &$x) { unset($x['id_tipologia']); }
    foreach ($dati['tabelle']['ricevute'] as &$y) { unset($y['anno_quota']); }
    unset($x, $y);
    $r = $importa($dati);
    verifica($uno('SELECT CONCAT((SELECT COUNT(*) FROM tipologie_socio), (SELECT COUNT(*) FROM affiliazioni), (SELECT COUNT(*) FROM soci WHERE id_tipologia = 1))') === '325', 'copia della 0.27: tipologie e affiliazioni restano, i soci tornano ordinari', $esito, mb_substr($r, 0, 300));
    verifica((int) $uno("SELECT COUNT(*) FROM ricevute WHERE tipo = 'quota' AND anno_quota = anno") === (int) $uno("SELECT COUNT(*) FROM ricevute WHERE tipo = 'quota'"), '...e l\'anno della quota è quello della ricevuta', $esito);
} finally {
    $server->exec("DROP DATABASE IF EXISTS `$sigla`");
    elimina($cartella);
}

echo "\n{$esito['ok']} verifiche riuscite, {$esito['ko']} fallite\n";
exit($esito['ko'] === 0 ? 0 : 1);
