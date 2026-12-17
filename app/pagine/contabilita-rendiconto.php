<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-rendiconto.php
 *  Descrizione ..: Rendiconto per cassa (Modello D) di un anno, con la
 *                  colonna dell'anno prima. Da qui stampa e CSV.
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$annoScelto = Contabilita::filtri($_GET)['anno'];
$md = Contabilita::modelloD($annoScelto);
$collegamenti = true;
?>
<nav class="small mb-2"><a href="index.php?p=contabilita&amp;anno=<?= $annoScelto ?>">Contabilità</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-3">
  <h1 class="h3 mb-0">Rendiconto per cassa <?= $annoScelto ?> <span class="text-body-secondary fs-6">Modello D</span></h1>
  <form method="get" action="index.php" class="d-flex gap-2 align-items-end">
    <input type="hidden" name="p" value="contabilita-rendiconto">
    <select class="form-select form-select-sm" name="anno" aria-label="Anno"><?php foreach (Contabilita::anni() as $a): ?><option<?= $a === $annoScelto ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select>
    <button class="btn btn-sm btn-secondary" type="submit">Mostra</button>
    <a class="btn btn-sm btn-outline-secondary text-nowrap" href="index.php?p=contabilita-rendiconto-stampa&amp;anno=<?= $annoScelto ?>" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Stampa</a>
    <a class="btn btn-sm btn-outline-secondary text-nowrap" href="index.php?p=contabilita-rendiconto-csv&amp;anno=<?= $annoScelto ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a>
  </form>
</div>
<?php require GIC_ROOT . '/app/view/modello-d.php'; ?>
