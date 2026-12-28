<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rimborsi.php
 *  Descrizione ..: Note spese: il socio vede le sue, l'admin tutte, con
 *                  quanto si deve a ogni socio.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Pulsanti di gestione anche al tesoriere (R-TES-1).
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = [Viste::class, 'esc'];
if (!Rimborsi::accessibile()) {
    echo '<h1 class="h3">Rimborsi spese</h1><div class="alert alert-info">Per presentare una nota spese la tua utenza dev\'essere collegata a un socio: chiedilo a un amministratore.</div>';
    return;
}
$contabile = Permessi::isContabile();
$f = Rimborsi::filtri($_GET);
$note = Rimborsi::elenco($f);
$badge = ['presentata' => 'text-bg-warning', 'approvata' => 'text-bg-primary', 'respinta' => 'text-bg-danger', 'rimborsata' => 'text-bg-success'];
$debiti = $contabile ? Rimborsi::debitiPerSocio() : [];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Rimborsi spese</h1>
  <div class="d-flex flex-wrap gap-2">
  <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'rimborsi'] + $f) ?>
  <a class="btn btn-primary btn-sm" href="index.php?p=rimborso-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova nota spese</a>
  </div>
</div>
<p class="text-secondary small"><?= $contabile
    ? 'Le note inserite dai soci vanno approvate; quelle che inserisci tu sono già approvate. Il rimborso registra le uscite nella prima nota e carica in magazzino il materiale acquistato.'
    : 'Inserisci le spese che hai anticipato per l\'associazione, con gli scontrini. Il tesoriere o un amministratore le approva e poi ti rimborsa.' ?></p>

<?php if ($debiti !== []): ?>
<div class="card card-body mb-3" data-gic="debiti">
  <h2 class="h6">Quanto si deve ai soci</h2>
  <table class="table table-sm mb-0"><thead><tr><th>Socio</th><th class="text-end">Da rimborsare</th><th class="text-end">Da approvare</th></tr></thead><tbody>
  <?php foreach ($debiti as $d): ?>
    <tr><td><a href="index.php?p=rimborsi&amp;socio=<?= (int) $d['id_socio'] ?>"><?= $e($d['nome_socio']) ?></a></td>
      <td class="text-end fw-semibold">€ <?= Contabilita::euro($d['da_rimborsare']) ?></td><td class="text-end text-body-secondary">€ <?= Contabilita::euro($d['da_approvare']) ?></td></tr>
  <?php endforeach; ?>
  </tbody></table>
</div>
<?php endif; ?>

<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="rimborsi">
  <?php if ($contabile): ?><input type="hidden" name="socio" value="<?= $f['socio'] ?>"><?php endif; ?>
  <div class="col-md-3"><label class="form-label small" for="stato">Stato</label>
    <select class="form-select" id="stato" name="stato"><option value="">Tutti</option>
      <?php foreach (Rimborsi::STATI as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['stato'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="anno">Anno</label>
    <input class="form-control" id="anno" name="anno" type="number" min="1900" max="2999" value="<?= $f['anno'] ?: '' ?>" placeholder="Tutti"></div>
  <div class="col-md-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
  <?php if ($f['socio'] > 0): ?><div class="col-md-3"><a class="btn btn-link" href="index.php?p=rimborsi">Tutti i soci</a></div><?php endif; ?>
</form>

<?php if ($note === []): ?>
<div class="alert alert-light border text-center" data-gic="vuoto">Nessuna nota spese.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover table-sm align-middle" data-gic="note">
  <thead><tr><th>Data</th><?= $contabile ? '<th>Socio</th>' : '' ?><th>Descrizione</th><th>Stato</th><th class="text-end">Spese</th><th class="text-end">Totale</th></tr></thead>
  <tbody>
  <?php foreach ($note as $n): ?>
    <tr data-nota="<?= $e($n['id_nota']) ?>">
      <td class="text-nowrap"><a class="fw-semibold text-decoration-none" href="index.php?p=rimborso&amp;id=<?= $e(rawurlencode($n['id_nota'])) ?>"><?= Viste::data($n['data']) ?></a></td>
      <?= $contabile ? '<td>' . $e($n['nome_socio']) . '</td>' : '' ?>
      <td><?= Viste::tronca($n['descrizione'], 50) ?></td>
      <td><span class="badge <?= $badge[$n['stato']] ?>"><?= Rimborsi::STATI[$n['stato']] ?></span></td>
      <td class="text-end"><?= (int) $n['n_spese'] ?></td>
      <td class="text-end text-nowrap">€ <?= Contabilita::euro($n['totale']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
