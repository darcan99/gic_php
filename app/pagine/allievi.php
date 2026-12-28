<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/allievi.php
 *  Descrizione ..: Gli allievi esterni della scuola (chi non è socio), con
 *                  i corsi frequentati. Admin e direttori li vedono tutti,
 *                  gli istruttori solo quelli dei loro corsi (R-SCU-2).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$testo = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
$allievi = Scuola::allievi($testo);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Allievi</h1>
  <div class="d-flex flex-wrap gap-2">
  <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'allievi', 'q' => $testo], 'Stampa', 'btn btn-outline-secondary') ?>
  <?php if (Permessi::isAdmin() || Scuola::eDirettore()): ?><a class="btn btn-primary" href="index.php?p=allievo-modulo"><i class="bi bi-person-plus" aria-hidden="true"></i> Nuovo allievo</a><?php endif; ?>
  </div>
</div>
<p class="small text-body-secondary">Chi segue un corso senza essere socio. I soci si iscrivono ai corsi direttamente dalla scheda del corso.</p>
<form method="get" action="index.php" class="d-flex gap-2 mb-3" style="max-width: 32rem" role="search">
  <input type="hidden" name="p" value="allievi">
  <input class="form-control" type="search" name="q" value="<?= $e($testo) ?>" placeholder="Nome, cognome, codice fiscale, email" aria-label="Cerca">
  <button class="btn btn-secondary" type="submit">Cerca</button>
</form>
<?php if ($allievi === []): ?>
<div class="alert alert-light border" data-gic="nessun-allievo">Nessun allievo<?= $testo !== '' ? ' trovato' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Allievo</th><th>Nato il</th><th>Contatti</th><th>Corsi</th></tr></thead>
  <tbody>
  <?php foreach ($allievi as $a): ?>
    <tr data-allievo="<?= $e($a['id_allievo']) ?>">
      <td><a href="index.php?p=allievo&amp;id=<?= $e($a['id_allievo']) ?>"><?= $e($a['cognome'] . ' ' . $a['nome']) ?></a>
        <?= $a['id_socio'] !== null ? ' <span class="badge text-bg-success" data-gic="diventato-socio">ora socio ' . $e($a['codice_socio']) . '</span>' : '' ?></td>
      <td class="small"><?= $e(Csv::data($a['data_nascita'])) ?></td>
      <td class="small"><?= $e(implode(' · ', array_filter([$a['telefono'], $a['email']]))) ?></td>
      <td class="small"><?= $e($a['corsi']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody></table></div>
<?php endif; ?>
