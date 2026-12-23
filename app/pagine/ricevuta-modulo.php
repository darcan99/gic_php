<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/ricevuta-modulo.php
 *  Descrizione ..: Emissione di una ricevuta. Senza ?movimento registra
 *                  anche l'entrata nella prima nota; con ?movimento= la
 *                  ricevuta è per un'entrata già registrata.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Il collegamento porta alle impostazioni delle ricevute.
 *  0.28.0 2026-12-23  D.Candela  Anno della quota; rimando alla pagina delle quote.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$idMov = is_string($_GET['movimento'] ?? null) ? $_GET['movimento'] : null;
$mov = $idMov !== null ? Contabilita::movimento($idMov) : null;
if ($idMov !== null && ($mov === null || $mov['tipo'] !== 'entrata')) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Entrata non trovata. <a href="index.php?p=contabilita" class="alert-link">Torna alla prima nota</a></div>';
    return;
}
if ($mov !== null && $mov['id_ricevuta'] !== null) {
    header('Location: index.php?p=ricevuta&id=' . rawurlencode($mov['id_ricevuta']));
    exit;
}
$errore = '';
// Se la ricevuta di questa entrata è stata annullata, la nuova riparte dallo stesso anno di quota.
$annoQuota = $mov === null ? null : Db::valore('SELECT MAX(anno_quota) FROM ricevute WHERE id_movimento = ?', [$idMov]);
$v = ['anno_quota' => (string) ($annoQuota ?? substr($mov['data'] ?? date('Y-m-d'), 0, 4)), 'tipo' => 'quota', 'id_socio' => (string) ($mov['id_socio'] ?? ''), 'intestatario' => (string) ($mov['controparte'] ?? ''), 'codice_fiscale' => '',
      'indirizzo' => '', 'causale' => (string) ($mov['descrizione'] ?? ''), 'data' => date('Y-m-d'), 'importo' => '', 'id_conto' => '1',
      'metodo' => (string) ($mov['metodo'] ?? ''), 'voce' => ''];
if ($mov !== null) {
    $v['tipo'] = match ($mov['voce']) { 'E-A4' => 'liberalita', 'E-A1' => 'quota', default => 'corso' };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $id = Ricevute::emetti($_POST, $idMov);
        $r = Ricevute::scheda($id);
        Auth::messaggio('successo', "Ricevuta n. {$r['numero']}/{$r['anno']} emessa" . ($idMov === null ? ' e entrata registrata nella prima nota.' : '.'));
        header('Location: index.php?p=ricevuta&id=' . rawurlencode($id));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $v = array_merge($v, array_intersect_key(array_map(static fn($x) => is_string($x) ? $x : '', $_POST), $v));
    }
}

$e = [Viste::class, 'esc'];
$imp = Ricevute::impostazioni();
$soci = Db::righe('SELECT id_socio, label_socio, attivo FROM soci ORDER BY attivo DESC, label_socio');
$sel = static fn($a, $b): string => (string) $a === (string) $b ? ' selected' : '';
$anno = (int) substr($mov['data'] ?? $v['data'], 0, 4);
$regola = $imp['regime_bollo'] === 'esente'
    ? 'Esente da bollo: sulla ricevuta si stampa «' . $imp['dicitura_esenzione'] . '»'
    : 'Sopra € ' . Contabilita::euro($imp['soglia_bollo']) . ' la ricevuta porta il bollo da € ' . Contabilita::euro($imp['importo_bollo'])
      . (trim((string) $imp['bollo_virtuale']) !== '' ? ' assolto in modo virtuale.' : ' (marca da applicare sull\'originale).');
?>
<nav class="small mb-2"><a href="index.php?p=contabilita">Contabilità</a> › <a href="index.php?p=ricevute">Ricevute</a></nav>
<h1 class="h3 mb-1">Nuova ricevuta</h1>
<p class="text-secondary small mb-3" data-gic="prossimo">Sarà la n. <b><?= Ricevute::prossimoNumero($anno) ?>/<?= $anno ?></b> se la data resta nel <?= $anno ?>. <?= $e($regola) ?>
  <a href="index.php?p=contabilita-impostazioni">Cambia le impostazioni</a>.</p>
