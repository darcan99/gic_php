<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita.php
 *  Descrizione ..: Prima nota dell'anno: saldi dei conti, movimenti con
 *                  filtri e totali, accesso a ricevute, conti, Modello D.
 *                  Solo per gli amministratori.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  Pulsante Rimborsi.
 *  0.16.0 2026-12-17  D.Candela  In lettura per i soci: niente pulsanti di modifica, la ricevuta si apre solo se è la propria.
 *  0.24.0 2026-12-23  D.Candela  Pulsanti di gestione anche al tesoriere (R-TES-1).
 *  0.28.0 2026-12-23  D.Candela  Pulsante delle quote associative.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Contabilita::filtri($_GET);
$movimenti = Contabilita::movimenti($f);
$conti = Contabilita::conti();
$e = [Viste::class, 'esc'];
$contabile = Permessi::isContabile();
$io = Auth::utente()['id_socio'] ?? null;
$qf = http_build_query(array_filter($f, static fn($v): bool => $v !== '' && $v !== 0));
$entrate = $uscite = 0.0;
foreach ($movimenti as $m) {
    if ($m['tipo'] === 'entrata') {
        $entrate += (float) $m['importo'];
    } elseif ($m['tipo'] === 'uscita') {
        $uscite += (float) $m['importo'];
    }
}
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Contabilità <span class="text-body-secondary fs-5">· prima nota <?= $f['anno'] ?></span></h1>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=contabilita-rendiconto&amp;anno=<?= $f['anno'] ?>" data-gic="modello-d"><i class="bi bi-journal-text" aria-hidden="true"></i> Rendiconto per cassa (Mod. D)</a>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=ricevute&amp;anno=<?= $f['anno'] ?>"><i class="bi bi-receipt" aria-hidden="true"></i> <?= $contabile ? 'Ricevute' : 'Le mie ricevute' ?></a>
    <?php if (Rimborsi::accessibile()): ?><a class="btn btn-outline-secondary btn-sm" href="index.php?p=rimborsi"><i class="bi bi-receipt-cutoff" aria-hidden="true"></i> Rimborsi</a><?php endif; ?>
    <?php if ($contabile): ?><a class="btn btn-outline-secondary btn-sm" href="index.php?p=contabilita-conti"><i class="bi bi-wallet2" aria-hidden="true"></i> Conti</a>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=contabilita-impostazioni"><i class="bi bi-gear" aria-hidden="true"></i> Impostazioni</a><?php endif; ?>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=contabilita-csv<?= $qf !== '' ? '&amp;' . $e($qf) : '' ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'prima-nota'] + $f) ?>
  </div>
</div>

<div class="row g-2 mb-3" data-gic="saldi">
  <?php foreach ($conti as $c): if (!$c['attivo'] && abs((float) $c['saldo']) < 0.005) { continue; } ?>
  <div class="col-6 col-md-3"><div class="card card-body py-2" data-conto="<?= (int) $c['id_conto'] ?>">
    <div class="small text-body-secondary"><?= $e($c['nome']) ?> · <?= Contabilita::TIPI_CONTO[$c['tipo']] ?></div>
    <div class="fs-5 fw-semibold<?= (float) $c['saldo'] < 0 ? ' text-danger' : '' ?>">€ <?= Contabilita::euro($c['saldo']) ?></div>
    <div class="small text-body-secondary">saldo a oggi</div>
  </div></div>
  <?php endforeach; ?>
</div>

<?php if (!$contabile): ?>
<p class="small text-body-secondary" data-gic="sola-lettura"><i class="bi bi-eye" aria-hidden="true"></i> Consultazione: i movimenti li registrano il tesoriere e gli amministratori.</p>
<?php else: ?>
<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-success btn-sm" href="index.php?p=contabilita-movimento&amp;tipo=entrata"><i class="bi bi-plus-lg" aria-hidden="true"></i> Entrata</a>
  <a class="btn btn-danger btn-sm" href="index.php?p=contabilita-movimento&amp;tipo=uscita"><i class="bi bi-dash-lg" aria-hidden="true"></i> Uscita</a>
  <a class="btn btn-outline-secondary btn-sm" href="index.php?p=contabilita-movimento&amp;tipo=giroconto"><i class="bi bi-arrow-left-right" aria-hidden="true"></i> Giroconto</a>
  <a class="btn btn-primary btn-sm ms-md-auto" href="index.php?p=quote"><i class="bi bi-people" aria-hidden="true"></i> Quote associative</a>
  <a class="btn btn-outline-primary btn-sm" href="index.php?p=ricevuta-modulo"><i class="bi bi-receipt" aria-hidden="true"></i> Nuova ricevuta</a>
</div>
<?php endif; ?>

