<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/movimento.php
 *  Descrizione ..: Registra o modifica un carico (pezzi nuovi) o uno
 *                  scarico (pezzi rottamati). Permesso «carico_scarico».
 *
 *                  ?articolo=CODICE preseleziona l'articolo (dalla sua
 *                  scheda); ?id=… modifica un movimento esistente. Dopo il
 *                  salvataggio si torna alla scheda dell'articolo, dove si
 *                  vede subito la giacenza nuova.
 *  Versione .....: 0.17.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.17.0 2026-12-17  D.Candela  Motivo e nota dello scarico.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('carico_scarico');
$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$campi = ['carico_scarico' => '', 'codice_articolo' => is_string($_GET['articolo'] ?? null) ? $_GET['articolo'] : '',
          'pezzi' => '', 'data' => date('Y-m-d'), 'motivo_scarico' => '', 'nota_scarico' => ''];
$errore = '';

if ($id !== null) {
    $m = Magazzino::movimento($id);
    if ($m === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Movimento non trovato. <a href="index.php?p=carico-scarico" class="alert-link">Torna ai movimenti</a></div>';
        return;
    }
    foreach ($campi as $k => $v) {
        $campi[$k] = (string) $m[$k];
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $k) {
        $campi[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    }
    try {
        $giacenza = Magazzino::registraMovimento($id, $campi['carico_scarico'], $campi['codice_articolo'], $campi['pezzi'], $campi['data'], $campi['motivo_scarico'], $campi['nota_scarico']);
        Auth::messaggio('successo', $id === null ? 'Movimento registrato.' : 'Movimento salvato.');
        if ($giacenza !== null) {
            Auth::messaggio('avviso', "Hai scaricato {$campi['pezzi']} pezzi ma la giacenza era $giacenza: il movimento è stato registrato comunque. Controlla il conteggio.");
        }
        header('Location: index.php?p=articolo&codice=' . rawurlencode($campi['codice_articolo']));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$articoli = Magazzino::articoli(['ordine' => 'label_articolo']);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=carico-scarico">Carico/Scarico</a></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Registra movimento' : 'Modifica movimento' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<?php if ($articoli === []): ?>
<div class="alert alert-info">Non ci sono ancora articoli. <?php if (Permessi::ha('articoli')): ?><a class="alert-link" href="index.php?p=articolo-modulo">Crea il primo articolo</a>.<?php endif; ?></div>
<?php else: ?>
<form method="post" action="index.php?p=movimento<?= $id !== null ? '&amp;id=' . $e(rawurlencode($id)) : '' ?>" class="card card-body" style="max-width: 36rem">
  <?= Auth::campoToken() ?>
  <span class="form-label">Carico o scarico?</span>
  <div class="btn-group mb-3" role="group" aria-label="Carico o scarico">
    <input type="radio" class="btn-check" name="carico_scarico" id="cs-carico" value="Carico" required<?= $campi['carico_scarico'] === 'Carico' ? ' checked' : '' ?>>
    <label class="btn btn-outline-success" for="cs-carico"><i class="bi bi-box-arrow-in-down" aria-hidden="true"></i> Carico (pezzi nuovi)</label>
    <input type="radio" class="btn-check" name="carico_scarico" id="cs-scarico" value="Scarico"<?= $campi['carico_scarico'] === 'Scarico' ? ' checked' : '' ?>>
    <label class="btn btn-outline-warning" for="cs-scarico"><i class="bi bi-box-arrow-up" aria-hidden="true"></i> Scarico (pezzi tolti)</label>
  </div>
  <label class="form-label" for="articolo">Articolo</label>
  <select class="form-select mb-3" id="articolo" name="codice_articolo" required>
    <option value="">Seleziona un articolo…</option>
    <?php foreach ($articoli as $a): ?>
    <option value="<?= $e($a['codice_articolo']) ?>"<?= $a['codice_articolo'] === $campi['codice_articolo'] ? ' selected' : '' ?>><?= $e($a['label_articolo']) ?> · <?= $e($a['codice_articolo']) ?> (giacenza <?= (int) $a['giacenza'] ?>)</option>
    <?php endforeach; ?>
  </select>
  <div class="row g-3">
    <div class="col-6"><label class="form-label" for="pezzi">Pezzi</label>
      <input class="form-control" id="pezzi" name="pezzi" inputmode="numeric" required placeholder="Es. 1" value="<?= $e($campi['pezzi']) ?>"></div>
    <div class="col-6"><label class="form-label" for="data">Data</label>
      <input class="form-control" type="date" id="data" name="data" required value="<?= $e($campi['data']) ?>"></div>
    <div class="col-sm-5"><label class="form-label" for="motivo">Motivo dello scarico</label>
      <select class="form-select" id="motivo" name="motivo_scarico"><option value="">— (solo per lo scarico)</option>
        <?php foreach (Magazzino::MOTIVI as $k => $l): ?><option value="<?= $k ?>"<?= $campi['motivo_scarico'] === $k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-sm-7"><label class="form-label" for="nota">Nota</label>
      <input class="form-control" id="nota" name="nota_scarico" maxlength="255" placeholder="Es. tagliata in Grotta X, persa in uscita del…" value="<?= $e($campi['nota_scarico']) ?>">
      <div class="form-text">Obbligatoria con «Altro».</div></div>
  </div>
  <div class="d-flex gap-2 mt-4">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="index.php?p=carico-scarico">Annulla</a>
  </div>
</form>
<?php endif; ?>
