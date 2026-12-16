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
 *  Versione .....: 0.4.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [
    'testo' => is_string($_GET['testo'] ?? null) ? $_GET['testo'] : '',
    'tipo'  => is_string($_GET['tipo'] ?? null) ? $_GET['tipo'] : '',
];
$righe = [];
foreach (Magazzino::movimenti($filtri) as $m) {
    $righe[] = [Csv::data($m['data']), $m['carico_scarico'], $m['label_articolo'] ?? $m['codice_articolo'],
                ($m['carico_scarico'] === 'Carico' ? 1 : -1) * (int) $m['pezzi']];
}
Csv::invia('carico_scarico', ['Data', 'Tipo', 'Articolo', 'Pezzi'], $righe);
