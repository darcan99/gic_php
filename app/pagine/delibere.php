<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/delibere.php
 *  Descrizione ..: Registro delle delibere dei verbali chiusi, per libro e
 *                  anno. Tutti leggono.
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
$f = Riunioni::filtri($_GET);
$delibere = Riunioni::delibere($f);
$organi = Organi::organi();
?>
<nav class="small mb-2"><a href="index.php?p=riunioni">Assemblee e riunioni</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Registro delle delibere</h1>
  <?= Stampa::pulsante('delibere-stampa', ['libro' => $f['libro'], 'anno' => $f['anno']], 'Stampa il registro') ?>
</div>
<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="delibere">
  <div class="col-sm-5 col-md-4"><label class="form-label small" for="libro">Libro</label>
    <select class="form-select" id="libro" name="libro"><option value="">Tutti</option><option value="A"<?= $f['libro'] === 'A' ? ' selected' : '' ?>>Assemblee dei soci</option>
      <?php foreach ($organi as $o): ?><option value="O<?= (int) $o['id_organo'] ?>"<?= $f['libro'] === 'O' . $o['id_organo'] ? ' selected' : '' ?>><?= $e($o['nome']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-3 col-md-2"><label class="form-label small" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><option value="0">Tutti</option><?php foreach (Riunioni::anni() as $a): ?><option<?= $a === $f['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
</form>
<?php if ($delibere === []): ?>
<div class="alert alert-light border text-center" data-gic="vuoto">Nessuna delibera nei verbali chiusi.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm align-middle" data-gic="delibere">
  <thead><tr><th>N.</th><th>Libro</th><th>Riunione</th><th>Punto e delibera</th><th>Voti</th><th>Esito</th></tr></thead>
  <tbody>
  <?php foreach ($delibere as $d): ?>
    <tr>
      <td class="text-nowrap fw-semibold"><?= (int) $d['numero'] ?>/<?= (int) $d['anno'] ?></td>
      <td class="small"><?= $e($d['libro'] === 'A' ? 'Assemblee' : $d['nome_organo']) ?></td>
      <td class="small text-nowrap"><a href="index.php?p=riunione&amp;id=<?= $e(rawurlencode($d['id_riunione'])) ?>"><?= Viste::data(substr($d['prima_convocazione'], 0, 10)) ?></a><br>verbale n. <?= (int) $d['numero_verbale'] ?></td>
      <td><div class="small text-body-secondary"><?= $e($d['punto']) ?></div><?= nl2br($e($d['testo'])) ?></td>
      <td class="small text-nowrap"><?= $d['favorevoli'] !== null || $d['contrari'] !== null ? (int) $d['favorevoli'] . ' sì · ' . (int) $d['contrari'] . ' no · ' . (int) $d['astenuti'] . ' ast.' : '' ?></td>
      <td><span class="badge <?= $d['esito'] === 'approvata' ? 'text-bg-success' : 'text-bg-danger' ?>"><?= $d['esito'] === 'approvata' ? 'Approvata' : 'Respinta' ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
