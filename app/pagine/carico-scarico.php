<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/carico-scarico.php
 *  Descrizione ..: Tutti i carichi e gli scarichi di magazzino, dal più
 *                  recente, con ricerca e filtro per tipo. Sola lettura per
 *                  tutti; registra, modifica ed elimina chi ha il permesso
 *                  «carico_scarico». Il CSV (carico-scarico-csv)
 *                  usa gli stessi filtri e le colonne dell'originale.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Motivo degli scarichi: colonna, filtro e riepilogo per anno.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [
    'testo' => is_string($_GET['testo'] ?? null) ? trim($_GET['testo']) : '',
    'tipo'  => in_array($_GET['tipo'] ?? '', ['Carico', 'Scarico'], true) ? $_GET['tipo'] : '',
    'motivo' => is_string($_GET['motivo'] ?? null) && (isset(Magazzino::MOTIVI[$_GET['motivo']]) || $_GET['motivo'] === 'non-indicato') ? $_GET['motivo'] : '',
    'anno'  => is_string($_GET['anno'] ?? null) && ctype_digit($_GET['anno']) ? $_GET['anno'] : '',
];
$anni = Magazzino::anniMovimenti();
$annoRiepilogo = $filtri['anno'] !== '' ? (int) $filtri['anno'] : (int) date('Y');
$perMotivo = Magazzino::scarichiPerMotivo($annoRiepilogo);
$movimenti = Magazzino::movimenti($filtri);
$puo = Permessi::ha('carico_scarico');
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$csv = 'index.php?' . http_build_query(['p' => 'carico-scarico-csv'] + array_filter($filtri, static fn($v) => $v !== ''));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Movimenti di magazzino</h1>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= $e($csv) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'carico-scarico'] + $filtri, 'Stampa', 'btn btn-outline-secondary') ?>
    <?php if ($puo): ?>
    <a class="btn btn-primary" href="index.php?p=movimento"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i> Registra movimento</a>
    <?php endif; ?>
  </div>
</div>

<form method="get" action="index.php" class="row g-2 align-items-end mb-2" role="search">
  <input type="hidden" name="p" value="carico-scarico">
  <div class="col-md-4"><label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" type="search" id="testo" name="testo" value="<?= $e($filtri['testo']) ?>" placeholder="Articolo o codice"></div>
  <div class="col-md-3">
    <span class="form-label small d-block">Tipo</span>
    <div class="btn-group w-100" role="group" aria-label="Tipo">
      <?php foreach (['' => 'Tutti', 'Carico' => 'Carichi', 'Scarico' => 'Scarichi'] as $k => $l): ?>
      <input type="radio" class="btn-check" name="tipo" id="tipo-<?= $k ?: 'tutti' ?>" value="<?= $k ?>"<?= $filtri['tipo'] === $k ? ' checked' : '' ?>>
      <label class="btn btn-outline-secondary btn-sm" for="tipo-<?= $k ?: 'tutti' ?>"><?= $l ?></label>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-6 col-md-2"><label class="form-label small" for="motivo">Motivo</label>
    <select class="form-select form-select-sm" id="motivo" name="motivo"><option value="">Tutti</option>
      <?php foreach (Magazzino::MOTIVI + ['non-indicato' => 'Non indicato'] as $k => $l): ?><option value="<?= $k ?>"<?= $filtri['motivo'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-1"><label class="form-label small" for="anno">Anno</label>
    <select class="form-select form-select-sm" id="anno" name="anno"><option value="">Tutti</option>
      <?php foreach ($anni as $a): ?><option<?= (string) $a === $filtri['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
</form>

<p class="small mb-2" data-gic="scarichi-per-motivo"><strong>Pezzi scaricati nel <?= $annoRiepilogo ?>:</strong>
  <?php if ($perMotivo === []): ?>nessuno.<?php else: ?>
  <?= implode(' · ', array_map(static fn(string $k, int $n): string => (Magazzino::MOTIVI[$k] ?? 'non indicato') . ' ' . $n, array_keys($perMotivo), $perMotivo)) ?>
  <?php endif; ?></p>

<p class="small text-body-secondary" data-gic="conteggio"><?= count($movimenti) ?> movimenti</p>

<?php if ($movimenti === []): ?>
<div class="alert alert-light border">Nessun movimento<?= array_filter($filtri) !== [] ? ' con i filtri attivi' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive"><table class="table table-hover align-middle">
  <thead><tr><th>Data</th><th>Tipo</th><th>Articolo</th><th class="text-center">Pezzi</th><th>Motivo</th><?php if ($puo): ?><th class="text-end">Azioni</th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($movimenti as $m): ?>
    <tr data-movimento="<?= $e($m['id']) ?>">
      <td class="text-nowrap"><?= $e(Csv::data($m['data'])) ?></td>
      <td><?= $m['carico_scarico'] === 'Carico' ? '<span class="badge text-bg-success">Carico</span>' : '<span class="badge text-bg-warning">Scarico</span>' ?></td>
      <td><a href="index.php?p=articolo&amp;codice=<?= $e(rawurlencode((string) $m['codice_articolo'])) ?>"><?= $e($m['label_articolo']) ?></a>
          <span class="font-monospace small text-body-secondary"><?= $e($m['codice_articolo']) ?></span></td>
      <td class="text-center"><?= $m['carico_scarico'] === 'Carico' ? '+' : '−' ?><?= (int) $m['pezzi'] ?></td>
      <td class="small"><?php if ($m['carico_scarico'] === 'Scarico'): ?><?= $m['motivo_scarico'] !== null ? $e(Magazzino::MOTIVI[$m['motivo_scarico']]) : '<span class="text-body-secondary">non indicato</span>' ?><?= $m['nota_scarico'] !== null ? '<div class="text-body-secondary">' . $e($m['nota_scarico']) . '</div>' : '' ?><?php endif; ?></td>
      <?php if ($puo): ?>
      <td class="text-end"><a class="btn btn-sm btn-link" href="index.php?p=movimento&amp;id=<?= $e($m['id']) ?>">Modifica</a></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
