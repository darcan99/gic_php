<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/tesseramenti-stampa.php
 *  Descrizione ..: La lista dei tesseramenti per ente e anno, da stampare
 *                  o salvare in PDF (solo admin).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Modello comune delle stampe.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Tesseramenti::filtri($_GET);
$ente = array_values(array_filter(Tesseramenti::enti(), static fn($x) => (int) $x['id_ente'] === $f['ente']))[0] ?? null;
$lista = Tesseramenti::lista($f);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$titolo = 'Tesseramenti ' . ($ente['sigla'] ?? '') . ' ' . $f['anno'] . ($f['filtro'] !== 'tutti' ? ' — ' . strtolower(Tesseramenti::FILTRI[$f['filtro']]) : '');
Stampa::apri($titolo, ['largo' => true, 'sotto' => [(string) ($ente['nome'] ?? ''), count($lista) . (count($lista) === 1 ? ' socio' : ' soci')],
    'torna' => 'index.php?p=tesseramenti&ente=' . $f['ente'] . '&anno=' . $f['anno'], 'indietro' => 'Torna ai tesseramenti']);
$righe = [];
foreach ($lista as $r) {
    $tessera = trim(($r['numero_tessera'] ?? $r['tessera_prima']) . (($r['categoria'] ?? $r['categoria_prima']) !== null ? ' · ' . ($r['categoria'] ?? $r['categoria_prima']) : ''), ' ·');
    $righe[] = [$r['codice_socio'], $r['cognome'] . ' ' . $r['nome'],
        trim(Csv::data($r['data_di_nascita']) . ' ' . $r['luogo_nascita'] . ($r['provincia_nascita'] !== null ? ' (' . $r['provincia_nascita'] . ')' : '')),
        $r['codice_fiscale'], Soci::residenza($r), $tessera,
        $r['stato'] === 'rinnovati' ? (Csv::data($r['data_rinnovo']) ?: 'sì') : ['mai' => 'mai iscritto', 'altro' => 'fermo da più anni'][$r['stato']] ?? strtolower(Tesseramenti::FILTRI[$r['stato']])];
}
echo Stampa::tabella(['N.' => 'stretta', 'Cognome e nome' => '', 'Nascita' => '', 'Codice fiscale' => 'cf', 'Residenza' => '', 'Tessera' => '', 'Rinnovo' => ''], $righe, ['vuoto' => 'Nessun socio con questi filtri.']);
Stampa::chiudi();
