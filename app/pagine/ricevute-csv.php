<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/ricevute-csv.php
 *  Descrizione ..: Il registro delle ricevute filtrato, in CSV.
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$righe = [];
foreach (Ricevute::elenco(Ricevute::filtri($_GET)) as $r) {
    $righe[] = [$r['numero'] . '/' . $r['anno'], Csv::data($r['data']), Ricevute::TIPI[$r['tipo']], $r['intestatario'], $r['codice_fiscale'] ?? '',
        $r['causale'], Contabilita::euro($r['importo']), Contabilita::METODI[$r['metodo']], Ricevute::BOLLO[$r['bollo']],
        $r['annullata'] ? 'Annullata' : 'Valida', $r['motivo_annullamento'] ?? ''];
}
Csv::invia('ricevute', ['Numero', 'Data', 'Tipo', 'Ricevuta da', 'Codice fiscale', 'Causale', 'Importo', 'Mezzo di pagamento', 'Bollo', 'Stato', 'Motivo annullamento'], $righe);
