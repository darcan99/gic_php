<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/documento-modulo.php
 *  Descrizione ..: Carica, modifica o elimina un documento dell'archivio
 *                  (R-ARCH-4/5). L'admin sceglie cartella, visibilità e
 *                  collegamento; il socio carica solo sulla propria scheda.
 *                  Se cambiano cartella, anno o titolo, il file si sposta.
 *  Versione .....: 0.20.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 *  0.20.0 2026-12-17  D.Candela  Il direttore di un corso carica documenti sul corso e sui suoi allievi.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$admin = Permessi::isAdmin();
$io = Auth::utente();
$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$doc = null;
$sGet = static fn(string $c): string => is_string($_GET[$c] ?? null) ? $_GET[$c] : '';
$scuolaRif = !$admin && $id === null && in_array($sGet('rif_tipo'), ['corso', 'allievo'], true) && Scuola::puoGestireRif($sGet('rif_tipo'), $sGet('rif_id'));
if ($id !== null) {
    $doc = Archivio::documento($id);
    if ($doc === null || !Archivio::puoModificare($doc)) {
        throw new AuthEccezione('Documento non trovato o non modificabile da te.');
    }
} elseif (!$admin && !$scuolaRif && ($io['id_socio'] ?? null) === null) {
    throw new AuthEccezione('La tua utenza non è collegata a un socio: chiedi a un amministratore di caricare il documento.');
}
$cartelle = Archivio::cartelle();
$s = static fn(string $c): string => is_string($_GET[$c] ?? null) ? $_GET[$c] : '';
$campi = $doc !== null ? [
    'titolo' => $doc['titolo'], 'id_cartella' => (string) $doc['id_cartella'], 'anno' => (string) $doc['anno'], 'data_documento' => (string) $doc['data_documento'],
    'descrizione' => (string) $doc['descrizione'], 'visibilita' => $doc['visibilita'], 'collegamento' => (string) $doc['collegamento'],
    'rif_tipo' => (string) $doc['rif_tipo'], 'rif_id' => (string) $doc['rif_id'],
] : [
    'titolo' => '', 'id_cartella' => $s('cartella'), 'anno' => '', 'data_documento' => '', 'descrizione' => '', 'visibilita' => '', 'collegamento' => '',
    'rif_tipo' => $admin || $scuolaRif ? $s('rif_tipo') : 'socio', 'rif_id' => $admin || $scuolaRif ? $s('rif_id') : (string) ($io['id_socio'] ?? ''),
];
if (!isset(Archivio::RIFERIMENTI[$campi['rif_tipo']])) {
    $campi['rif_tipo'] = $campi['rif_id'] = '';
}
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $c) {
        if (is_string($_POST[$c] ?? null)) {
            $campi[$c] = $_POST[$c];
        }
    }
    if ($admin && ($_POST['scollega'] ?? '') === '1') {
        $campi['rif_tipo'] = $campi['rif_id'] = '';
    }
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $id !== null) {
            Archivio::elimina($id);
            Auth::messaggio('successo', 'Documento eliminato, con il suo file.');
            $dopo = $doc['rif_tipo'] !== null ? Archivio::urlRiferimento($doc['rif_tipo'], $doc['rif_id']) : 'index.php?p=archivio&cartella=' . (int) $doc['id_cartella'];
        } else {
            $nuovo = Archivio::salva($id, $campi, is_array($_FILES['file'] ?? null) ? $_FILES['file'] : null);
            $d = Archivio::documento($nuovo);
            Auth::messaggio('successo', $id === null ? 'Documento caricato.' : 'Documento salvato.');
            $dopo = $d['rif_tipo'] !== null ? Archivio::urlRiferimento($d['rif_tipo'], $d['rif_id']) : 'index.php?p=archivio&cartella=' . (int) $d['id_cartella'];
        }
        header('Location: ' . $dopo);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$rifNome = $campi['rif_tipo'] !== '' ? Archivio::nomeRiferimento($campi['rif_tipo'], $campi['rif_id']) : null;
