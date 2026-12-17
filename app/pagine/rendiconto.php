<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rendiconto.php
 *  Descrizione ..: Rendiconto dell'anno, come Rendiconto.tsx dell'originale:
 *                  materiale in giro, riepilogo, calendario, attività per
 *                  mese, per tipo, per progetto, presenze ed elenco completo,
 *                  ognuno con il suo CSV; stampa al posto del PDF.
 *
 *                  Tutti i filtri stanno nell'indirizzo. Mesi, tipi e
 *                  progetti si scelgono cliccando barre e righe, come
 *                  nell'originale: ogni grafico ignora il proprio filtro per
 *                  lasciar scegliere le altre voci.
 *  Versione .....: 0.9.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 *  0.9.0  2026-12-16  D.Candela  Le pianificate del calendario portano alla loro scheda.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

const GIC_RIGHE_COMPATTE = 15;

$f = Rendiconto::filtri($_GET);
$espandi = array_filter((array) ($_GET['espandi'] ?? []), 'is_string');
$giro = in_array($_GET['giro'] ?? '', ['progetti', 'attivita'], true) ? $_GET['giro'] : 'tutti';
$righe = Rendiconto::righe($f['anno']);
$base = Rendiconto::filtra($righe, $f);
$perMese = Rendiconto::perMese(Rendiconto::filtra($righe, $f, ['mesi']));
$perTipo = Rendiconto::perTipo(Rendiconto::filtra($righe, $f, ['tipo']));
$perProgetto = Rendiconto::perProgetto(Rendiconto::filtra($righe, $f, ['progetti']));
$presenze = Rendiconto::presenze($base);
$riep = Rendiconto::riepilogo($base, $presenze, $f['anno']);
$materiale = Rendiconto::materialeInGiro($giro);
$tipi = array_values(array_unique(array_filter(array_column($righe, 'tipo'), static fn($t): bool => $t !== null && $t !== '')));
sort($tipi);
$e = [Viste::class, 'esc'];

// Link che cambiano un solo filtro.
$con = static fn(array $cambi, array $altro = []): string => $e(Rendiconto::url(array_merge($f, $cambi), 'rendiconto', $altro));
$alterna = static fn(array $lista, $voce): array => in_array($voce, $lista, true) ? array_values(array_diff($lista, [$voce])) : [...$lista, $voce];
$csv = static fn(string $sezione): string => $e(Rendiconto::url($f, 'rendiconto-csv', ['sezione' => $sezione] + ($sezione === 'giro' ? ['giro' => $giro] : [])));
$tutte = static fn(string $sezione, int $quante): bool => $quante <= GIC_RIGHE_COMPATTE || in_array($sezione, $espandi, true);
$mostraAltro = static function (string $sezione, int $quante) use ($f, $espandi, $giro, $e): string {
    if ($quante <= GIC_RIGHE_COMPATTE) {
        return '';
    }
    $aperta = in_array($sezione, $espandi, true);
    $nuove = $aperta ? array_values(array_diff($espandi, [$sezione])) : [...$espandi, $sezione];
    return '<a class="btn btn-sm btn-outline-secondary" href="' . $e(Rendiconto::url($f, 'rendiconto', ['espandi' => $nuove, 'giro' => $giro]) . '#' . $sezione) . '">'
        . ($aperta ? 'Mostra meno' : "Mostra tutte le $quante righe") . '</a>';
};
$nomiProgetti = array_column($perProgetto, 'progetto', 'id');
$maxMese = max([1, ...array_column($perMese, 'totale')]);
$maxTipo = max([1, ...array_column($perTipo, 'totale')]);
$linkRiga = static fn(array $r): string => $r['origine'] === 'Attività'
    ? 'index.php?p=attivita-scheda&amp;id=' . $e(rawurlencode((string) $r['id']))
    : 'index.php?p=uscita&amp;id=' . $e(rawurlencode((string) $r['id']));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Rendiconto <?= $f['anno'] ?></h1>
  <a class="btn btn-outline-secondary btn-sm" href="<?= $e(Rendiconto::url($f, 'rendiconto-stampa')) ?>"><i class="bi bi-printer" aria-hidden="true"></i> Stampa o PDF</a>
