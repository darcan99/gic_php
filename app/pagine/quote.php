<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/quote.php
 *  Descrizione ..: Quote associative dell'anno: chi ha pagato, chi no, e
 *                  l'incasso di più quote insieme con le ricevute (R-QUO-3).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiContabile();
$errore = '';
$corrente = (int) date('Y');
try {
    $anno = Quote::anno($_GET['anno'] ?? '', $corrente);
} catch (RegolaEccezione) {
    $anno = $corrente;
}
$scelti = [];
$importi = [];
$v = ['data' => date('Y-m-d'), 'id_conto' => '', 'metodo' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $scelti = is_array($_POST['soci'] ?? null) ? $_POST['soci'] : [];
    $importi = is_array($_POST['importo'] ?? null) ? $_POST['importo'] : [];
    foreach (array_keys($v) as $k) {
        $v[$k] = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    }
    try {
        if (($_POST['completo'] ?? '') !== '1') {
            // PHP taglia i moduli oltre max_input_vars senza dirlo: l'ultimo campo fa da testimone.
            throw new RegolaEccezione('Il modulo è arrivato incompleto: niente è stato registrato. Riprova con meno soci.');
        }
        $fatte = Quote::incassa($anno, $scelti, $importi, $v);
        $prima = Ricevute::scheda($fatte[0]);
        $ultima = Ricevute::scheda($fatte[count($fatte) - 1]);
        Auth::messaggio('successo', count($fatte) === 1
            ? "Quota incassata: ricevuta n. {$prima['numero']}/{$prima['anno']}."
            : count($fatte) . " quote incassate: ricevute dalla n. {$prima['numero']} alla n. {$ultima['numero']}/{$ultima['anno']}.");
        header('Location: index.php?p=quote&anno=' . $anno);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$elenco = Quote::elenco($anno);
$conta = array_count_values(array_column($elenco, 'stato')) + array_fill_keys(array_keys(Quote::STATI), 0);
$incassato = array_sum(array_map(static fn(array $s): float => array_sum(array_map('floatval', array_column($s['ricevute'], 'importo'))), $elenco));
$daImpostare = array_unique(array_column(array_filter($elenco, static fn(array $s): bool => $s['stato'] === 'da_pagare' && $s['quota'] === null), 'tipologia'));
$colore = ['da_pagare' => 'text-bg-warning', 'pagata' => 'text-bg-success', 'senza_ricevuta' => 'text-bg-info', 'non_dovuta' => 'text-bg-light border'];
$e = [Viste::class, 'esc'];
$sel = static fn($a, $b): string => (string) $a === (string) $b ? ' selected' : '';
?>
<nav class="small mb-2"><a href="index.php?p=contabilita">Contabilità</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h1 class="h3 mb-0">Quote associative <?= $anno ?></h1>
  <div class="d-flex flex-wrap gap-2"><?= Stampa::pulsante('elenco-stampa', ['cosa' => 'quote', 'anno' => $anno]) ?>
  <div class="btn-group" role="group" aria-label="Anno">
    <a class="btn btn-sm btn-outline-secondary" href="index.php?p=quote&amp;anno=<?= $anno - 1 ?>"><i class="bi bi-chevron-left" aria-hidden="true"></i> <?= $anno - 1 ?></a>
    <?php if ($anno <= $corrente): ?><a class="btn btn-sm btn-outline-secondary" href="index.php?p=quote&amp;anno=<?= $anno + 1 ?>"><?= $anno + 1 ?> <i class="bi bi-chevron-right" aria-hidden="true"></i></a><?php endif; ?>
  </div></div>
</div>
<p data-gic="conteggi"><strong><?= $conta['pagata'] ?></strong> pagate (€ <?= Contabilita::euro($incassato) ?>) · <strong><?= $conta['da_pagare'] ?></strong> da pagare<?= $conta['non_dovuta'] > 0 ? ' · ' . $conta['non_dovuta'] . ' non dovute' : '' ?>
  <?= $conta['senza_ricevuta'] > 0 ? ' · ' . $conta['senza_ricevuta'] . ' senza ricevuta' : '' ?></p>

<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($daImpostare !== []): ?>
<div class="alert alert-warning" data-gic="da-impostare">Manca l'importo della quota per: <?= $e(implode(', ', array_filter($daImpostare)) ?: 'soci senza tipologia') ?>.
  <a class="alert-link" href="index.php?p=associazione#tipologie">Impostalo una volta</a> e si compila da sé per tutti.</div>
<?php endif; ?>

<?php if ($elenco === []): ?>
<p class="text-body-secondary">Nessun socio per il <?= $anno ?>.</p>
<?php else: ?>
<form method="post" action="index.php?p=quote&amp;anno=<?= $anno ?>" style="max-width: 60rem" data-gic="quote">
  <?= Auth::campoToken() ?>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th style="width: 2.5rem"><span class="visually-hidden">Ha pagato</span></th><th>Socio</th><th>Tipologia</th><th style="width: 8rem" class="text-end">Quota (€)</th><th>Situazione</th></tr></thead>
    <tbody>
    <?php foreach ($elenco as $s): $id = (int) $s['id_socio']; $aperta = $s['stato'] === 'da_pagare'; ?>
      <tr data-socio="<?= $id ?>" data-stato="<?= $s['stato'] ?>">
        <td><?php if ($aperta): ?><input class="form-check-input" type="checkbox" name="soci[]" value="<?= $id ?>" id="q-<?= $id ?>"<?= in_array((string) $id, $scelti, true) ? ' checked' : '' ?>><?php endif; ?></td>
        <td><?php if ($aperta): ?><label for="q-<?= $id ?>"><?= $e($s['label_socio']) ?></label><?php else: ?><?= $e($s['label_socio']) ?><?php endif; ?><?= $s['attivo'] ? '' : ' <span class="badge text-bg-secondary">non attivo</span>' ?></td>
        <td><?= $e($s['tipologia']) ?: '—' ?></td>
        <td class="text-end"><?php if ($aperta): ?><input class="form-control form-control-sm text-end" name="importo[<?= $id ?>]" inputmode="decimal" aria-label="Quota di <?= $e($s['label_socio']) ?>"
              value="<?= $e(is_string($importi[$id] ?? null) ? $importi[$id] : ($s['quota'] !== null ? Contabilita::euro($s['quota']) : '')) ?>"><?php
            elseif ($s['ricevute'] !== []): ?><?= Contabilita::euro(array_sum(array_map('floatval', array_column($s['ricevute'], 'importo')))) ?><?php else: ?>—<?php endif; ?></td>
        <td><span class="badge <?= $colore[$s['stato']] ?>"><?= Quote::STATI[$s['stato']] ?></span>
          <?php foreach ($s['ricevute'] as $r): ?><a class="small" href="index.php?p=ricevuta&amp;id=<?= $e(rawurlencode($r['id_ricevuta'])) ?>">n. <?= (int) $r['numero'] ?>/<?= (int) $r['anno'] ?></a> <?php endforeach; ?>
          <?php if ($s['stato'] === 'senza_ricevuta'): ?><a class="small" href="index.php?p=ricevuta-modulo&amp;movimento=<?= $e(rawurlencode($s['id_movimento'])) ?>">Emetti la ricevuta</a><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($conta['da_pagare'] > 0): ?>
  <div class="card card-body">
    <p class="small mb-2">Spunta chi ha pagato. Ogni socio ha la sua ricevuta e la sua entrata nella prima nota. Chi ha pagato in un altro modo o in un altro giorno si registra a parte.</p>
    <div class="row g-2 align-items-end">
      <div class="col-sm-3"><label class="form-label small" for="data">Pagate il</label><input class="form-control" type="date" id="data" name="data" required max="<?= date('Y-m-d') ?>" value="<?= $e($v['data']) ?>"></div>
      <div class="col-sm-3"><label class="form-label small" for="metodo">Con</label><select class="form-select" id="metodo" name="metodo" required><option value="">Scegli…</option>
        <?php foreach (Contabilita::METODI as $k => $t): ?><option value="<?= $k ?>"<?= $sel($k, $v['metodo']) ?>><?= $t ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-3"><label class="form-label small" for="id_conto">Incassate su</label><select class="form-select" id="id_conto" name="id_conto">
        <?php foreach (Contabilita::conti(true) as $c): ?><option value="<?= (int) $c['id_conto'] ?>"<?= $sel($c['id_conto'], $v['id_conto']) ?>><?= $e($c['nome']) ?></option><?php endforeach; ?></select></div>
      <div class="col-sm-3"><button class="btn btn-primary w-100" type="submit">Incassa</button></div>
    </div>
    <p class="small text-body-secondary mt-2 mb-0" data-gic="scelti" aria-live="polite"></p>
  </div>
  <input type="hidden" name="completo" value="1">
  <script src="assets/js/quote.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
  <?php endif; ?>
</form>
<?php endif; ?>
