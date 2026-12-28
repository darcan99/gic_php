<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riunioni.php
 *  Descrizione ..: Assemblee e riunioni degli organi: le prossime in
 *                  evidenza, poi l'elenco con i filtri. Tutti leggono.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = [Viste::class, 'esc'];
$admin = Permessi::isAdmin();
$f = Riunioni::filtri($_GET);
$prossime = Riunioni::prossime();
$elenco = Riunioni::elenco($f);
$organi = Organi::organi();
$badge = ['convocata' => 'text-bg-primary', 'svolta' => 'text-bg-success', 'annullata' => 'text-bg-secondary'];
$quando = static fn(string $dt): string => Viste::data(substr($dt, 0, 10)) . ' ore ' . substr($dt, 11, 5);
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Assemblee e riunioni</h1>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($admin): ?><a class="btn btn-primary btn-sm" href="index.php?p=riunione-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova convocazione</a><?php endif; ?>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=delibere"><i class="bi bi-journal-check" aria-hidden="true"></i> Registro delle delibere</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'riunioni'] + $f) ?>
  </div>
</div>

<?php if ($prossime !== []): ?>
<h2 class="h5">Prossime</h2>
<div class="row g-3 mb-4" data-gic="prossime">
  <?php foreach ($prossime as $r): ?>
  <div class="col-md-6 col-xl-4"><a class="card h-100 text-decoration-none" href="index.php?p=riunione&amp;id=<?= $e(rawurlencode($r['id_riunione'])) ?>">
    <div class="card-body">
      <div class="small text-body-secondary"><?= $e(Riunioni::titolo($r)) ?></div>
      <div class="fs-5 fw-semibold"><?= $quando($r['prima_convocazione']) ?></div>
      <div class="small"><?= $e($r['luogo']) ?><?= $r['seconda_convocazione'] ? '<br>seconda convocazione ' . $quando($r['seconda_convocazione']) : '' ?></div>
    </div></a></div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="riunioni">
  <div class="col-sm-4 col-md-3"><label class="form-label small" for="libro">Quali</label>
    <select class="form-select" id="libro" name="libro"><option value="">Tutte</option><option value="A"<?= $f['libro'] === 'A' ? ' selected' : '' ?>>Assemblee dei soci</option>
      <?php foreach ($organi as $o): ?><option value="O<?= (int) $o['id_organo'] ?>"<?= $f['libro'] === 'O' . $o['id_organo'] ? ' selected' : '' ?>><?= $e($o['nome']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-3 col-md-2"><label class="form-label small" for="stato">Stato</label>
    <select class="form-select" id="stato" name="stato"><option value="">Tutti</option><?php foreach (Riunioni::STATI as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['stato'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-3 col-md-2"><label class="form-label small" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><option value="0">Tutti</option><?php foreach (Riunioni::anni() as $a): ?><option<?= $a === $f['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
  <?php if ($f['anno'] > 0 && $f['libro'] !== ''): ?>
  <div class="col-sm-auto"><a class="btn btn-outline-secondary" href="index.php?p=riunione-stampa&amp;libro=<?= $e($f['libro']) ?>&amp;anno=<?= $f['anno'] ?>" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Libro dei verbali <?= $f['anno'] ?></a></div>
  <?php endif; ?>
</form>
<?php if ($f['anno'] === 0 || $f['libro'] === ''): ?><p class="small text-body-secondary">Scegli un libro e un anno per stampare il libro dei verbali.</p><?php endif; ?>

<?php if ($elenco === []): ?>
<div class="alert alert-light border text-center" data-gic="vuoto">Nessuna riunione.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover table-sm align-middle" data-gic="riunioni">
  <thead><tr><th>Data</th><th>Riunione</th><th>Luogo</th><th>Stato</th><th>Verbale</th></tr></thead>
  <tbody>
  <?php foreach ($elenco as $r): ?>
    <tr data-riunione="<?= $e($r['id_riunione']) ?>">
      <td class="text-nowrap"><a class="fw-semibold text-decoration-none" href="index.php?p=riunione&amp;id=<?= $e(rawurlencode($r['id_riunione'])) ?>"><?= $quando($r['prima_convocazione']) ?></a></td>
      <td><?= $e(Riunioni::titolo($r)) ?></td><td class="small"><?= $e($r['luogo']) ?></td>
      <td><span class="badge <?= $badge[$r['stato']] ?>"><?= Riunioni::STATI[$r['stato']] ?></span></td>
      <td class="small"><?= $r['numero'] ? 'n. ' . (int) $r['numero'] . '/' . (int) $r['anno'] . ((int) $r['n_delibere'] ? ' · ' . (int) $r['n_delibere'] . ' delibere' : '') : '' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