</div>

<section class="card card-body mb-4" id="giro" data-gic="materiale-in-giro">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h2 class="h5 mb-0"><i class="bi bi-box-seam" aria-hidden="true"></i> Materiale in giro <span class="small text-body-secondary fw-normal">(oggi, non dipende dall'anno)</span></h2>
    <div class="d-flex gap-2">
      <div class="btn-group btn-group-sm" role="group" aria-label="Destinazioni">
        <?php foreach (['tutti' => 'Progetti e attività', 'progetti' => 'Solo progetti', 'attivita' => 'Solo attività'] as $k => $l): ?>
        <a class="btn btn-outline-primary<?= $k === $giro ? ' active' : '' ?>"<?= $k === $giro ? ' aria-current="true"' : '' ?> href="<?= $e(Rendiconto::url($f, 'rendiconto', ['giro' => $k])) ?>#giro"><?= $l ?></a>
        <?php endforeach; ?>
      </div>
      <?php if ($materiale !== []): ?><a class="btn btn-sm btn-outline-secondary" href="<?= $csv('giro') ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a><?php endif; ?>
    </div>
  </div>
  <?php if ($materiale === []): ?>
  <p class="text-body-secondary small mb-0">Nessun materiale in giro.</p>
  <?php else: ?>
  <p class="small mb-2"><?= array_sum(array_column($materiale, 'pezzi')) ?> pezzi · <?= count(array_unique(array_map(static fn($m) => $m['tipo'] . $m['id_dest'], $materiale))) ?> destinazioni · <?= count(array_unique(array_column($materiale, 'codice'))) ?> articoli</p>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Tipo</th><th>Destinazione</th><th>Articolo</th><th class="text-center">Pezzi</th><th>In carico a</th></tr></thead>
    <tbody>
    <?php foreach ($materiale as $i => $m): if (!$tutte('giro', count($materiale)) && $i >= GIC_RIGHE_COMPATTE) { break; } ?>
      <tr><td><?= $m['tipo'] === 'attivita' ? 'Attività' : 'Progetto' ?></td>
        <td><a href="<?= $e(Viste::urlDestinazione($m['tipo'], $m['id_dest'])) ?>"><?= $e($m['destinazione']) ?></a></td>
        <td><a href="index.php?p=articolo&amp;codice=<?= $e(rawurlencode($m['codice'])) ?>"><?= $e($m['articolo']) ?></a></td>
        <td class="text-center"><span class="badge text-bg-warning"><?= $m['pezzi'] ?></span></td><td><?= $e($m['presso']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="mt-2"><?= $mostraAltro('giro', count($materiale)) ?></div>
  <?php endif; ?>
</section>

<form method="get" action="index.php" class="card card-body mb-3" data-gic="filtri">
  <input type="hidden" name="p" value="rendiconto">
  <?php foreach ($f['mesi'] as $m): ?><input type="hidden" name="mesi[]" value="<?= $m ?>"><?php endforeach; ?>
  <?php foreach ($f['progetti'] as $p): ?><input type="hidden" name="progetti[]" value="<?= $e($p) ?>"><?php endforeach; ?>
  <div class="row g-2 align-items-end">
    <div class="col-4 col-md-2"><label class="form-label small mb-1" for="anno">Anno</label>
      <select class="form-select" id="anno" name="anno"><?php foreach (Rendiconto::anni() as $a): ?><option<?= $a === $f['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></div>
    <div class="col-8 col-md-3"><label class="form-label small mb-1" for="origine">Origine</label>
      <select class="form-select" id="origine" name="origine"><?php foreach (Rendiconto::ORIGINI as $k => $l): ?><option value="<?= $e($k) ?>"<?= $k === $f['origine'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label small mb-1" for="tipo">Tipo</label>
      <select class="form-select" id="tipo" name="tipo"><option value="">Tutti</option><?php foreach ($tipi as $t): ?><option<?= $t === $f['tipo'] ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-4 d-flex gap-2"><button class="btn btn-primary" type="submit">Applica</button>
      <a class="btn btn-outline-secondary" href="index.php?p=rendiconto">Azzera filtri</a></div>
  </div>
  <?php if ($f['mesi'] !== [] || $f['progetti'] !== []): ?>
  <div class="d-flex flex-wrap gap-2 mt-2">
    <?php if ($f['mesi'] !== []): ?>
    <a class="badge rounded-pill text-bg-warning text-decoration-none" href="<?= $con(['mesi' => []]) ?>" title="Togli il filtro dei mesi">Mesi: <?= $e(implode(', ', array_map(static fn($m) => Rendiconto::MESI[$m - 1], $f['mesi']))) ?> <i class="bi bi-x" aria-hidden="true"></i></a>
    <?php endif; ?>
    <?php if ($f['progetti'] !== []): ?>
    <a class="badge rounded-pill text-bg-warning text-decoration-none" href="<?= $con(['progetti' => []]) ?>" title="Togli il filtro dei progetti">Progetto: <?= $e(implode(', ', array_map(static fn($p) => $nomiProgetti[$p] ?? $p, $f['progetti']))) ?> <i class="bi bi-x" aria-hidden="true"></i></a>
    <?php endif; ?>
  </div>
  <?php endif; ?>
</form>

<div class="row row-cols-2 row-cols-md-4 g-2 mb-2" data-gic="riepilogo">
  <?php foreach ([['Totale attività e uscite', 'totale', 'bi-bar-chart'], ['Attività singole', 'attivita', 'bi-calendar-range'],
                  ['Uscite di progetto', 'uscite', 'bi-flag'], ['Progetti con uscite', 'progetti', 'bi-kanban'],
                  ['Partecipazioni totali', 'partecipazioni', 'bi-people'], ['Soci diversi coinvolti', 'soci', 'bi-person-check'],
                  ['Soci attivi nel ' . $f['anno'], 'soci_attivi', 'bi-people-fill'], ['Ospiti esterni nel ' . $f['anno'], 'ospiti', 'bi-person']] as [$nome, $chiave, $icona]): ?>
  <div class="col"><div class="card card-body py-2 d-flex flex-row align-items-center gap-2 h-100" data-riepilogo="<?= $chiave ?>">
    <i class="bi <?= $icona ?> fs-4 gic-icona-riepilogo" aria-hidden="true"></i>
    <div><div class="fs-5 fw-bold lh-1"><?= $riep[$chiave] ?></div><div class="small text-body-secondary"><?= $e($nome) ?></div></div>
  </div></div>
  <?php endforeach; ?>
</div>
<p class="small text-body-secondary fst-italic mb-4">Clicca su mesi, tipi o progetti per filtrare.</p>

<?php
// ------------------------------------------------------------------ calendario
$meseCal = isset($_GET['mese']) && ctype_digit((string) $_GET['mese']) && (int) $_GET['mese'] >= 1 && (int) $_GET['mese'] <= 12
    ? (int) $_GET['mese'] : ((int) date('Y') === $f['anno'] ? (int) date('n') : 1);
$giorni = Rendiconto::perGiorno(Rendiconto::filtra($righe, $f, ['mesi']), Rendiconto::pianificate($f['anno']));
$giornoSel = is_string($_GET['giorno'] ?? null) && isset($giorni[$_GET['giorno']]) ? $_GET['giorno'] : null;
$primo = new DateTimeImmutable(sprintf('%04d-%02d-01', $f['anno'], $meseCal));
$vuote = (int) $primo->format('N') - 1;
$nGiorni = (int) $primo->format('t');
$urlCal = static fn(int $m, ?string $g = null): string => $e(Rendiconto::url($f, 'rendiconto', ['mese' => $m] + ($g ? ['giorno' => $g] : [])) . '#calendario');
?>
<section class="card card-body mb-4" id="calendario">
  <div class="d-flex justify-content-between align-items-center mb-2">
    <h2 class="h5 mb-0">Calendario</h2>
    <div class="d-flex align-items-center gap-1">
      <?php if ($meseCal > 1): ?><a class="btn btn-sm btn-link" href="<?= $urlCal($meseCal - 1) ?>" aria-label="Mese precedente"><i class="bi bi-chevron-left"></i></a><?php endif; ?>
      <span class="fw-semibold text-capitalize" style="min-width: 9rem; text-align: center"><?= Rendiconto::MESI[$meseCal - 1] ?> <?= $f['anno'] ?></span>
      <?php if ($meseCal < 12): ?><a class="btn btn-sm btn-link" href="<?= $urlCal($meseCal + 1) ?>" aria-label="Mese successivo"><i class="bi bi-chevron-right"></i></a><?php endif; ?>
    </div>
  </div>
  <div class="d-flex flex-wrap gap-3 small text-body-secondary mb-2">
    <span><span class="gic-punto gic-att"></span> Attività singola</span><span><span class="gic-punto gic-usc"></span> Uscita di progetto</span><span><span class="gic-punto gic-prev"></span> Pianificata</span>
  </div>
  <table class="table table-sm table-bordered text-center gic-calendario mb-0">
    <thead><tr><?php foreach (['Lun', 'Mar', 'Mer', 'Gio', 'Ven', 'Sab', 'Dom'] as $g): ?><th class="small text-body-secondary fw-normal"><?= $g ?></th><?php endforeach; ?></tr></thead>
    <tbody><tr>
    <?php for ($c = 0; $c < $vuote; $c++): ?><td></td><?php endfor; ?>
    <?php for ($g = 1; $g <= $nGiorni; $g++):
        $k = sprintf('%04d-%02d-%02d', $f['anno'], $meseCal, $g); $v = $giorni[$k] ?? null; ?>
      <td class="<?= $k === $giornoSel ? 'table-warning' : '' ?><?= $k === date('Y-m-d') ? ' gic-oggi' : '' ?>">
        <?php if ($v): ?><a class="d-block text-decoration-none fw-semibold" href="<?= $urlCal($meseCal, $k) ?>"><?= $g ?><br>
          <?= $v['att'] ? '<span class="gic-punto gic-att"></span>' : '' ?><?= $v['usc'] ? '<span class="gic-punto gic-usc"></span>' : '' ?><?= $v['prev'] ? '<span class="gic-punto gic-prev"></span>' : '' ?></a>
        <?php else: ?><span class="text-body-tertiary"><?= $g ?></span><?php endif; ?>
      </td>
      <?php if (($vuote + $g) % 7 === 0 && $g < $nGiorni): ?></tr><tr><?php endif; ?>
    <?php endfor; ?>
    <?php for ($c = ($vuote + $nGiorni) % 7; $c > 0 && $c < 7; $c++): ?><td></td><?php endfor; ?>
    </tr></tbody>
  </table>
  <?php if ($giornoSel !== null): $v = $giorni[$giornoSel]; ?>
  <div class="border rounded p-2 mt-3 bg-body-tertiary" data-gic="giorno">
    <p class="fw-semibold mb-1"><?= Viste::data($giornoSel) ?></p>
    <ul class="list-unstyled small mb-0">
      <?php foreach ([...$v['att'], ...$v['usc']] as $r): ?>
      <li><span class="gic-punto <?= $r['origine'] === 'Attività' ? 'gic-att' : 'gic-usc' ?>"></span>
        <a href="<?= $linkRiga($r) ?>"><?= $e(($r['tipo'] ?: $r['origine']) . ($r['descrizione'] ? ' — ' . $r['descrizione'] : '') . ($r['progetto'] ? ' (' . $r['progetto'] . ')' : '')) ?></a></li>
      <?php endforeach; ?>
      <?php foreach ($v['prev'] as $p): ?><li><span class="gic-punto gic-prev"></span> Pianificata: <a href="index.php?p=pianificazione-scheda&amp;id=<?= $e(rawurlencode($p['id'])) ?>"><?= $e($p['titolo']) ?></a></li><?php endforeach; ?>
    </ul>
  </div>
  <?php endif; ?>
</section>

<section class="card card-body mb-4" id="mese">
  <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 mb-0">Attività per mese</h2>
    <a class="btn btn-sm btn-outline-secondary" href="<?= $csv('mese') ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a></div>
  <div class="d-flex flex-wrap gap-3 small text-body-secondary mb-2"><span><span class="gic-quadretto gic-att"></span> Attività singole</span><span><span class="gic-quadretto gic-usc"></span> Uscite di progetto</span></div>
  <div class="gic-barre" role="img" aria-label="Grafico delle attività per mese">
    <?php foreach ($perMese as $i => $m): $sel = in_array($i + 1, $f['mesi'], true); ?>
    <a class="gic-colonna<?= $sel ? ' gic-scelta' : '' ?>" href="<?= $con(['mesi' => $alterna($f['mesi'], $i + 1)]) ?>#mese"
       title="<?= $e(Rendiconto::MESI[$i] . ": {$m['attivita']} attività singole, {$m['uscite']} uscite di progetto") ?>">
      <span class="gic-valore"><?= $m['totale'] ?: '' ?></span>
      <span class="gic-pila" style="height: <?= round($m['totale'] / $maxMese * 100) ?>%">
        <span class="gic-usc" style="flex: <?= $m['uscite'] ?>"></span><span class="gic-att" style="flex: <?= $m['attivita'] ?>"></span>
      </span>
      <span class="gic-etichetta"><?= substr(Rendiconto::MESI[$i], 0, 3) ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="table-responsive mt-3"><table class="table table-sm table-hover mb-0">
    <thead><tr><th>Mese</th><th>Attività singole</th><th>Uscite di progetto</th><th>Totale</th></tr></thead>
    <tbody>
    <?php foreach ($perMese as $i => $m): ?>
      <tr class="<?= in_array($i + 1, $f['mesi'], true) ? 'table-warning' : '' ?>"><td class="text-capitalize"><a href="<?= $con(['mesi' => $alterna($f['mesi'], $i + 1)]) ?>#mese"><?= $m['mese'] ?></a></td>
        <td><?= $m['attivita'] ?: '—' ?></td><td><?= $m['uscite'] ?: '—' ?></td><td class="fw-semibold"><?= $m['totale'] ?: '—' ?></td></tr>
    <?php endforeach; ?>
      <tr class="fw-semibold table-light"><td>Totale</td><td><?= array_sum(array_column($perMese, 'attivita')) ?></td><td><?= array_sum(array_column($perMese, 'uscite')) ?></td><td><?= array_sum(array_column($perMese, 'totale')) ?></td></tr>
    </tbody>
  </table></div>
</section>

<section class="card card-body mb-4" id="tipo">
  <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 mb-0">Per tipo</h2>
    <a class="btn btn-sm btn-outline-secondary" href="<?= $csv('tipo') ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a></div>
  <?php if ($perTipo === []): ?><p class="text-body-secondary small mb-0">Nessuna attività o uscita nel periodo.</p><?php else: ?>
  <div class="d-flex flex-column gap-1">
    <?php foreach ($perTipo as $i => $t): if (!$tutte('tipo', count($perTipo)) && $i >= GIC_RIGHE_COMPATTE) { break; } $sel = $f['tipo'] === $t['tipo']; ?>
    <a class="gic-riga-barra<?= $sel ? ' gic-scelta' : '' ?>" href="<?= $con(['tipo' => $sel ? '' : $t['tipo']]) ?>#tipo" title="<?= $e("{$t['tipo']}: {$t['attivita']} attività singole, {$t['uscite']} uscite di progetto") ?>">
      <span class="gic-nome-barra"><?= $e($t['tipo']) ?></span>
      <span class="gic-pila-orizzontale" style="width: <?= round($t['totale'] / $maxTipo * 80) ?>%"><span class="gic-att" style="flex: <?= $t['attivita'] ?>"></span><span class="gic-usc" style="flex: <?= $t['uscite'] ?>"></span></span>
      <span class="fw-bold"><?= $t['totale'] ?></span>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="mt-2"><?= $mostraAltro('tipo', count($perTipo)) ?></div>
  <?php endif; ?>
</section>

<section class="card card-body mb-4" id="progetto">
  <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 mb-0">Per progetto <span class="small fw-normal text-body-secondary">(solo uscite di progetto)</span></h2>
    <a class="btn btn-sm btn-outline-secondary" href="<?= $csv('progetto') ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a></div>
  <?php if ($perProgetto === []): ?><p class="text-body-secondary small mb-0">Nessuna uscita di progetto nel periodo.</p><?php else: ?>
  <table class="table table-sm table-hover mb-0"><thead><tr><th>Progetto</th><th>Uscite nel periodo</th></tr></thead><tbody>
    <?php foreach ($perProgetto as $i => $p): if (!$tutte('progetto', count($perProgetto)) && $i >= GIC_RIGHE_COMPATTE) { break; } ?>
    <tr class="<?= in_array($p['id'], $f['progetti'], true) ? 'table-warning' : '' ?>"><td><a href="<?= $con(['progetti' => $alterna($f['progetti'], $p['id'])]) ?>#progetto"><?= $e($p['progetto']) ?></a></td><td><?= $p['uscite'] ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <div class="mt-2"><?= $mostraAltro('progetto', count($perProgetto)) ?></div>
  <?php endif; ?>
</section>

<section class="card card-body mb-4" id="presenze">
  <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 mb-0">Presenze</h2>
    <a class="btn btn-sm btn-outline-secondary" href="<?= $csv('presenze') ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a></div>
  <?php if ($presenze === []): ?><p class="text-body-secondary small mb-0">Nessuna partecipazione nel periodo.</p><?php else: ?>
  <table class="table table-sm mb-0"><thead><tr><th>Partecipante</th><th>Partecipazioni totali</th><th>In attività singole</th><th>In uscite di progetto</th></tr></thead><tbody>
    <?php foreach ($presenze as $i => $p): if (!$tutte('presenze', count($presenze)) && $i >= GIC_RIGHE_COMPATTE) { break; } ?>
    <tr><td><?= $p['socio'] ? '<i class="bi bi-person-check text-success" aria-hidden="true"></i> ' . $e($p['partecipante']) : '<span class="gic-ospite">' . $e($p['partecipante']) . '</span>' ?></td>
      <td><?= $p['totale'] ?></td><td><?= $p['attivita'] ?: '—' ?></td><td><?= $p['uscite'] ?: '—' ?></td></tr>
    <?php endforeach; ?>
  </tbody></table>
  <div class="mt-2"><?= $mostraAltro('presenze', count($presenze)) ?></div>
  <?php endif; ?>
</section>

<section class="card card-body mb-4" id="elenco">
  <div class="d-flex justify-content-between align-items-center mb-2"><h2 class="h5 mb-0">Elenco completo (<?= count($base) ?>)</h2>
    <a class="btn btn-sm btn-outline-secondary" href="<?= $csv('elenco') ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a></div>
  <?php if ($base === []): ?><p class="text-body-secondary small mb-0">Nessuna attività o uscita nel periodo.</p><?php else: ?>
  <div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
    <thead><tr><th>Data</th><th>Origine</th><th>Tipo</th><th>Luogo</th><th>Progetto</th><th>Descrizione</th><th>Organizzatore</th><th class="text-center">N.</th><th>Partecipanti</th></tr></thead>
    <tbody>
    <?php foreach ($base as $i => $r): if (!$tutte('elenco', count($base)) && $i >= GIC_RIGHE_COMPATTE) { break; } $nomi = array_column($r['partecipanti'], 'nome'); ?>
      <tr data-riga="<?= $e($r['id']) ?>"><td class="text-nowrap"><a href="<?= $linkRiga($r) ?>"><?= Viste::data($r['data']) ?></a></td>
        <td><span class="badge rounded-pill <?= $r['origine'] === 'Attività' ? 'gic-att' : 'gic-usc' ?> text-dark"><?= $e($r['origine']) ?></span></td>
        <td><?= Viste::tronca($r['tipo'], 20) ?></td><td><?= Viste::tronca($r['luogo'], 25) ?></td><td><?= Viste::tronca($r['progetto'], 25) ?></td>
        <td><?= Viste::tronca($r['descrizione'], 35) ?></td><td><?= Viste::tronca($r['organizzatore'], 20) ?></td>
        <td class="text-center"><?= count($nomi) ?></td><td><?= Viste::abbrevia(implode('; ', $nomi)) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="mt-2"><?= $mostraAltro('elenco', count($base)) ?></div>
  <?php endif; ?>
</section>
