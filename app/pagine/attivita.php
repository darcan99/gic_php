<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/attivita.php
 *  Descrizione ..: Elenco delle attività singole, con ricerca e filtri per
 *                  anno e tipo, dalla più recente. Come Attivita.tsx
 *                  dell'originale. I filtri stanno nell'indirizzo, così il
 *                  CSV esporta esattamente quello che si vede.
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
foreach (['testo', 'anno', 'tipo'] as $k) {
    $filtri[$k] = is_string($_GET[$k] ?? null) ? trim($_GET[$k]) : '';
}
$elenco = Attivita::elenco($filtri);
$anni = Attivita::anni();
$tipi = array_values(array_unique(array_merge(Attivita::TIPI, array_filter(array_column(Db::righe('SELECT DISTINCT tipo_attivita FROM attivita'), 'tipo_attivita')))));
sort($tipi);
$e = [Viste::class, 'esc'];
$query = http_build_query(array_filter($filtri, 'strlen'));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Attività <span class="badge text-bg-light border fs-6" data-gic="conteggio"><?= count($elenco) ?></span></h1>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=attivita-csv<?= $query !== '' ? '&amp;' . $e($query) : '' ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'attivita'] + $filtri) ?>
    <a class="btn btn-primary btn-sm" href="index.php?p=attivita-modulo"><i class="bi bi-plus-lg" aria-hidden="true"></i> Nuova attività</a>
  </div>
</div>

<form method="get" action="index.php" class="row g-2 mb-3" role="search">
  <input type="hidden" name="p" value="attivita">
  <div class="col-md-5"><label class="visually-hidden" for="testo">Cerca</label>
    <input class="form-control" type="search" id="testo" name="testo" placeholder="Cerca per luogo, descrizione, persone…" value="<?= $e($filtri['testo']) ?>"></div>
  <div class="col-6 col-md-2"><label class="visually-hidden" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><option value="">Tutti gli anni</option>
      <?php foreach ($anni as $a): ?><option<?= (string) $a === $filtri['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-6 col-md-3"><label class="visually-hidden" for="tipo">Tipo</label>
    <select class="form-select" id="tipo" name="tipo"><option value="">Tutti i tipi</option>
      <?php foreach ($tipi as $t): ?><option<?= $t === $filtri['tipo'] ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2 d-flex gap-2"><button class="btn btn-outline-primary" type="submit">Filtra</button>
    <?php if ($query !== ''): ?><a class="btn btn-link" href="index.php?p=attivita">Azzera</a><?php endif; ?></div>
</form>

<?php if ($elenco === []): ?>
<p class="text-body-secondary"><?= $query !== '' ? 'Nessuna attività corrisponde ai filtri.' : 'Nessuna attività registrata. Usa «Nuova attività» per iniziare.' ?></p>
<?php else: ?>
<div class="table-responsive"><table class="table table-hover table-sm align-middle">
  <thead><tr><th>Data</th><th>Tipo</th><th>Luogo</th><th>Descrizione</th><th>Organizzatore</th><th>Partecipanti</th></tr></thead>
  <tbody>
  <?php foreach ($elenco as $r): ?>
    <tr data-attivita="<?= $e($r['id_attivita']) ?>">
      <td class="text-nowrap"><a href="index.php?p=attivita-scheda&amp;id=<?= $e(rawurlencode($r['id_attivita'])) ?>"><?= Viste::data($r['data_attivita']) ?></a></td>
      <td><?= $e($r['tipo_attivita']) ?: '—' ?></td>
      <td><?= Viste::tronca($r['topos_attivita'], 40) ?></td>
      <td><?= Viste::tronca($r['descrizione_attivita'], 60) ?></td>
      <td><?= $e($r['organizzatore']) ?: '—' ?></td>
      <td><?= Viste::abbrevia($r['partecipanti']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>
