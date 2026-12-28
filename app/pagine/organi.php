<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/organi.php
 *  Descrizione ..: Organi sociali: chi è in carica oggi (il direttivo per
 *                  primo) e lo storico delle cariche. Tutti leggono; gli
 *                  admin inseriscono, chiudono e correggono le cariche.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Si vede chi gestisce la contabilità.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;


$e = [Viste::class, 'esc'];
$admin = Permessi::isAdmin();
$organo = max(0, (int) ($_GET['organo'] ?? 0));
$inCarica = Organi::inCarica();
$storico = Organi::storico($organo);
$organi = Organi::organi();
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Organi sociali</h1>
  <div class="d-flex flex-wrap gap-2">
    <?= Stampa::pulsante('organi-stampa', [], 'Stampa gli organi') ?>
  <?php if ($admin): ?>
    <a class="btn btn-primary btn-sm" href="index.php?p=carica-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova carica</a>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=organi-configura"><i class="bi bi-sliders" aria-hidden="true"></i> Organi, ruoli e regole</a>
  <?php endif; ?>
  </div>
</div>

<h2 class="h5">In carica oggi</h2>
<?php if ($inCarica === []): ?>
<div class="alert alert-light border" data-gic="nessuno">Nessuna carica registrata.<?= $admin ? ' Inseriscile con «Nuova carica» o dal verbale dell\'assemblea che le ha elette.' : '' ?></div>
<?php else: ?>
<div class="row g-3 mb-4" data-gic="in-carica">
  <?php foreach ($inCarica as $nomeOrgano => $cariche): ?>
  <div class="col-md-6 col-xl-4">
    <div class="card h-100">
      <div class="card-header fw-semibold gic-titolo-organo"><?= $e($nomeOrgano) ?></div>
      <ul class="list-group list-group-flush">
        <?php foreach ($cariche as $c): ?>
        <li class="list-group-item d-flex justify-content-between gap-2">
          <span><span class="text-body-secondary small d-block"><?= $e($c['ruolo']) ?><?= $c['contabilita'] ? ' · gestisce la contabilità' : '' ?></span><?= $e($c['nome_socio']) ?></span>
          <span class="small text-body-secondary text-end">dal <?= Viste::data($c['dal']) ?><?= $c['al'] ? '<br>al ' . Viste::data($c['al']) : '' ?>
            <?php if ($admin): ?><br><a href="index.php?p=carica-modulo&amp;id=<?= $e(rawurlencode($c['id_carica'])) ?>">modifica</a><?php endif; ?></span>
        </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<h2 class="h5">Storico delle cariche</h2>
<form method="get" action="index.php" class="row g-2 align-items-end mb-2">
  <input type="hidden" name="p" value="organi">
  <div class="col-sm-5 col-md-4"><label class="form-label small" for="organo">Organo</label>
    <select class="form-select" id="organo" name="organo"><option value="0">Tutti</option>
      <?php foreach ($organi as $o): ?><option value="<?= (int) $o['id_organo'] ?>"<?= (int) $o['id_organo'] === $organo ? ' selected' : '' ?>><?= $e($o['nome']) ?></option><?php endforeach; ?></select></div>
  <div class="col-sm-3 col-md-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
  <?php if ($storico !== []): ?><div class="col-sm-auto"><?= Stampa::pulsante('organi-stampa', ['cosa' => 'storico', 'organo' => $organo], 'Stampa lo storico', 'btn btn-outline-secondary') ?></div><?php endif; ?>
</form>
<?php if ($storico === []): ?>
<p class="text-body-secondary small">Nessuna carica.</p>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm align-middle" data-gic="storico">
  <thead><tr><th>Organo</th><th>Ruolo</th><th>Socio</th><th>Dal</th><th>Al</th><th>Eletto in</th><?= $admin ? '<th></th>' : '' ?></tr></thead>
  <tbody>
  <?php foreach ($storico as $c): ?>
    <tr<?= $c['al'] === null || $c['al'] >= date('Y-m-d') ? ' class="fw-semibold"' : '' ?>>
      <td><?= $e($c['organo']) ?></td><td><?= $e($c['ruolo']) ?></td>
      <td><?= $c['id_socio'] !== null && Soci::puoAprire((int) $c['id_socio']) ? '<a href="index.php?p=socio&amp;id=' . (int) $c['id_socio'] . '">' . $e($c['nome_socio']) . '</a>' : $e($c['nome_socio']) ?></td>
      <td class="text-nowrap"><?= Viste::data($c['dal']) ?></td><td class="text-nowrap"><?= $c['al'] ? Viste::data($c['al']) : '<span class="badge text-bg-success">in carica</span>' ?></td>
      <td class="small"><?= $c['id_riunione'] ? '<a href="index.php?p=riunione&amp;id=' . $e(rawurlencode($c['id_riunione'])) . '">riunione</a>' : '' ?><?= $c['note'] ? ' ' . $e($c['note']) : '' ?></td>
      <?= $admin ? '<td class="text-end"><a class="btn btn-sm btn-link" href="index.php?p=carica-modulo&amp;id=' . $e(rawurlencode($c['id_carica'])) . '" title="Modifica"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></a></td>' : '' ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
