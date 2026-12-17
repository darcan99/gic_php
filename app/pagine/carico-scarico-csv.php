<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/carico-scarico-csv.php
 *  Descrizione ..: I movimenti di magazzino in CSV, con i filtri della
 *                  pagina. «Pezzi» con il segno (scarichi negativi), come
 *                  nell'originale, così la colonna si somma in giacenza.
 *  Versione .....: 0.17.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Motivo e nota dello scarico; filtri per motivo e anno.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [
    'testo' => is_string($_GET['testo'] ?? null) ? $_GET['testo'] : '',
    'tipo'  => is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : '',
    'motivo' => is_string($_GET['motivo'] ?? null) ? $_GET['motivo'] : '',
    'anno'  => is_string($_GET['anno'] ?? null) ? $_GET['anno'] : '',
];
$righe = [];
foreach (Magazzino::movimenti($filtri) as $m) {
    $righe[] = [Csv::data($m['data']), $m['carico_scarico'], $m['label_articolo'] ?? $m['codice_articolo'],
                ($m['carico_scarico'] === 'Carico' ? 1 : -1) * (int) $m['pezzi'],
                $m['carico_scarico'] === 'Scarico' ? (Magazzino::MOTIVI[$m['motivo_scarico']] ?? 'non indicato') : '', $m['nota_scarico']];
}
Csv::invia('carico_scarico', ['Data', 'Tipo', 'Articolo', 'Pezzi', 'Motivo', 'Nota'], $righe);
