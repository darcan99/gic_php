<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/corsi.php
 *  Descrizione ..: I corsi della scuola di speleologia, per anno e stato.
 *                  Li vedono tutti i soci; il corso nuovo lo crea l'admin.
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

$anno = isset($_GET['anno']) && ctype_digit((string) $_GET['anno']) ? (string) $_GET['anno'] : '';
$stato = isset(Scuola::STATI[$_GET['stato'] ?? '']) ? (string) $_GET['stato'] : '';
$corsi = Scuola::corsi($anno, $stato);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$colore = ['preparazione' => 'text-bg-light border', 'iscrizioni' => 'text-bg-success', 'in-corso' => 'text-bg-primary', 'concluso' => 'text-bg-secondary', 'annullato' => 'text-bg-danger'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Corsi della scuola</h1>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="index.php?p=istruttori"><i class="bi bi-person-check" aria-hidden="true"></i> Istruttori</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'corsi', 'anno' => $anno, 'stato' => $stato], 'Stampa', 'btn btn-outline-secondary') ?>
    <?php if (Permessi::isAdmin()): ?>
    <a class="btn btn-primary" href="index.php?p=corso-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuovo corso</a>
    <?php endif; ?>
  </div>
</div>

<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="corsi">
  <div class="col-6 col-md-2"><label class="form-label small" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><option value="">Tutti</option>
      <?php foreach (Scuola::anni() as $a): ?><option<?= (string) $a === $anno ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-3"><label class="form-label small" for="stato">Stato</label>
    <select class="form-select" id="stato" name="stato"><option value="">Tutti</option>
      <?php foreach (Scuola::STATI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $stato ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
</form>

<?php if ($corsi === []): ?>
<div class="alert alert-light border" data-gic="nessun-corso">Nessun corso<?= $anno !== '' || $stato !== '' ? ' con questi filtri' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead><tr><th>Corso</th><th>Date</th><th>Direttore</th><th class="text-center">Iscritti</th><th class="text-center">Lezioni</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($corsi as $c): ?>
    <tr data-corso="<?= $e($c['id_corso']) ?>">
      <td><a href="index.php?p=corso&amp;id=<?= $e($c['id_corso']) ?>"><?= $e($c['titolo']) ?></a>
        <div class="small text-body-secondary"><?= $e(implode(' · ', array_filter([$c['livello'], $c['ente'] !== null ? 'con ' . $c['ente'] : null, $c['luogo']]))) ?></div></td>
      <td class="small text-nowrap"><?= $e(Csv::data($c['data_inizio'])) ?><?= $c['data_fine'] !== null ? ' – ' . $e(Csv::data($c['data_fine'])) : '' ?></td>
      <td class="small"><?= $e($c['direttore']) ?: '—' ?></td>
      <td class="text-center"><?= (int) $c['n_iscritti'] ?><?= $c['posti'] !== null ? '<span class="text-body-secondary">/' . (int) $c['posti'] . '</span>' : '' ?></td>
      <td class="text-center"><?= (int) $c['n_lezioni'] ?></td>
      <td><span class="badge <?= $colore[$c['stato']] ?>"><?= $e(Scuola::STATI[$c['stato']]) ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
