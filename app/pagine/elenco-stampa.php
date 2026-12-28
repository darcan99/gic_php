<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/elenco-stampa.php
 *  Descrizione ..: Gli elenchi da stampare, con gli stessi filtri e gli stessi permessi delle loro pagine.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.39.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

// R-STA-3: ogni elenco si legge dalla classe della sua pagina, che decide
// chi può vederlo e che cosa; qui si sceglie solo come metterlo sul foglio.
$g = static fn(string $k): string => is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
$data = [Csv::class, 'data'];
$euro = [Contabilita::class, 'euro'];
$admin = Permessi::isAdmin();
$cosa = $g('cosa');
/** Il titolo, i filtri attivi da scrivere sotto, e il ritorno alla pagina con gli stessi filtri. */
$apri = static function (string $titolo, array $filtri, int $quanti, string $uno, string $tanti, string $pagina, array $query = [], bool $largo = false): void {
    $filtri = array_filter($filtri, static fn($v): bool => $v !== '' && $v !== null);
    Stampa::apri($titolo, ['largo' => $largo, 'sotto' => [implode(' · ', [...array_values($filtri), $quanti . ' ' . ($quanti === 1 ? $uno : $tanti)])],
        'torna' => 'index.php?' . http_build_query(['p' => $pagina] + array_filter($query, static fn($v): bool => $v !== '' && $v !== 0)), 'indietro' => 'Torna all\'elenco']);
};
$cercato = static fn(string $t): string => $t !== '' ? "ricerca «{$t}»" : '';

