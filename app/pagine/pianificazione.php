<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione.php
 *  Descrizione ..: Pianificazione e grotte da esplorare: elenco con ricerca
 *                  e filtri (di serie «da fare»), CSV, programma di un
 *                  periodo da stampare, nuova voce. I filtri viaggiano fino
 *                  alla scheda, perché lì «Precedente / Successiva» seguono
 *                  l'ordine di questo elenco.
 *  Versione .....: 0.9.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Pianificazione::filtri($_GET);
$voci = Pianificazione::elenco($f);
$e = [Viste::class, 'esc'];
$qf = http_build_query(array_filter($f, static fn($v): bool => $v !== '' && $v !== 'da_fare'));
$da = date('Y-m-d');
$a = date('Y-m-d', strtotime('+3 months'));
$badgeStato = ['da_pianificare' => 'text-bg-warning', 'programmata' => 'text-bg-primary', 'annullata' => 'text-bg-secondary'];
$badgePriorita = ['alta' => 'text-bg-danger', 'media' => 'gic-badge-media', 'bassa' => 'text-bg-light border'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Pianificazione e grotte da esplorare</h1>
  <div class="d-flex flex-wrap align-items-start gap-2">
    <details class="text-start">
      <summary class="btn btn-outline-secondary btn-sm"><i class="bi bi-calendar-range" aria-hidden="true"></i> Programma da stampare</summary>
      <form method="get" action="index.php" target="_blank" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 22rem; z-index: 5" data-gic="programma">
        <input type="hidden" name="p" value="pianificazione-stampa">
        <div class="row g-2 mb-2">
          <div class="col-6"><label class="form-label small" for="prog-da">Dal</label><input class="form-control form-control-sm" type="date" id="prog-da" name="da" value="<?= $da ?>" required></div>
          <div class="col-6"><label class="form-label small" for="prog-a">Al</label><input class="form-control form-control-sm" type="date" id="prog-a" name="a" value="<?= $a ?>" required></div>
        </div>
        <div class="form-check small"><input class="form-check-input" type="checkbox" id="senza_data" name="senza_data" value="1" checked><label class="form-check-label" for="senza_data">Includi le voci ancora senza data</label></div>
        <div class="form-check small mb-2"><input class="form-check-input" type="checkbox" id="annullate" name="annullate" value="1"><label class="form-check-label" for="annullate">Includi anche le annullate</label></div>
        <button class="btn btn-primary btn-sm" type="submit">Apri il programma</button>
      </form>
    </details>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=pianificazione-csv<?= $qf !== '' ? '&amp;' . $e($qf) : '' ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <a class="btn btn-primary btn-sm" href="index.php?p=pianificazione-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova voce</a>
  </div>
</div>

<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="pianificazione">
  <div class="col-md-4"><label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" id="testo" name="testo" value="<?= $e($f['testo']) ?>" placeholder="Luogo, descrizione, catasto, persona…"></div>
  <div class="col-md-3"><label class="form-label small" for="stato">Stato</label>
    <select class="form-select" id="stato" name="stato">
      <?php foreach (Pianificazione::FILTRI_STATO as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['stato'] ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2"><label class="form-label small" for="tipo">Tipo</label>
    <select class="form-select" id="tipo" name="tipo"><option value="">Tutti i tipi</option>
      <?php foreach (Pianificazione::TIPI as $t): ?><option<?= $t === $f['tipo'] ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2"><label class="form-label small" for="priorita">Priorità</label>
    <select class="form-select" id="priorita" name="priorita"><option value="">Tutte</option>
      <?php foreach (Pianificazione::PRIORITA as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['priorita'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-1"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
</form>

<?php if ($voci === []): ?>
<div class="alert alert-light border text-center" data-gic="vuoto">Nessuna voce con questi filtri.</div>
<?php else: ?>
<p class="small text-body-secondary mb-1"><?= count($voci) ?> voci</p>
<div class="table-responsive">
<table class="table table-hover table-sm align-middle" data-gic="elenco">
  <thead><tr><th>Data</th><th>Stato</th><th>Tipo</th><th>Luogo</th><th>Descrizione</th><th>Organizzatore</th><th>Partecipanti</th><th>Note</th></tr></thead>
  <tbody>
  <?php foreach ($voci as $v): $url = 'index.php?p=pianificazione-scheda&id=' . rawurlencode($v['id_pianificazione']) . ($qf !== '' ? '&' . $qf : ''); ?>
    <tr data-voce="<?= $e($v['id_pianificazione']) ?>"<?= $v['stato'] === 'annullata' ? ' class="opacity-50"' : '' ?>>
      <td class="text-nowrap<?= $v['data_inizio'] === null ? ' text-warning-emphasis' : '' ?>"><a href="<?= $e($url) ?>" class="fw-semibold text-decoration-none"><?= $e(Pianificazione::periodo($v['data_inizio'], $v['data_fine'])) ?></a></td>
      <td><span class="badge <?= $badgeStato[$v['stato']] ?>"><?= Pianificazione::STATI[$v['stato']] ?></span>
        <?php if (Pianificazione::scaduta($v)): ?><span class="badge text-bg-warning" data-gic="da-registrare">Da registrare</span><?php endif; ?>
        <?php if ($v['priorita'] !== null): ?><span class="badge <?= $badgePriorita[$v['priorita']] ?>"><?= Pianificazione::PRIORITA[$v['priorita']] ?></span><?php endif; ?></td>
      <td class="text-nowrap"><?= $e($v['tipo']) ?: '—' ?></td>
      <td class="fw-semibold"><?= Viste::tronca($v['topos'], 40) ?></td>
      <td><?= Viste::tronca($v['descrizione']) ?></td>
      <td><?= $e($v['organizzatore']) ?: '—' ?></td>
      <td><?= Viste::abbrevia($v['nomi_partecipanti']) ?></td>
      <td><?= Viste::tronca($v['note'], 30) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
