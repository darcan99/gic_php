<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-csv.php
 *  Descrizione ..: CSV della pianificazione con i filtri dell'elenco e le
 *                  colonne dell'originale.
 *  Versione .....: 0.9.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$righe = [];
foreach (Pianificazione::elenco(Pianificazione::filtri($_GET)) as $v) {
    $righe[] = [
        Csv::data($v['data_inizio']), Csv::data($v['data_fine']), Pianificazione::STATI[$v['stato']], $v['tipo'], $v['topos'], $v['descrizione'],
        $v['organizzatore'], $v['nomi_partecipanti'], $v['priorita'] !== null ? Pianificazione::PRIORITA[$v['priorita']] : '', $v['label_progetto'],
        $v['numero_catasto'], $v['coordinate'] !== null ? $v['coordinate'] . ' (' . ($v['tipo_coordinate'] ?? '') . ')' : '',
        $v['perche_interessante'], $v['note'], $v['materiale_extra'], $v['segnalata_da'], Csv::data($v['data_compilazione']),
    ];
}
Csv::invia('pianificazione', ['Data inizio', 'Data fine', 'Stato', 'Tipo', 'Luogo', 'Descrizione', 'Organizzatore', 'Partecipanti previsti', 'Priorità',
                              'Progetto', 'N. catasto', 'Coordinate', 'Perché è interessante', 'Note', 'Materiale non a magazzino', 'Segnalata da', 'Inserita il'], $righe);
