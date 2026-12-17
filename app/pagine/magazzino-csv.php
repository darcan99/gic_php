<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/magazzino-csv.php
 *  Descrizione ..: L'inventario in CSV, con i filtri e l'ordine della pagina
 *                  e le colonne dell'originale.
 *  Versione .....: 0.17.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Colonne Vita (anni), Scadenza e Stato della scadenza.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$righe = [];
foreach (Magazzino::articoli(Magazzino::filtriDa($_GET)) as $a) {
    $righe[] = [$a['codice_articolo'], $a['label_articolo'], $a['marca'], $a['modello'],
                (int) $a['giacenza'], (int) $a['in_giro'], (int) $a['disponibilita'],
                $a['vita_anni'], $a['vita_anni'] !== null ? $a['anno_scadenza'] : null, ['scaduto' => 'scaduto', 'in-scadenza' => 'in scadenza'][$a['stato_scadenza'] ?? ''] ?? ''];
}
Csv::invia('magazzino', [...array_values(Magazzino::COLONNE), 'Vita (anni)', 'Anno di scadenza', 'Scadenza'], $righe);