<form method="get" action="index.php" class="row g-2 align-items-end mb-3">
  <input type="hidden" name="p" value="contabilita">
  <div class="col-md-2 col-lg-1"><label class="form-label small" for="anno">Anno</label>
    <select class="form-select" id="anno" name="anno"><?php foreach (Contabilita::anni() as $a): ?><option<?= $a === $f['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2 col-lg-3"><label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" id="testo" name="testo" value="<?= $e($f['testo']) ?>" placeholder="Descrizione, controparte, documento…"></div>
  <div class="col-md-2"><label class="form-label small" for="tipo">Tipo</label>
    <select class="form-select" id="tipo" name="tipo"><option value="">Tutti</option>
      <?php foreach (Contabilita::TIPI as $k => $t): ?><option value="<?= $k ?>"<?= $k === $f['tipo'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
  <div class="col-md-2"><label class="form-label small" for="conto">Conto</label>
    <select class="form-select" id="conto" name="conto"><option value="0">Tutti</option>
      <?php foreach ($conti as $c): ?><option value="<?= (int) $c['id_conto'] ?>"<?= (int) $c['id_conto'] === $f['conto'] ? ' selected' : '' ?>><?= $e($c['nome']) ?></option><?php endforeach; ?></select></div>
  <div class="col-md-3"><label class="form-label small" for="voce">Voce del Modello D</label>
    <select class="form-select" id="voce" name="voce"><option value="">Tutte</option>
      <?php foreach (['entrata', 'uscita'] as $t): foreach (Contabilita::vociPerSezione($t) as $gruppo => $voci): ?>
      <optgroup label="<?= $e($gruppo) ?>"><?php foreach ($voci as $k => $testo): ?><option value="<?= $k ?>"<?= $k === $f['voce'] ? ' selected' : '' ?>><?= $e($testo) ?></option><?php endforeach; ?></optgroup>
      <?php endforeach; endforeach; ?></select></div>
  <div class="col-md-1"><button class="btn btn-secondary w-100" type="submit">Filtra</button></div>
</form>

<?php if ($movimenti === []): ?>
<div class="alert alert-light border text-center" data-gic="vuoto">Nessun movimento con questi filtri.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover table-sm align-middle" data-gic="prima-nota">
  <thead><tr><th>Data</th><th>Descrizione</th><th>Voce</th><th>Conto</th><th class="text-end">Entrate</th><th class="text-end">Uscite</th><th>Ricevuta</th></tr></thead>
  <tbody>
  <?php foreach ($movimenti as $m): $url = 'index.php?p=contabilita-movimento&id=' . rawurlencode($m['id_movimento']); ?>
    <tr data-movimento="<?= $e($m['id_movimento']) ?>">
      <td class="text-nowrap"><?php if ($contabile): ?><a class="text-decoration-none fw-semibold" href="<?= $e($url) ?>"><?= Viste::data($m['data']) ?></a><?php else: ?><?= Viste::data($m['data']) ?><?php endif; ?></td>
      <td><?= $e($m['descrizione']) ?><?php if ($m['controparte'] !== null || $m['label_socio'] !== null): ?><div class="small text-body-secondary"><?= $e($m['controparte'] ?? $m['label_socio']) ?></div><?php endif; ?></td>
      <td class="small"><?= $m['tipo'] === 'giroconto' ? '<span class="text-body-secondary">Giroconto</span>' : $e(Contabilita::nomeVoce($m['voce'])) ?></td>
      <td class="small text-nowrap"><?= $e($m['nome_conto']) ?><?= $m['tipo'] === 'giroconto' ? ' → ' . $e($m['nome_destinazione']) : '' ?></td>
      <td class="text-end text-nowrap text-success"><?= $m['tipo'] === 'entrata' ? Contabilita::euro($m['importo']) : '' ?></td>
      <td class="text-end text-nowrap text-danger"><?= $m['tipo'] === 'uscita' ? Contabilita::euro($m['importo']) : ($m['tipo'] === 'giroconto' ? '<span class="text-body-secondary">' . Contabilita::euro($m['importo']) . '</span>' : '') ?></td>
      <td class="small text-nowrap"><?php if ($m['id_ricevuta'] !== null && ($contabile || ($io !== null && (int) $m['id_socio'] === (int) $io))): ?><a href="index.php?p=ricevuta&amp;id=<?= $e(rawurlencode($m['id_ricevuta'])) ?>">n. <?= (int) $m['ricevuta_numero'] ?>/<?= (int) $m['ricevuta_anno'] ?></a><?php elseif ($m['id_ricevuta'] !== null): ?>n. <?= (int) $m['ricevuta_numero'] ?>/<?= (int) $m['ricevuta_anno'] ?><?php endif; ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr class="fw-semibold" data-gic="totali"><td colspan="4">Totale (<?= count($movimenti) ?> movimenti)</td>
    <td class="text-end text-success">€ <?= Contabilita::euro($entrate) ?></td><td class="text-end text-danger">€ <?= Contabilita::euro($uscite) ?></td><td></td></tr></tfoot>
</table>
</div>
<?php endif; ?>
