<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/ricevute.php
 *  Descrizione ..: Registro delle ricevute di un anno, in ordine di numero,
 *                  annullate comprese (il numero resta).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.16.0 2026-12-17  D.Candela  I soci vedono le proprie ricevute, senza esportazione né emissione.
 *  0.24.0 2026-12-23  D.Candela  Pulsanti di gestione anche al tesoriere (R-TES-1).
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Ricevute::filtri($_GET);
$ricevute = Ricevute::elenco($f);
$e = [Viste::class, 'esc'];
$contabile = Permessi::isContabile();
$qf = http_build_query(array_filter($f, static fn($v): bool => $v !== ''));
$totale = array_sum(array_map(static fn($r): float => $r['annullata'] ? 0.0 : (float) $r['importo'], $ricevute));
?>
<nav class="small mb-2"><a href="index.php?p=contabilita&amp;anno=<?= $f['anno'] ?>">Contabilità</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0"><?= $contabile ? 'Ricevute' : 'Le mie ricevute' ?> <?= $f['anno'] ?></h1>
  <?php if ($contabile): ?>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=ricevute-csv&amp;<?= $e($qf) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'ricevute'] + $f) ?>
    <a class="btn btn-primary btn-sm" href="index.php?p=ricevuta-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova ricevuta</a>
  </div>
  <?php endif; ?>
</div>
<?php if (!$contabile): ?><p class="small text-body-secondary">Le ricevute intestate a te: si aprono e si ristampano.</p><?php endif; ?>
<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="ricevute">
  <div class="col-md-2"><label class="form-label small" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><?php foreach (Contabilita::anni() as $a): ?><option<?= $a === $f['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></div>
  <div class="col-md-4"><label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" id="testo" name="testo" value="<?= $e($f['testo']) ?>" placeholder="Nome, codice fiscale, causale, numero…"></div>
  <div class="col-md-2"><label class="form-label small" for="tipo">Tipo</label>
    <select class="form-select" id="tipo" name="tipo"><option value="">Tutti</option>
      <?php foreach (Ricevute::TIPI as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['tipo'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="stato">Stato</label>
    <select class="form-select" id="stato" name="stato"><option value="">Tutte</option>
      <option value="valide"<?= $f['stato'] === 'valide' ? ' selected' : '' ?>>Valide</option><option value="annullate"<?= $f['stato'] === 'annullate' ? ' selected' : '' ?>>Annullate</option></select></div>
  <div class="col-md-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
</form>
<?php if ($ricevute === []): ?>
<div class="alert alert-light border text-center" data-gic="vuoto">Nessuna ricevuta con questi filtri.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover table-sm align-middle" data-gic="ricevute">
  <thead><tr><th>N.</th><th>Data</th><th>Tipo</th><th>Ricevuta da</th><th>Causale</th><th class="text-end">Importo</th><th>Bollo</th></tr></thead>
  <tbody>
  <?php foreach ($ricevute as $r): ?>
    <tr data-ricevuta="<?= (int) $r['numero'] ?>"<?= $r['annullata'] ? ' class="text-body-secondary text-decoration-line-through"' : '' ?>>
      <td class="fw-semibold"><a class="text-decoration-none" href="index.php?p=ricevuta&amp;id=<?= $e(rawurlencode($r['id_ricevuta'])) ?>"><?= (int) $r['numero'] ?>/<?= (int) $r['anno'] ?></a>
        <?php if ($r['annullata']): ?><span class="badge text-bg-secondary">Annullata</span><?php endif; ?></td>
      <td><?= Viste::data($r['data']) ?></td>
      <td class="small"><?= Ricevute::TIPI[$r['tipo']] ?></td>
      <td><?= $e($r['intestatario']) ?></td>
      <td><?= Viste::tronca($r['causale'], 40) ?></td>
      <td class="text-end text-nowrap">€ <?= Contabilita::euro($r['importo']) ?></td>
      <td class="small"><?= Ricevute::BOLLO[$r['bollo']] ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr class="fw-semibold"><td colspan="5">Totale delle ricevute valide</td><td class="text-end text-nowrap" data-gic="totale">€ <?= Contabilita::euro($totale) ?></td><td></td></tr></tfoot>
</table>
</div>
<?php endif; ?>
