<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/socio-modulo.php
 *  Descrizione ..: Nuovo socio o modifica, solo admin: dati anagrafici,
 *                  stato e dati riservati in un solo modulo, come il
 *                  «Modifica socio» dell'originale.
 *
 *                  Dopo un nuovo socio si propone di creargli l'utenza,
 *                  come faceva l'originale; la si crea dalla pagina Utenze.
 *  Versione .....: 0.3.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : null;
$campi = ['nome' => '', 'cognome' => '', 'anno_di_associazione' => '', 'attivo' => '1',
          'email' => '', 'numero_telefono' => '', 'data_di_nascita' => ''];
$errore = '';

if ($id !== null) {
    $socio = Soci::scheda($id);
    if ($socio === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Socio non trovato. <a href="index.php?p=soci" class="alert-link">Torna ai soci</a></div>';
        return;
    }
    $ris = Soci::riservati($id) ?? [];
    foreach ($campi as $c => $v) {
        $campi[$c] = (string) ($socio[$c] ?? $ris[$c] ?? '');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $c) {
        $campi[$c] = is_string($_POST[$c] ?? null) ? $_POST[$c] : '';
    }
    try {
        $era = $id === null ? null : (bool) $socio['attivo'];
        $nuovo = Soci::salva($id, $campi);
        if ($id === null) {
            Auth::messaggio('successo', 'Socio creato. Se deve entrare nel gestionale, creagli l\'utenza dalla pagina Utenze.');
        } else {
            Auth::messaggio('successo', 'Socio salvato.');
            if ($era && empty($campi['attivo']) && Db::valore('SELECT 1 FROM magazzinieri WHERE id_socio = ?', [$id])) {
                Auth::messaggio('avviso', 'Il socio era anche magazziniere: il suo profilo da magazziniere è stato disattivato.');
            }
        }
        header('Location: index.php?p=socio&id=' . $nuovo);
        exit;
    } catch (RegolaEccezione $e) {
        $errore = $e->getMessage();
    }
}

$v = static fn(string $c): string => Testo::esc($campi[$c]);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=soci">Soci</a>
  <?php if ($id !== null): ?> › <a href="index.php?p=socio&amp;id=<?= $id ?>"><?= Testo::esc($socio['label_socio']) ?></a><?php endif; ?></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Nuovo socio' : 'Modifica socio' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert"><?= Testo::esc($errore) ?></div>
<?php endif; ?>

<form method="post" action="index.php?p=socio-modulo<?= $id !== null ? '&amp;id=' . $id : '' ?>" class="card card-body" style="max-width: 40rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <div class="col-sm-6"><label class="form-label" for="nome">Nome <span class="text-danger">*</span></label>
      <input class="form-control" id="nome" name="nome" required maxlength="100" value="<?= $v('nome') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="cognome">Cognome <span class="text-danger">*</span></label>
      <input class="form-control" id="cognome" name="cognome" required maxlength="100" value="<?= $v('cognome') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="anno">Anno di associazione</label>
      <input class="form-control" id="anno" name="anno_di_associazione" inputmode="numeric" placeholder="Es. 2015"
             value="<?= $v('anno_di_associazione') ?>"></div>
    <div class="col-sm-6">
      <span class="form-label d-block">Attivo</span>
      <div class="btn-group" role="group" aria-label="Attivo">
        <input type="radio" class="btn-check" name="attivo" id="attivo-si" value="1"<?= $campi['attivo'] !== '' && $campi['attivo'] !== '0' ? ' checked' : '' ?>>
        <label class="btn btn-outline-success" for="attivo-si">Sì</label>
        <input type="radio" class="btn-check" name="attivo" id="attivo-no" value="0"<?= $campi['attivo'] === '' || $campi['attivo'] === '0' ? ' checked' : '' ?>>
        <label class="btn btn-outline-secondary" for="attivo-no">No</label>
      </div>
      <?php if ($id === null): ?>
      <div class="form-text">Senza anno di associazione il socio viene creato non attivo e senza periodo di attività.</div>
      <?php else: ?>
      <div class="form-text">Cambiare «Attivo» apre o chiude da sé il periodo di attività di quest'anno.</div>
      <?php endif; ?>
    </div>
  </div>
  <hr>
  <p class="small text-body-secondary mb-2"><i class="bi bi-lock" aria-hidden="true"></i> Dati riservati: li vedono solo il socio e gli amministratori.</p>
  <div class="row g-3">
    <div class="col-sm-6"><label class="form-label" for="email">Email</label>
      <input class="form-control" type="email" id="email" name="email" value="<?= $v('email') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="telefono">Numero di telefono</label>
      <input class="form-control" type="tel" id="telefono" name="numero_telefono" maxlength="40" value="<?= $v('numero_telefono') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="nascita">Data di nascita</label>
      <input class="form-control" type="date" id="nascita" name="data_di_nascita" value="<?= $v('data_di_nascita') ?>"></div>
  </div>
  <div class="d-flex gap-2 mt-4">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $id === null ? 'index.php?p=soci' : 'index.php?p=socio&amp;id=' . $id ?>">Annulla</a>
  </div>
</form>