$indietro = $campi['rif_tipo'] !== '' && $rifNome !== null ? Archivio::urlRiferimento($campi['rif_tipo'], $campi['rif_id']) : 'index.php?p=archivio';
$accetta = implode(',', array_map(static fn(string $x): string => '.' . $x, array_keys(Archivio::ESTENSIONI)));
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=archivio">Archivio</a></nav>
<h1 class="h3 mb-3"><?= $doc === null ? 'Carica un documento' : 'Modifica documento' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<form method="post" enctype="multipart/form-data" class="card card-body mb-4" style="max-width: 52rem">
  <?= Auth::campoToken() ?>
  <input type="hidden" name="azione" value="salva">
  <input type="hidden" name="rif_tipo" value="<?= $e($campi['rif_tipo']) ?>"><input type="hidden" name="rif_id" value="<?= $e($campi['rif_id']) ?>">
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label" for="titolo">Titolo</label>
      <input class="form-control" id="titolo" name="titolo" required maxlength="200" value="<?= $e($campi['titolo']) ?>" placeholder="Es. Verbale dell'assemblea ordinaria, Certificato medico 2026">
      <div class="form-text">Dà anche il nome al file sul server.</div></div>
    <div class="col-md-4"><label class="form-label" for="cartella">Cartella</label>
      <select class="form-select" id="cartella" name="id_cartella" required><option value="">—</option>
        <?php foreach ($cartelle as $c): ?><option value="<?= (int) $c['id_cartella'] ?>"<?= (string) $c['id_cartella'] === $campi['id_cartella'] ? ' selected' : '' ?>><?= $e($c['nome']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-6 col-md-4"><label class="form-label" for="data">Data del documento</label>
      <input class="form-control" type="date" id="data" name="data_documento" value="<?= $e($campi['data_documento']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="anno">Anno</label>
      <input class="form-control" id="anno" name="anno" inputmode="numeric" maxlength="4" value="<?= $e($campi['anno']) ?>" placeholder="dalla data">
      <div class="form-text">Vuoto: l'anno della data, o quello in corso.</div></div>
    <?php if ($admin || ($campi['rif_tipo'] === 'corso')): ?>
    <div class="col-md-5"><label class="form-label" for="visibilita">Chi lo vede</label>
      <select class="form-select" id="visibilita" name="visibilita"><option value="">Come la cartella</option>
        <?php foreach (Archivio::VISIBILITA as $k => $l): ?><option value="<?= $k ?>"<?= $k === $campi['visibilita'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select>
      <div class="form-text">Collegato a un socio o a un allievo: solo gli admin e chi ne ha titolo.</div></div>
    <?php endif; ?>
    <div class="col-12"><label class="form-label" for="file">File<?= $doc !== null && $doc['file_percorso'] !== null ? ' (sceglilo solo per sostituire quello attuale)' : '' ?></label>
      <input class="form-control" type="file" id="file" name="file" accept="<?= $e($accetta) ?>">
      <div class="form-text">Al massimo <?= $e(Archivio::peso(Archivio::maxByte())) ?>. PDF, immagini, testi e fogli di calcolo, ZIP/7z, rilievi e tracce (DXF, KML, GPX, Therion, Compass, Visual Topo).
        <?php if ($doc !== null && $doc['file_percorso'] !== null): ?><br>Attuale: <a href="index.php?p=documento-file&amp;id=<?= $e($doc['id_documento']) ?>" target="_blank" rel="noopener"><?= $e($doc['nome_originale']) ?></a> · <?= $e(Archivio::peso((int) $doc['dimensione'])) ?><?php endif; ?></div></div>
    <div class="col-12"><label class="form-label" for="collegamento">Collegamento esterno <span class="text-body-secondary">(facoltativo)</span></label>
      <input class="form-control" type="url" id="collegamento" name="collegamento" maxlength="500" value="<?= $e($campi['collegamento']) ?>" placeholder="https://drive.google.com/…">
      <div class="form-text">Per un file che sta altrove (Google Drive, sito del CAI…). Basta questo, se non carichi un file.</div></div>
    <div class="col-12"><label class="form-label" for="descrizione">Descrizione</label>
      <textarea class="form-control" id="descrizione" name="descrizione" rows="3" maxlength="5000"><?= $e($campi['descrizione']) ?></textarea></div>
    <?php if ($campi['rif_tipo'] !== ''): ?>
    <div class="col-12 small" data-gic="collegato">Collegato a: <strong><?= $e(Archivio::RIFERIMENTI[$campi['rif_tipo']]) ?></strong> <?= $rifNome !== null ? '<a href="' . $e(Archivio::urlRiferimento($campi['rif_tipo'], $campi['rif_id'])) . '">' . $e($rifNome) . '</a>' : '(non più presente)' ?>
      <?php if ($admin): ?><div class="form-check d-inline-block ms-3"><input class="form-check-input" type="checkbox" id="scollega" name="scollega" value="1"><label class="form-check-label" for="scollega">togli il collegamento</label></div><?php endif; ?></div>
    <?php endif; ?>
  </div>
  <div class="d-flex gap-2 mt-3">
    <button class="btn btn-primary" type="submit"><?= $doc === null ? 'Carica' : 'Salva' ?></button>
    <a class="btn btn-link" href="<?= $e($indietro) ?>">Annulla</a>
  </div>
</form>

<?php if ($doc !== null): ?>
<details class="mb-4">
  <summary class="btn btn-outline-danger btn-sm">Elimina documento</summary>
  <form method="post" class="card card-body mt-2" style="max-width: 28rem">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="elimina">
    <p class="small mb-2">Eliminare «<?= $e($doc['titolo']) ?>»? Si cancella anche il file dal server. Non si può annullare.</p>
    <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
  </form>
</details>
<?php endif; ?>
