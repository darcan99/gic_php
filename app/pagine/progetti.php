<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/progetti.php
 *  Descrizione ..: Elenco dei progetti con filtri per stato (di serie gli
 *                  aperti), anno e tipo, e ricerca. Come Progetti.tsx.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [];
foreach (['testo', 'anno', 'tipo', 'stato'] as $k) {
    $filtri[$k] = is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
}
if (!isset(Progetti::STATI[$filtri['stato']])) {
    $filtri['stato'] = 'aperti';
}
$elenco = Progetti::elenco($filtri);
$tipi = array_values(array_unique(array_merge(Progetti::TIPI, array_filter(array_column(Db::righe('SELECT DISTINCT tipo_progetto FROM progetti'), 'tipo_progetto')))));
sort($tipi);
$e = [Viste::class, 'esc'];
$query = http_build_query(array_filter($filtri, 'strlen'));
$filtrato = $filtri['testo'] . $filtri['anno'] . $filtri['tipo'] !== '' || $filtri['stato'] !== 'aperti';
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Progetti <span class="badge text-bg-light border fs-6" data-gic="conteggio"><?= count($elenco) ?></span></h1>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=progetti-csv&amp;<?= $e($query) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'progetti'] + $filtri) ?>
    <a class="btn btn-primary btn-sm" href="index.php?p=progetto-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuovo progetto</a>
  </div>
</div>

<form method="get" action="index.php" class="row g-2 mb-3" role="search">
  <input type="hidden" name="p" value="progetti">
  <div class="col-md-4"><label class="visually-hidden" for="testo">Cerca</label>
    <input class="form-control" type="search" id="testo" name="testo" placeholder="Cerca per titolo, luogo, persone…" value="<?= $e($filtri['testo']) ?>"></div>
  <div class="col-4 col-md-2"><label class="visually-hidden" for="stato">Stato</label>
    <select class="form-select" id="stato" name="stato">
      <?php foreach (Progetti::STATI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $filtri['stato'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-4 col-md-2"><label class="visually-hidden" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><option value="">Tutti gli anni</option>
      <?php foreach (Progetti::anni() as $a): ?><option<?= (string) $a === $filtri['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-4 col-md-2"><label class="visually-hidden" for="tipo">Tipo</label>
    <select class="form-select" id="tipo" name="tipo"><option value="">Tutti i tipi</option>
      <?php foreach ($tipi as $t): ?><option<?= $t === $filtri['tipo'] ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-outline-primary" type="submit">Filtra</button>
    <?php if ($filtrato): ?><a class="btn btn-link" href="index.php?p=progetti">Azzera</a><?php endif; ?></div>
</form>

<?php if ($elenco === []): ?>
<p class="text-body-secondary"><?= $filtrato ? 'Nessun progetto corrisponde ai filtri.' : 'Nessun progetto aperto. Usa «Nuovo progetto» per iniziare, o guarda anche i chiusi.' ?></p>
<?php else: ?>
<div class="table-responsive"><table class="table table-hover table-sm align-middle">
  <thead><tr><th>Titolo</th><th>Tipo</th><th>Luogo</th><th>Inizio</th><th>Fine</th><th>Referente</th><th>Partecipanti</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($elenco as $r): ?>
    <tr data-progetto="<?= $e($r['id_progetto']) ?>">
      <td><a href="index.php?p=progetto&amp;id=<?= $e(rawurlencode($r['id_progetto'])) ?>"><?= Viste::tronca($r['descrizione_progetto'], 60) ?></a></td>
      <td><?= $e($r['tipo_progetto']) ?: '—' ?></td>
      <td><?= Viste::tronca($r['topos_progetto'], 30) ?></td>
      <td class="text-nowrap"><?= Viste::data($r['data_inizio_progetto']) ?></td>
      <td class="text-nowrap"><?= Viste::data($r['data_fine_progetto']) ?></td>
      <td><?= $e($r['organizzatore']) ?: '—' ?></td>
      <td><?= Viste::abbrevia($r['partecipanti']) ?></td>
      <td><?= $r['chiuso'] ? '<span class="badge text-bg-secondary">Chiuso</span>' : '<span class="badge text-bg-success">Aperto</span>' ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