<?php if ($mov === null): ?><p class="small">Per le quote annuali c'è <a href="index.php?p=quote">Quote associative</a>: si incassano tutte insieme, senza riscrivere importo e causale.</p><?php endif; ?>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<form method="post" action="index.php?p=ricevuta-modulo<?= $idMov !== null ? '&amp;movimento=' . $e(rawurlencode($idMov)) : '' ?>" class="card card-body" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <fieldset class="mb-3"><legend class="form-label fs-6">Tipo</legend>
    <?php foreach (Ricevute::TIPI as $k => $t): ?>
    <div class="form-check form-check-inline"><input class="form-check-input" type="radio" name="tipo" id="tipo-<?= $k ?>" value="<?= $k ?>"<?= $v['tipo'] === $k ? ' checked' : '' ?>>
      <label class="form-check-label" for="tipo-<?= $k ?>"><?= $t ?></label></div>
    <?php endforeach; ?>
  </fieldset>
  <div class="row g-3">
    <div class="col-sm-6"><label class="form-label" for="id_socio">Socio</label>
      <select class="form-select" id="id_socio" name="id_socio"><option value="">— non è un socio —</option>
        <?php foreach ($soci as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= $sel($s['id_socio'], $v['id_socio']) ?>><?= $e($s['label_socio']) ?><?= $s['attivo'] ? '' : ' (non attivo)' ?></option><?php endforeach; ?>
      </select><div class="form-text">Obbligatorio per una quota associativa.</div></div>
    <div class="col-sm-6"><label class="form-label" for="intestatario">Ricevuta da</label>
      <input class="form-control" id="intestatario" name="intestatario" maxlength="200" value="<?= $e($v['intestatario']) ?>">
      <div class="form-text">Vuoto: si usano nome, codice fiscale e indirizzo del socio scelto.</div></div>
    <div class="col-sm-5"><label class="form-label" for="codice_fiscale">Codice fiscale</label>
      <input class="form-control text-uppercase" id="codice_fiscale" name="codice_fiscale" maxlength="16" value="<?= $e($v['codice_fiscale']) ?>">
      <div class="form-text">Serve a chi dona per detrarre o dedurre l'erogazione.</div></div>
    <div class="col-sm-7"><label class="form-label" for="indirizzo">Indirizzo</label>
      <input class="form-control" id="indirizzo" name="indirizzo" maxlength="255" value="<?= $e($v['indirizzo']) ?>"></div>
    <div class="col-sm-3"><label class="form-label" for="anno_quota">Quota dell'anno</label>
      <input class="form-control" id="anno_quota" name="anno_quota" inputmode="numeric" maxlength="4" value="<?= $e($v['anno_quota']) ?>"><div class="form-text">Solo per le quote.</div></div>
    <div class="col-sm-9"><label class="form-label" for="causale">Causale</label>
      <input class="form-control" id="causale" name="causale" maxlength="255" required value="<?= $e($v['causale']) ?>" placeholder="Es. Quota associativa anno <?= date('Y') ?>"></div>
    <?php if ($mov !== null): ?>
    <div class="col-12"><div class="alert alert-light border mb-0" data-gic="entrata">Entrata del <b><?= Viste::data($mov['data']) ?></b> · <b>€ <?= Contabilita::euro($mov['importo']) ?></b>
      · <?= $e($mov['nome_conto']) ?> · <?= $e(Contabilita::nomeVoce($mov['voce'])) ?>. Data e importo della ricevuta sono questi.</div></div>
    <?php else: ?>
    <div class="col-sm-4"><label class="form-label" for="data">Data</label>
      <input class="form-control" type="date" id="data" name="data" required max="<?= date('Y-m-d') ?>" value="<?= $e($v['data']) ?>"></div>
    <div class="col-sm-4"><label class="form-label" for="importo">Importo (€)</label>
      <input class="form-control text-end" id="importo" name="importo" inputmode="decimal" required placeholder="0,00" value="<?= $e($v['importo']) ?>"></div>
    <div class="col-sm-4"><label class="form-label" for="id_conto">Incassato su</label>
      <select class="form-select" id="id_conto" name="id_conto"><?php foreach (Contabilita::conti(true) as $c): ?><option value="<?= (int) $c['id_conto'] ?>"<?= $sel($c['id_conto'], $v['id_conto']) ?>><?= $e($c['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="col-12"><label class="form-label" for="voce">Voce del rendiconto</label>
      <select class="form-select" id="voce" name="voce"><option value="">Secondo il tipo: quota → A1, erogazione liberale → A4, corso → A3 (socio) o A7 (non socio)</option>
        <?php foreach (Contabilita::vociPerSezione('entrata') as $gruppo => $voci): ?>
        <optgroup label="<?= $e($gruppo) ?>"><?php foreach ($voci as $k => $testo): ?><option value="<?= $k ?>"<?= $sel($k, $v['voce']) ?>><?= $e($testo) ?></option><?php endforeach; ?></optgroup>
        <?php endforeach; ?></select></div>
    <?php endif; ?>
    <?php if ($mov === null || $mov['metodo'] === null): ?>
    <div class="col-sm-6"><label class="form-label" for="metodo">Pagata con</label>
      <select class="form-select" id="metodo" name="metodo" required><option value="">Scegli…</option>
        <?php foreach (Contabilita::METODI as $k => $t): ?><option value="<?= $k ?>"<?= $sel($k, $v['metodo']) ?>><?= $t ?></option><?php endforeach; ?></select>
      <div class="form-text">Per le erogazioni liberali le agevolazioni fiscali richiedono di norma un pagamento tracciabile (non in contanti).</div></div>
    <?php endif; ?>
  </div>
  <p class="small text-body-secondary mt-3 mb-2">Una ricevuta emessa non si modifica né si cancella: se è sbagliata si annulla, e il suo numero resta nel registro.</p>
  <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Emetti la ricevuta</button>
    <a class="btn btn-link" href="<?= $idMov !== null ? 'index.php?p=contabilita-movimento&amp;id=' . $e(rawurlencode($idMov)) : 'index.php?p=ricevute' ?>">Annulla</a></div>
</form>
