<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/iscritto.php
 *  Descrizione ..: L'iscrizione di un allievo a un corso: requisiti
 *                  (R-SCU-5), quota e pagamenti con ricevuta (R-SCU-7),
 *                  frequenza, esito e attestato. La vedono direttore e
 *                  istruttori; la modifica il direttore; i pagamenti li
 *                  registrano l'admin e il tesoriere.
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Il tesoriere vede la quota e registra il pagamento (R-TES-5).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$i = Scuola::iscritto($id);
if ($i === null) {
    throw new AuthEccezione('Iscrizione non trovata, o non segui questo corso.');
}
$corso = $i['corso'];
$gestisce = Scuola::puoGestire($corso);
$contabile = Permessi::isContabile();
$soloConti = !empty($i['solo_conti']);
$qui = 'index.php?p=iscritto&id=' . rawurlencode($id);
$errore = '';
$pag = ['data' => date('Y-m-d'), 'importo' => $i['da_pagare'] > 0 ? number_format($i['da_pagare'], 2, ',', '') : '', 'metodo' => '', 'id_conto' => '', 'intestatario' => '', 'codice_fiscale' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $post = array_filter($_POST, 'is_string');
    try {
        if ($azione === 'pagamento') {
            $pag = array_merge($pag, array_intersect_key($post, $pag));
            $ricevuta = Scuola::registraPagamento($i, $pag);
            Auth::messaggio('successo', 'Pagamento registrato in prima nota, con la sua ricevuta.');
            header('Location: index.php?p=ricevuta&id=' . rawurlencode($ricevuta));
            exit;
        }
        if ($azione === 'togli') {
            Scuola::eliminaIscritto($i);
            Auth::messaggio('successo', 'Iscrizione tolta.');
            header('Location: index.php?p=corso&id=' . rawurlencode($corso['id_corso']));
            exit;
        }
        Scuola::salvaIscritto($i, $post);
        Auth::messaggio('successo', 'Iscrizione salvata.');
        header('Location: ' . $qui);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$pagamenti = Scuola::pagamenti($id);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$v = static fn(string $c): string => $e($i[$c] ?? '');
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=corsi">Corsi</a> › <a href="index.php?p=corso&amp;id=<?= $e($corso['id_corso']) ?>"><?= $e($corso['titolo']) ?></a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1"><?= $e($i['nome']) ?>
      <?= $i['minore'] ? '<span class="badge text-bg-warning fs-6">minore</span>' : '' ?>
      <?= $i['esito'] !== null ? '<span class="badge text-bg-' . ($i['esito'] === 'idoneo' ? 'success' : 'secondary') . ' fs-6" data-gic="esito">' . $e(Scuola::ESITI[$i['esito']]) . '</span>' : '' ?></h1>
    <p class="small text-body-secondary mb-0">
      <?php if ($i['id_allievo'] !== null && Scuola::puoVedereAllievo($i['id_allievo'])): ?><a href="index.php?p=allievo&amp;id=<?= $v('id_allievo') ?>">scheda dell'allievo</a> · <?php endif; ?>
      <?php if ($i['id_socio'] !== null): ?>socio <?= $v('codice_socio') ?> · <?php endif; ?>
      iscritto il <?= $e(Csv::data($i['data_iscrizione'])) ?>
      <?= $i['data_nascita'] !== null ? ' · nato il ' . $e(Csv::data($i['data_nascita'])) : '' ?>
      <?= $i['telefono'] !== null ? ' · ' . $v('telefono') : '' ?><?= $i['email'] !== null ? ' · ' . $v('email') : '' ?>
      <?= $i['genitore'] !== null ? '<br>Genitore: ' . $v('genitore') . ($i['genitore_telefono'] !== null ? ' (' . $v('genitore_telefono') . ')' : '') : '' ?></p>
  </div>
  <?php if ($i['esito'] === 'idoneo' && $gestisce): ?><a class="btn btn-outline-secondary" href="index.php?p=attestato&amp;iscritto=<?= $e($id) ?>" target="_blank" data-gic="attestato"><i class="bi bi-award" aria-hidden="true"></i> Attestato</a><?php endif; ?>
</div>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<div class="row g-3 mb-4">
  <?php if (!$soloConti): ?>
  <div class="col-sm-4"><div class="card card-body"><div class="small text-body-secondary">Frequenza</div>
    <div class="fs-4" data-gic="frequenza"><?= $i['frequenza'] === null ? '—' : $i['frequenza'] . '%' ?></div>
    <div class="small"><?= (int) $i['presenze'] ?> presenze su <?= (int) $i['svolte'] ?> lezioni svolte · minimo <?= (int) $corso['presenze_minime'] ?>%</div></div></div>
  <?php endif; ?>
  <div class="col-sm-4"><div class="card card-body"><div class="small text-body-secondary">Quota</div>
    <div class="fs-4" data-gic="quota"><?= $i['quota'] === null ? '—' : '€ ' . Contabilita::euro($i['quota']) ?></div>
    <div class="small"><?= $i['da_pagare'] > 0 ? '<span class="text-danger">da pagare € ' . Contabilita::euro($i['da_pagare']) . '</span>' : ($i['quota'] !== null ? '<span class="text-success">pagata</span>' : '') ?></div></div></div>
  <?php if (!$soloConti): ?>
  <div class="col-sm-4"><div class="card card-body"><div class="small text-body-secondary">Requisiti</div>
    <?php if ($i['mancanti'] === []): ?><div class="fs-5 text-success" data-gic="requisiti-ok">Completi</div>
    <?php else: ?><ul class="small text-danger mb-0 ps-3" data-gic="requisiti-mancanti"><?php foreach ($i['mancanti'] as $m): ?><li><?= $e($m) ?></li><?php endforeach; ?></ul><?php endif; ?></div></div>
  <?php endif; ?>
</div>

<?php if ($gestisce): ?>
<form method="post" class="card card-body mb-4" style="max-width: 56rem">
  <?= Auth::campoToken() ?><input type="hidden" name="azione" value="salva">
  <h2 class="h5">Requisiti ed esito</h2>
  <p class="small text-body-secondary">Per ogni documento la data in cui è stato consegnato; per il certificato medico la data di scadenza. I file vanno nell'archivio, collegati all'allievo.</p>
  <div class="row g-3">
    <?php foreach (Scuola::REQUISITI as $c => $nome): if ($c === 'genitore_il' && !$i['minore'] && $i['genitore_il'] === null) { continue; } ?>
    <div class="col-6 col-md-4"><label class="form-label" for="<?= $c ?>"><?= $e($nome) ?><?= $c === 'certificato_scadenza' ? ' <span class="text-body-secondary">(scadenza)</span>' : '' ?></label>
      <input class="form-control" type="date" id="<?= $c ?>" name="<?= $c ?>" value="<?= $v($c) ?>"></div>
    <?php endforeach; ?>
    <div class="col-6 col-md-4"><label class="form-label" for="quota">Quota (€)</label><input class="form-control" id="quota" name="quota" inputmode="decimal" value="<?= $i['quota'] !== null ? $e(number_format((float) $i['quota'], 2, ',', '')) : '' ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label" for="ritirato">Ritirato il</label><input class="form-control" type="date" id="ritirato" name="ritirato_il" value="<?= $v('ritirato_il') ?>"></div>
    <div class="col-md-4"><label class="form-label" for="esito">Esito</label>
      <select class="form-select" id="esito" name="esito"><option value="">—</option>
        <?php foreach (Scuola::ESITI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $i['esito'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
      <div class="form-check mt-1"><input class="form-check-input" type="checkbox" id="forza" name="forza" value="1"><label class="form-check-label small" for="forza">idoneo anche se manca un requisito</label></div></div>
    <div class="col-12"><label class="form-label" for="note">Note</label><textarea class="form-control" id="note" name="note" rows="2"><?= $v('note') ?></textarea></div>
  </div>
  <div class="mt-3"><button class="btn btn-primary" type="submit">Salva</button></div>
</form>
<?php endif; ?>

<section class="mb-4" data-gic="pagamenti">
  <h2 class="h5">Pagamenti</h2>
  <?php if ($pagamenti === []): ?><p class="small text-body-secondary">Nessun pagamento registrato.</p><?php else: ?>
  <table class="table table-sm" style="max-width: 40rem"><thead><tr><th>Ricevuta</th><th>Data</th><th>Metodo</th><th class="text-end">Importo</th></tr></thead><tbody>
    <?php foreach ($pagamenti as $p): ?>
    <tr<?= $p['annullata'] ? ' class="text-decoration-line-through text-body-secondary"' : '' ?>>
      <td><?= $contabile ? '<a href="index.php?p=ricevuta&amp;id=' . $e($p['id_ricevuta']) . '">' . (int) $p['numero'] . '/' . (int) $p['anno'] . '</a>' : (int) $p['numero'] . '/' . (int) $p['anno'] ?></td>
      <td><?= $e(Csv::data($p['data'])) ?></td><td><?= $e(Contabilita::METODI[$p['metodo']] ?? $p['metodo']) ?></td><td class="text-end">€ <?= Contabilita::euro($p['importo']) ?></td></tr>
    <?php endforeach; ?></tbody></table>
  <?php endif; ?>
  <?php if ($contabile): ?>
  <details class="card card-body" style="max-width: 56rem"<?= $errore !== '' && ($_POST['azione'] ?? '') === 'pagamento' ? ' open' : '' ?>>
    <summary class="fw-semibold">Registra un pagamento</summary>
    <p class="small text-body-secondary mt-2">Entra in prima nota come entrata e genera la ricevuta «quota corso». <?= $i['minore'] ? 'L\'allievo è minore: la ricevuta va intestata al genitore che paga.' : '' ?></p>
    <form method="post" class="row g-3"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="pagamento">
      <div class="col-6 col-md-3"><label class="form-label" for="p-data">Data</label><input class="form-control" type="date" id="p-data" name="data" required value="<?= $e($pag['data']) ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label" for="p-importo">Importo (€)</label><input class="form-control" id="p-importo" name="importo" inputmode="decimal" required value="<?= $e($pag['importo']) ?>"></div>
      <div class="col-6 col-md-3"><label class="form-label" for="p-metodo">Metodo</label><select class="form-select" id="p-metodo" name="metodo" required><option value="">—</option>
        <?php foreach (Contabilita::METODI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $pag['metodo'] ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></div>
      <div class="col-6 col-md-3"><label class="form-label" for="p-conto">Conto</label><select class="form-select" id="p-conto" name="id_conto" required>
        <?php foreach (Contabilita::conti(true) as $c): ?><option value="<?= (int) $c['id_conto'] ?>"<?= (string) $c['id_conto'] === $pag['id_conto'] ? ' selected' : '' ?>><?= $e($c['nome']) ?></option><?php endforeach; ?></select></div>
      <div class="col-md-6"><label class="form-label" for="p-int">Intestata a</label><input class="form-control" id="p-int" name="intestatario" maxlength="200" value="<?= $e($pag['intestatario']) ?>" placeholder="<?= $e($i['minore'] && $i['genitore'] !== null ? $i['genitore'] : $i['nome']) ?>"></div>
      <div class="col-md-6"><label class="form-label" for="p-cf">Codice fiscale di chi paga</label><input class="form-control" id="p-cf" name="codice_fiscale" maxlength="16" value="<?= $e($pag['codice_fiscale']) ?>" placeholder="<?= $i['minore'] ? '' : $v('codice_fiscale') ?>"></div>
      <div class="col-12"><button class="btn btn-primary" type="submit">Registra e stampa la ricevuta</button></div>
    </form>
  </details>
  <?php endif; ?>
</section>

<?php if ($gestisce && (int) $i['presenze'] === 0 && $pagamenti === []): ?>
<details class="mb-4"><summary class="btn btn-outline-danger btn-sm">Togli dal corso</summary>
  <form method="post" class="card card-body mt-2" style="max-width: 24rem"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="togli">
    <p class="small mb-2">Solo per un'iscrizione sbagliata. Chi rinuncia si segna «ritirato».</p><button class="btn btn-danger btn-sm" type="submit">Togli l'iscrizione</button></form></details>
<?php endif; ?>
