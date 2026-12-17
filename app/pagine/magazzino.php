<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/magazzino.php
 *  Descrizione ..: Inventario: articoli con giacenza, in giro e
 *                  disponibilità, ricerca, filtri e ordinamento per colonna.
 *                  Come la pagina «Magazzino e Giacenze» dell'originale.
 *
 *                  Filtri e ordinamento stanno nell'indirizzo: si
 *                  ricaricano, si salvano, e il CSV usa gli stessi.
 *  Versione .....: 0.17.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Scadenza degli articoli: segno nell'elenco, filtro e avviso.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = Magazzino::filtriDa($_GET);
$articoli = Magazzino::articoli($filtri);
$totale = Magazzino::contaArticoli();
$tipologie = Tipologie::elenco();
$marche = Magazzino::marche();
$attivi = array_filter($filtri, static fn($v, $k) => $v !== '' && $v !== false && !in_array($k, ['ordine', 'verso'], true)
                                                  && !($k === 'rottamato' && $v === 'tutti'), ARRAY_FILTER_USE_BOTH);
$query = static fn(array $extra): string => 'index.php?' . http_build_query(array_filter($extra + $filtri,
    static fn($v, $k) => $v !== '' && $v !== false && !($k === 'rottamato' && $v === 'tutti'), ARRAY_FILTER_USE_BOTH));
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$daControllare = count(Magazzino::articoli(['scadenza' => 'da-controllare']));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Inventario materiale</h1>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= $e($query(['p' => 'magazzino-csv'])) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <a class="btn btn-outline-secondary" href="index.php?p=magazzino-stampa" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Stampa giacenza</a>
    <?php if (Permessi::ha('articoli')): ?>
    <a class="btn btn-primary" href="index.php?p=articolo-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuovo articolo</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($daControllare > 0 && $filtri['scadenza'] === ''): ?>
<div class="alert alert-warning py-2" data-gic="avviso-scadenze"><i class="bi bi-hourglass-split" aria-hidden="true"></i>
  <?= $daControllare === 1 ? '1 articolo è scaduto o scade' : "$daControllare articoli sono scaduti o scadono" ?> entro l'anno prossimo.
  <a class="alert-link" href="index.php?p=magazzino&amp;scadenza=da-controllare">Mostrali</a></div>
<?php endif; ?>

<form method="get" action="index.php" class="row g-2 align-items-end mb-2" role="search">
  <input type="hidden" name="p" value="magazzino">
  <input type="hidden" name="ordine" value="<?= $e($filtri['ordine']) ?>"><input type="hidden" name="verso" value="<?= $e($filtri['verso']) ?>">
  <div class="col-md-3"><label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" type="search" id="testo" name="testo" value="<?= $e($filtri['testo']) ?>" placeholder="Codice, etichetta, marca o modello"></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="tipologia">Tipologia</label>
    <select class="form-select" id="tipologia" name="tipologia"><option value="">Tutte</option>
      <?php foreach ($tipologie as $t): ?><option value="<?= $e($t['codice_tipologia']) ?>"<?= $t['codice_tipologia'] === $filtri['tipologia'] ? ' selected' : '' ?>><?= $e($t['tipologia']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="marca">Marca</label>
    <select class="form-select" id="marca" name="marca"><option value="">Tutte</option>
      <?php foreach ($marche as $m): ?><option<?= $m === $filtri['marca'] ? ' selected' : '' ?>><?= $e($m) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-2"><label class="form-label small" for="rottamato">Rottamati</label>
    <select class="form-select" id="rottamato" name="rottamato">
      <?php foreach (Magazzino::ROTTAMATI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $filtri['rottamato'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-1"><label class="form-label small" for="scadenza">Scadenza</label>
    <select class="form-select" id="scadenza" name="scadenza">
      <?php foreach (Magazzino::SCADENZE as $k => $l): ?><option value="<?= $k ?>"<?= $k === $filtri['scadenza'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-2 d-flex flex-column">
    <div class="form-check"><input class="form-check-input" type="checkbox" id="in_giro" name="in_giro" value="1"<?= $filtri['in_giro'] ? ' checked' : '' ?>><label class="form-check-label small" for="in_giro">Solo in giro</label></div>
    <div class="form-check"><input class="form-check-input" type="checkbox" id="disponibili" name="disponibili" value="1"<?= $filtri['disponibili'] ? ' checked' : '' ?>><label class="form-check-label small" for="disponibili">Solo disponibili</label></div>
  </div>
  <div class="col-12 d-flex gap-2">
    <button class="btn btn-secondary" type="submit">Filtra</button>
    <?php if ($attivi !== []): ?><a class="btn btn-link" href="index.php?p=magazzino">Azzera filtri</a><?php endif; ?>
  </div>
</form>

<p class="small text-body-secondary" data-gic="conteggio"><?= $attivi !== [] ? count($articoli) . ' di ' . $totale : $totale ?> articoli</p>

<?php if ($articoli === []): ?>
<div class="alert alert-light border">Nessun articolo trovato<?= $attivi !== [] ? ' con i filtri attivi' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead><tr>
  <?php foreach (Magazzino::COLONNE as $col => $intestazione):
      $qui = $filtri['ordine'] === $col;
      $verso = $qui && $filtri['verso'] === 'asc' ? 'desc' : 'asc';
      $numerica = in_array($col, ['giacenza', 'in_giro', 'disponibilita'], true); ?>
    <th class="<?= $numerica ? 'text-center' : '' ?>" <?= $qui ? 'aria-sort="' . ($filtri['verso'] === 'asc' ? 'ascending' : 'descending') . '"' : '' ?>>
      <a class="link-body-emphasis text-decoration-none" href="<?= $e($query(['p' => 'magazzino', 'ordine' => $col, 'verso' => $verso])) ?>"><?= $intestazione ?>
        <i class="bi <?= $qui ? ($filtri['verso'] === 'asc' ? 'bi-caret-up-fill' : 'bi-caret-down-fill') : 'bi-chevron-expand text-body-tertiary' ?>" aria-hidden="true"></i></a>
    </th>
  <?php endforeach; ?>
  </tr></thead>
  <tbody>
  <?php foreach ($articoli as $a): ?>
    <tr data-articolo="<?= $e($a['codice_articolo']) ?>">
      <td class="font-monospace small"><a href="index.php?p=articolo&amp;codice=<?= $e(rawurlencode($a['codice_articolo'])) ?>"><?= $e($a['codice_articolo']) ?></a></td>
      <td><?= $e($a['label_articolo']) ?><?= $a['rottamato'] ? ' <span class="badge text-bg-secondary">Rottamato</span>' : '' ?><?= Magazzino::segnoScadenza($a) ?></td>
      <td><?= $e($a['marca']) ?: '—' ?></td>
      <td><?= $e($a['modello']) ?: '—' ?></td>
      <td class="text-center"><?= (int) $a['giacenza'] ?></td>
      <td class="text-center"><?= (int) $a['in_giro'] ?></td>
      <td class="text-center"><span class="badge <?= $a['disponibilita'] > 0 ? 'text-bg-success' : 'text-bg-danger' ?>"><?= (int) $a['disponibilita'] ?></span></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
