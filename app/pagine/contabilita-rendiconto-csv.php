<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-rendiconto-csv.php
 *  Descrizione ..: Il Modello D in CSV, una riga per voce, totale o avanzo.
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$anno = Contabilita::filtri($_GET)['anno'];
$r = Contabilita::righeModelloD(Contabilita::modelloD($anno));
$righe = [];
foreach (['uscite' => 'Uscite', 'entrate' => 'Entrate', 'usciteI' => 'Uscite', 'entrateI' => 'Entrate', 'finale' => 'Riepilogo'] as $parte => $lato) {
    $sezione = '';
    foreach ($r[$parte] as $x) {
        if ($x[0] === 'sez') {
            $sezione = $x[1];
            continue;
        }
        $righe[] = [$lato, $sezione, $x[3] ?? '', $x[1], Contabilita::euro($x[2][0]), Contabilita::euro($x[2][1])];
    }
}
Csv::invia('rendiconto_cassa_' . $anno, ['Lato', 'Sezione', 'Codice voce', 'Voce', (string) $anno, (string) ($anno - 1)], $righe);