switch ($cosa) {
    case 'soci':
        $f = ['testo' => $g('testo'), 'stato' => isset(Soci::STATI[$g('stato')]) ? $g('stato') : 'attivi', 'anno' => ctype_digit($g('anno')) ? $g('anno') : '',
              'certificato' => $admin && isset(Soci::CERTIFICATO[$g('certificato')]) ? $g('certificato') : ''];
        $r = Soci::elenco($f);
        $apri('Elenco dei soci', [$f['stato'] === 'tutti' ? '' : mb_strtolower(Soci::STATI[$f['stato']], 'UTF-8'), $f['anno'] !== '' ? "associati nel {$f['anno']}" : '', $f['certificato'] !== '' ? 'certificato medico: ' . mb_strtolower(Soci::CERTIFICATO[$f['certificato']], 'UTF-8') : '', $cercato($f['testo'])],
            count($r), 'socio', 'soci', 'soci', $f, $admin);
        echo $admin
            ? Stampa::tabella(['N.' => 'stretta', 'Cognome e nome' => '', 'Dal' => 'stretta', 'Telefono' => 'stretta', 'Email' => '', 'Nato il' => 'stretta', 'Codice fiscale' => 'cf', 'Comune' => '', 'Certificato medico' => 'stretta'],
                array_map(static fn(array $s): array => [$s['codice_socio'], $s['cognome'] . ' ' . $s['nome'], $s['anno_di_associazione'], $s['numero_telefono'], $s['email'], $data($s['data_di_nascita']), $s['codice_fiscale'],
                    $s['comune'] . ($s['provincia'] !== null ? ' (' . $s['provincia'] . ')' : ''), $data($s['certificato'])], $r))
            : Stampa::tabella(['N.' => 'stretta', 'Cognome e nome' => '', 'Associato dal' => 'stretta'], array_map(static fn(array $s): array => [$s['codice_socio'], $s['cognome'] . ' ' . $s['nome'], $s['anno_di_associazione']], $r));
        break;

    case 'riunioni':
        $f = Riunioni::filtri($_GET);
        $r = array_reverse(Riunioni::elenco($f));
        $apri('Assemblee e riunioni', [$f['libro'] !== '' ? Riunioni::nomeLibro($f['libro']) : '', $f['anno'] > 0 ? "anno {$f['anno']}" : '', $f['stato'] !== '' ? mb_strtolower(Riunioni::STATI[$f['stato']], 'UTF-8') : ''], count($r), 'riunione', 'riunioni', 'riunioni', $f);
        echo Stampa::tabella(['Data' => 'stretta', 'Riunione' => '', 'Luogo' => '', 'Stato' => 'stretta', 'Verbale' => 'stretta', 'Delibere' => 'num'], array_map(static fn(array $x): array => [
            $data(substr($x['prima_convocazione'], 0, 10)) . ' ' . substr($x['prima_convocazione'], 11, 5), Riunioni::titolo($x), $x['luogo'], Riunioni::STATI[$x['stato']], $x['numero'] ? 'n. ' . (int) $x['numero'] . '/' . (int) $x['anno'] : '',
            $x['numero'] ? (int) $x['n_delibere'] : ''], $r));
        break;

    case 'attivita':
        $f = ['testo' => $g('testo'), 'anno' => $g('anno'), 'tipo' => $g('tipo')];
        $r = array_reverse(Attivita::elenco($f));
        $apri('Attività', [$f['anno'] !== '' ? "anno {$f['anno']}" : '', $f['tipo'], $cercato($f['testo'])], count($r), 'attività', 'attività', 'attivita', $f, true);
        echo Stampa::tabella(['Data' => 'stretta', 'Tipo' => '', 'Luogo' => '', 'Descrizione' => 'larga', 'Organizzatore' => '', 'Partecipanti' => ''], array_map(static fn(array $x): array => [
            $data($x['data_attivita']), $x['tipo_attivita'], $x['topos_attivita'], $x['descrizione_attivita'], $x['organizzatore'], $x['partecipanti']], $r));
        break;

    case 'progetti':
        $f = ['testo' => $g('testo'), 'anno' => $g('anno'), 'tipo' => $g('tipo'), 'stato' => isset(Progetti::STATI[$g('stato')]) ? $g('stato') : 'aperti'];
        $r = Progetti::elenco($f);
        $apri('Progetti', [mb_strtolower(Progetti::STATI[$f['stato']], 'UTF-8'), $f['anno'] !== '' ? "anno {$f['anno']}" : '', $f['tipo'], $cercato($f['testo'])], count($r), 'progetto', 'progetti', 'progetti', $f, true);
        echo Stampa::tabella(['Progetto' => 'larga', 'Referente' => '', 'Partecipanti' => '', 'Inizio' => 'stretta', 'Fine' => 'stretta', 'Stato' => 'stretta'], array_map(static fn(array $x): array => [
            $x['descrizione_progetto'], $x['organizzatore'], $x['partecipanti'], $data($x['data_inizio_progetto']), $data($x['data_fine_progetto']), $x['chiuso'] ? 'chiuso' : 'aperto'], $r));
        break;

    case 'prima-nota':
        $f = Contabilita::filtri($_GET);
        $r = Contabilita::movimenti($f);
        $conti = Contabilita::conti();
        $conto = array_column($conti, 'nome', 'id_conto')[$f['conto']] ?? '';
        $apri("Prima nota {$f['anno']}", [$f['tipo'] !== '' ? mb_strtolower(Contabilita::TIPI[$f['tipo']], 'UTF-8') : '', $conto, $f['voce'] !== '' ? Contabilita::nomeVoce($f['voce']) : '', $cercato($f['testo'])], count($r), 'movimento', 'movimenti', 'contabilita', $f, true);
        $somma = static fn(string $t): float => array_sum(array_map(static fn(array $m): float => $m['tipo'] === $t ? (float) $m['importo'] : 0.0, $r));
        echo Stampa::tabella(['Data' => 'stretta', 'Descrizione' => 'larga', 'Voce' => '', 'Conto' => '', 'Ricevuta' => 'stretta', 'Entrate (€)' => 'num', 'Uscite (€)' => 'num'], array_map(static fn(array $m): array => [
            $data($m['data']), $m['descrizione'] . (($m['controparte'] ?? $m['label_socio']) !== null ? "\n" . ($m['controparte'] ?? $m['label_socio']) : ''), $m['tipo'] === 'giroconto' ? 'Giroconto di € ' . $euro($m['importo']) : Contabilita::nomeVoce($m['voce']),
            $m['nome_conto'] . ($m['tipo'] === 'giroconto' ? ' → ' . $m['nome_destinazione'] : ''), $m['id_ricevuta'] !== null ? $m['ricevuta_numero'] . '/' . $m['ricevuta_anno'] : '',
            $m['tipo'] === 'entrata' ? $euro($m['importo']) : '', $m['tipo'] === 'uscita' ? $euro($m['importo']) : ''], $r), ['gic' => 'prima-nota', 'totale' => ['', 'Totale', '', '', '', $euro($somma('entrata')), $euro($somma('uscita'))]]);
        echo '<section class="unito"><h2>Saldi dei conti al ' . date('d/m/Y') . '</h2>', Stampa::tabella(['Conto' => '', 'Saldo (€)' => 'num'], array_map(static fn(array $c): array => [$c['nome'], $euro($c['saldo'])],
            array_values(array_filter($conti, static fn(array $c): bool => $c['attivo'] || abs((float) $c['saldo']) >= 0.005))), ['totale' => ['Totale', $euro(array_sum(array_map('floatval', array_column($conti, 'saldo'))))]]), '</section>';
        break;

    case 'ricevute':
        $f = Ricevute::filtri($_GET);
        $r = array_reverse(Ricevute::elenco($f));
        $apri((Permessi::isContabile() ? 'Registro delle ricevute ' : 'Le mie ricevute ') . $f['anno'], [$f['tipo'] !== '' ? mb_strtolower(Ricevute::TIPI[$f['tipo']], 'UTF-8') : '', $f['stato'], $cercato($f['testo'])], count($r), 'ricevuta', 'ricevute', 'ricevute', $f, true);
        echo Stampa::tabella(['N.' => 'stretta', 'Data' => 'stretta', 'Tipo' => '', 'Ricevuta da' => '', 'Codice fiscale' => 'cf', 'Causale' => 'larga', 'Importo (€)' => 'num'], array_map(static fn(array $x): array => [
            $x['numero'] . '/' . $x['anno'], $data($x['data']), Ricevute::TIPI[$x['tipo']], $x['intestatario'], $x['codice_fiscale'], $x['causale'] . ($x['annullata'] ? ' — ANNULLATA' : ''), $euro($x['importo']),
            'classe' => $x['annullata'] ? 'annullata' : ''], $r), ['gic' => 'ricevute', 'totale' => ['', '', '', 'Totale delle valide', '', '', $euro(array_sum(array_map(static fn(array $x): float => $x['annullata'] ? 0.0 : (float) $x['importo'], $r)))]]);
        break;

    case 'quote':
        Permessi::esigiContabile();
        $anno = (int) $g('anno') ?: (int) date('Y');
        $r = Quote::elenco($anno);
        $pagato = static fn(array $s): float => array_sum(array_map('floatval', array_column($s['ricevute'], 'importo')));
        $conta = array_count_values(array_column($r, 'stato'));
        $apri("Quote associative $anno", [($conta['pagata'] ?? 0) . ' pagate', ($conta['da_pagare'] ?? 0) . ' da pagare'], count($r), 'socio', 'soci', 'quote', ['anno' => $anno]);
        echo Stampa::tabella(['Socio' => '', 'Categoria' => '', 'Quota (€)' => 'num', 'Pagato (€)' => 'num', 'Situazione' => '', 'Ricevuta' => 'stretta'], array_map(static fn(array $s): array => [
            $s['label_socio'], $s['tipologia'], $s['quota'] !== null ? $euro($s['quota']) : '', $s['ricevute'] !== [] ? $euro($pagato($s)) : '', Quote::STATI[$s['stato']],
            implode(', ', array_map(static fn(array $x): string => $x['numero'] . '/' . $x['anno'], $s['ricevute']))], $r), ['gic' => 'quote', 'totale' => ['Totale incassato', '', '', $euro(array_sum(array_map($pagato, $r))), '', '']]);
        break;

    case 'rimborsi':
        if (!Rimborsi::accessibile()) {
            throw new AuthEccezione('Per le note spese la tua utenza dev\'essere collegata a un socio.');
        }
        $f = Rimborsi::filtri($_GET);
        $r = Rimborsi::elenco($f);
        $apri('Note spese', [$f['anno'] > 0 ? "anno {$f['anno']}" : '', $f['stato'] !== '' ? mb_strtolower(Rimborsi::STATI[$f['stato']], 'UTF-8') : '', $f['socio'] > 0 && $r !== [] ? $r[0]['nome_socio'] : ''], count($r), 'nota', 'note', 'rimborsi', $f);
        echo Stampa::tabella(['Data' => 'stretta', 'Socio' => '', 'Descrizione' => 'larga', 'Stato' => 'stretta', 'Totale (€)' => 'num'], array_map(static fn(array $x): array => [$data($x['data']), $x['nome_socio'], $x['descrizione'], Rimborsi::STATI[$x['stato']], $euro($x['totale'])], $r),
            ['totale' => ['', 'Totale', '', '', $euro(array_sum(array_map('floatval', array_column($r, 'totale'))))]]);
        break;

    case 'carico-scarico':
        $f = ['testo' => $g('testo'), 'tipo' => $g('tipo'), 'motivo' => $g('motivo'), 'anno' => $g('anno')];
        $r = array_reverse(Magazzino::movimenti($f));
        $apri('Carico e scarico del magazzino', [$f['anno'] !== '' ? "anno {$f['anno']}" : '', $f['tipo'], Magazzino::MOTIVI[$f['motivo']] ?? '', $cercato($f['testo'])], count($r), 'movimento', 'movimenti', 'carico-scarico', $f);
        echo Stampa::tabella(['Data' => 'stretta', 'Articolo' => '', 'Carico' => 'num', 'Scarico' => 'num', 'Motivo e nota' => ''], array_map(static fn(array $m): array => [$data($m['data']), $m['label_articolo'] ?? $m['codice_articolo'],
            $m['carico_scarico'] === 'Carico' ? (int) $m['pezzi'] : '', $m['carico_scarico'] === 'Scarico' ? (int) $m['pezzi'] : '',
            implode(' — ', array_filter([$m['carico_scarico'] === 'Scarico' ? (Magazzino::MOTIVI[$m['motivo_scarico']] ?? 'non indicato') : '', $m['nota_scarico']]))], $r));
        break;

    case 'corsi':
        $anno = ctype_digit($g('anno')) ? $g('anno') : '';
        $stato = isset(Scuola::STATI[$g('stato')]) ? $g('stato') : '';
        $r = Scuola::corsi($anno, $stato);
        $apri('Corsi della scuola', [$anno !== '' ? "anno $anno" : '', $stato !== '' ? mb_strtolower(Scuola::STATI[$stato], 'UTF-8') : ''], count($r), 'corso', 'corsi', 'corsi', ['anno' => $anno, 'stato' => $stato]);
        echo Stampa::tabella(['Corso' => 'larga', 'Dal' => 'stretta', 'Al' => 'stretta', 'Direttore' => '', 'Iscritti' => 'num', 'Lezioni' => 'num', 'Stato' => 'stretta'], array_map(static fn(array $c): array => [
            $c['titolo'] . "\n" . implode(' · ', array_filter([$c['livello'], $c['ente'] !== null ? 'con ' . $c['ente'] : null, $c['luogo']])), $data($c['data_inizio']), $data($c['data_fine']), $c['direttore'],
            (int) $c['n_iscritti'] . ($c['posti'] !== null ? '/' . (int) $c['posti'] : ''), (int) $c['n_lezioni'], Scuola::STATI[$c['stato']]], $r));
        break;

    case 'istruttori':
        $r = Scuola::qualifiche();
        $apri('Istruttori e qualifiche', [], count($r), 'qualifica', 'qualifiche', 'istruttori');
        echo Stampa::tabella(['Socio' => '', 'Qualifica' => '', 'Ente' => '', 'Conseguita' => 'stretta', 'Scadenza' => 'stretta', 'Stato' => 'stretta'], array_map(static fn(array $q): array => [$q['label_socio'], $q['titolo'], $q['ente'],
            $data($q['conseguita']), $data($q['scadenza']), ['scaduta' => 'scaduta', 'in-scadenza' => 'in scadenza', 'valida' => 'valida'][$q['stato']]], $r));
        break;

    case 'allievi':
        if (!Scuola::haRuolo()) {
            throw new AuthEccezione('Gli allievi li vedono gli amministratori e chi segue i corsi.');
        }
        $r = Scuola::allievi($g('q'));
        $apri('Allievi', [$cercato($g('q'))], count($r), 'allievo', 'allievi', 'allievi', ['q' => $g('q')]);
        echo Stampa::tabella(['Allievo' => '', 'Nato il' => 'stretta', 'Telefono' => 'stretta', 'Email' => '', 'Corsi' => ''], array_map(static fn(array $a): array => [$a['cognome'] . ' ' . $a['nome'], $data($a['data_nascita']), $a['telefono'], $a['email'], $a['corsi']], $r));
        break;

    case 'archivio':
        $f = ['cartella' => ctype_digit($g('cartella')) ? (int) $g('cartella') : 0, 'anno' => ctype_digit($g('anno')) ? $g('anno') : '', 'testo' => $g('testo'), 'rif' => isset(Archivio::RIFERIMENTI[$g('rif')]) ? $g('rif') : ''];
        $r = Archivio::elenco($f);
        $apri('Indice dell\'archivio', [$f['cartella'] > 0 && $r !== [] ? $r[0]['cartella'] : '', $f['anno'] !== '' ? "anno {$f['anno']}" : '', $cercato($f['testo'])], count($r), 'documento', 'documenti', 'archivio', $f);
        echo Stampa::tabella(['Cartella' => '', 'Anno' => 'stretta', 'Documento' => 'larga', 'Data' => 'stretta', 'Collegato a' => ''], array_map(static fn(array $d): array => [$d['cartella'], $d['anno'], $d['titolo'], $data($d['data_documento']),
            $d['rif_tipo'] !== null ? (string) Archivio::nomeRiferimento($d['rif_tipo'], $d['rif_id']) : ''], $r));
        break;

    case 'magazzinieri':
        $f = ['testo' => $g('testo'), 'stato' => isset(Magazzinieri::STATI[$g('stato')]) ? $g('stato') : 'attivi'];
        $r = Magazzinieri::elenco($f);
        $apri('Magazzinieri', [$f['stato'] === 'attivi' ? 'attivi' : '', $cercato($f['testo'])], count($r), 'magazziniere', 'magazzinieri', 'magazzinieri', $f);
        echo Stampa::tabella(['Magazziniere' => '', 'Stato' => 'stretta'], array_map(static fn(array $m): array => [$m['label_magazziniere'], $m['attivo'] ? 'attivo' : 'non attivo'], $r));
        break;

    default:
        http_response_code(404);
        echo 'Elenco non trovato.';
        return;
}
Stampa::chiudi();
