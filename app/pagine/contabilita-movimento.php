<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-movimento.php
 *  Descrizione ..: Un movimento della prima nota: ?tipo=entrata|uscita|
 *                  giroconto per uno nuovo, ?id= per vederlo e correggerlo.
 *                  Dalla scheda di un'entrata si emette la ricevuta.
 *  Versione .....: 0.11.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.11.0 2026-12-17  D.Candela  Collegamento alla nota spese di un rimborso. Articoli pagati dall'uscita.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$m = $id !== null ? Contabilita::movimento($id) : null;
if ($id !== null && $m === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Movimento non trovato. <a href="index.php?p=contabilita" class="alert-link">Torna alla prima nota</a></div>';
    return;
}
$tipo = $m['tipo'] ?? (is_string($_GET['tipo'] ?? null) && isset(Contabilita::TIPI[$_GET['tipo']]) ? $_GET['tipo'] : 'entrata');
$errore = '';
$v = $m ?? ['data' => date('Y-m-d'), 'importo' => '', 'voce' => '', 'id_conto' => '', 'id_conto_destinazione' => '', 'descrizione' => '',
            'controparte' => '', 'id_socio' => '', 'metodo' => '', 'documento' => '', 'note' => ''];
if ($m !== null) {
    $v['importo'] = Contabilita::euro($m['importo']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['azione'] ?? '') === 'elimina') {
            Contabilita::eliminaMovimento((string) $id);
            Auth::messaggio('successo', 'Movimento eliminato.');
            header('Location: index.php?p=contabilita&anno=' . substr((string) $m['data'], 0, 4));
            exit;
        }
        $nuovo = Contabilita::salvaMovimento($id, ['tipo' => $tipo] + $_POST);
        Auth::messaggio('successo', $id === null ? 'Movimento registrato.' : 'Movimento aggiornato.');
        header('Location: ' . (($_POST['dopo'] ?? '') === 'altro'
            ? 'index.php?p=contabilita-movimento&tipo=' . $tipo
            : 'index.php?p=contabilita-movimento&id=' . rawurlencode($nuovo)));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $v = array_merge($v, array_intersect_key($_POST, $v));
    }
}

$e = [Viste::class, 'esc'];
$conti = Contabilita::conti();
$soci = Db::righe('SELECT id_socio, label_socio, attivo FROM soci ORDER BY attivo DESC, label_socio');
$titoli = ['entrata' => 'Entrata', 'uscita' => 'Uscita', 'giroconto' => 'Giroconto'];
$sel = static fn($a, $b): string => (string) $a === (string) $b ? ' selected' : '';
$ricevuta = $m !== null && $m['id_ricevuta'] !== null;
?>
<nav class="small mb-2"><a href="index.php?p=contabilita&amp;anno=<?= $e(substr((string) $v['data'], 0, 4)) ?>">Contabilità</a></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Nuova ' . mb_strtolower($titoli[$tipo]) . ($tipo === 'giroconto' ? '' : '') : $titoli[$tipo] . ' del ' . Viste::data($m['data']) ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<?php if ($m !== null && $tipo === 'entrata'): ?>
<div class="alert <?= $ricevuta ? 'alert-light border' : 'alert-info' ?> d-flex flex-wrap align-items-center gap-2" data-gic="ricevuta">
  <?php if ($ricevuta): ?>
  <i class="bi bi-receipt" aria-hidden="true"></i> Ricevuta <a href="index.php?p=ricevuta&amp;id=<?= $e(rawurlencode($m['id_ricevuta'])) ?>">n. <?= (int) $m['ricevuta_numero'] ?>/<?= (int) $m['ricevuta_anno'] ?></a>:
  data, importo e tipo restano quelli della ricevuta.
  <?php else: ?>
  Nessuna ricevuta per questa entrata.
  <a class="btn btn-sm btn-primary ms-auto" href="index.php?p=ricevuta-modulo&amp;movimento=<?= $e(rawurlencode($id)) ?>" data-gic="emetti"><i class="bi bi-receipt" aria-hidden="true"></i> Emetti ricevuta</a>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($m !== null && ($nota = Rimborsi::notaDi('id_movimento', $id)) !== null): ?>
<div class="alert alert-light border" data-gic="nota-spese"><i class="bi bi-receipt-cutoff" aria-hidden="true"></i> Rimborso della
  <a href="index.php?p=rimborso&amp;id=<?= $e(rawurlencode($nota['id_nota'])) ?>">nota spese di <?= $e($nota['nome_socio']) ?> del <?= Viste::data($nota['data']) ?></a>: data, importo e conto si cambiano dalla nota.</div>
<?php endif; ?>
<?php if ($m !== null && ($articoli = Db::righe('SELECT codice_articolo FROM materiale WHERE id_movimento_acquisto = ? ORDER BY codice_articolo', [$id])) !== []): ?>
<div class="alert alert-light border" data-gic="articoli-acquistati"><i class="bi bi-box-seam" aria-hidden="true"></i> Ha pagato in magazzino:
  <?php foreach ($articoli as $i => $x): ?><?= $i ? ', ' : '' ?><a href="index.php?p=articolo&amp;codice=<?= $e(rawurlencode($x['codice_articolo'])) ?>"><?= $e($x['codice_articolo']) ?></a><?php endforeach; ?></div>
<?php endif; ?>

<form method="post" action="index.php?p=contabilita-movimento&amp;<?= $id !== null ? 'id=' . $e(rawurlencode($id)) : 'tipo=' . $tipo ?>" class="card card-body mb-3" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true">Salva</button>
  <div class="row g-3">
    <div class="col-sm-4"><label class="form-label" for="data">Data</label>
      <input class="form-control" type="date" id="data" name="data" required value="<?= $e($v['data']) ?>"<?= $ricevuta ? ' readonly' : '' ?>></div>
    <div class="col-sm-4"><label class="form-label" for="importo">Importo (€)</label>
      <input class="form-control text-end" id="importo" name="importo" inputmode="decimal" required placeholder="0,00" value="<?= $e($v['importo']) ?>"<?= $ricevuta ? ' readonly' : '' ?>></div>
    <div class="col-sm-4"><label class="form-label" for="id_conto"><?= $tipo === 'giroconto' ? 'Dal conto' : 'Conto' ?></label>
      <select class="form-select" id="id_conto" name="id_conto" required>
        <?php foreach ($conti as $c): if (!$c['attivo'] && (string) $c['id_conto'] !== (string) $v['id_conto']) { continue; } ?>
        <option value="<?= (int) $c['id_conto'] ?>"<?= $sel($c['id_conto'], $v['id_conto']) ?>><?= $e($c['nome']) ?></option><?php endforeach; ?>
      </select></div>
    <?php if ($tipo === 'giroconto'): ?>
    <div class="col-sm-4 offset-sm-8"><label class="form-label" for="id_conto_destinazione">Al conto</label>
      <select class="form-select" id="id_conto_destinazione" name="id_conto_destinazione" required><option value="">Scegli…</option>
        <?php foreach ($conti as $c): if (!$c['attivo'] && (string) $c['id_conto'] !== (string) $v['id_conto_destinazione']) { continue; } ?>
        <option value="<?= (int) $c['id_conto'] ?>"<?= $sel($c['id_conto'], $v['id_conto_destinazione']) ?>><?= $e($c['nome']) ?></option><?php endforeach; ?>
      </select>
      <div class="form-text">Versamento in banca, prelievo per la cassa: non è né entrata né uscita.</div></div>
    <?php else: ?>
    <div class="col-12"><label class="form-label" for="voce">Voce del rendiconto (Modello D)</label>
      <select class="form-select" id="voce" name="voce" required><option value="">Scegli…</option>
        <?php foreach (Contabilita::vociPerSezione($tipo) as $gruppo => $voci): ?>
        <optgroup label="<?= $e($gruppo) ?>"><?php foreach ($voci as $k => $testo): ?><option value="<?= $k ?>"<?= $sel($k, $v['voce']) ?>><?= $e($testo) ?></option><?php endforeach; ?></optgroup>
        <?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="col-12"><label class="form-label" for="descrizione">Descrizione</label>
      <input class="form-control" id="descrizione" name="descrizione" maxlength="255" required value="<?= $e($v['descrizione']) ?>"
             placeholder="<?= $tipo === 'uscita' ? 'Es. Acquisto corde per il corso' : ($tipo === 'entrata' ? 'Es. Quota associativa 2027' : 'Es. Versamento contanti in banca') ?>"></div>
    <?php if ($tipo !== 'giroconto'): ?>
    <div class="col-sm-6"><label class="form-label" for="controparte"><?= $tipo === 'entrata' ? 'Da chi' : 'A chi' ?></label>
      <input class="form-control" id="controparte" name="controparte" maxlength="200" value="<?= $e($v['controparte']) ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="id_socio">Socio</label>
      <select class="form-select" id="id_socio" name="id_socio"><option value="">—</option>
        <?php foreach ($soci as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= $sel($s['id_socio'], $v['id_socio']) ?>><?= $e($s['label_socio']) ?><?= $s['attivo'] ? '' : ' (non attivo)' ?></option><?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="col-sm-6"><label class="form-label" for="metodo">Mezzo di pagamento</label>
      <select class="form-select" id="metodo" name="metodo"><option value="">—</option>
        <?php foreach (Contabilita::METODI as $k => $t): ?><option value="<?= $k ?>"<?= $sel($k, $v['metodo']) ?>><?= $t ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-sm-6"><label class="form-label" for="documento">Documento</label>
      <input class="form-control" id="documento" name="documento" maxlength="100" value="<?= $e($v['documento']) ?>" placeholder="N. fattura, scontrino, CRO…"></div>
    <div class="col-12"><label class="form-label" for="note">Note</label>
      <textarea class="form-control" id="note" name="note" rows="2"><?= $e($v['note']) ?></textarea></div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <button class="btn btn-primary" type="submit" name="dopo" value="scheda">Salva</button>
    <?php if ($id === null): ?><button class="btn btn-outline-primary" type="submit" name="dopo" value="altro">Salva e registra un altro</button><?php endif; ?>
    <a class="btn btn-link" href="index.php?p=contabilita">Annulla</a>
  </div>
</form>

<?php if ($m !== null): ?>
<p class="small text-body-secondary">Registrato il <?= $e(Testo::dataOra($m['creato_il'])) ?> · ultima modifica <?= $e(Testo::dataOra($m['modificato_il'])) ?></p>
<?php if (!$ricevuta): ?>
<details class="mb-3">
  <summary class="btn btn-sm btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
  <form method="post" action="index.php?p=contabilita-movimento&amp;id=<?= $e(rawurlencode($id)) ?>" class="mt-2">
    <?= Auth::campoToken() ?><input type="hidden" name="azione" value="elimina">
    <span class="small me-2">Il movimento sparisce dalla prima nota e dal rendiconto.</span>
    <button class="btn btn-sm btn-danger" type="submit">Elimina definitivamente</button>
  </form>
</details>
<?php endif; ?>
<?php endif; ?>
