<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/carica-modulo.php
 *  Descrizione ..: Nuova carica o correzione: ruolo, socio, dal, al. Il
 *                  ruolo di una carica esistente non cambia: se è un'altra
 *                  carica, se ne registra una nuova.
 *  Versione .....: 0.13.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;


Permessi::esigiAdmin();
$e = [Viste::class, 'esc'];
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;
$c = $id !== null ? Organi::carica($id) : null;
if ($id !== null && $c === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Carica non trovata. <a href="index.php?p=organi" class="alert-link">Torna agli organi</a></div>';
    return;
}
$v = ['id_ruolo' => (string) ($c['id_ruolo'] ?? ($_GET['ruolo'] ?? '')), 'id_socio' => (string) ($c['id_socio'] ?? ''), 'dal' => $c['dal'] ?? date('Y-m-d'), 'al' => $c['al'] ?? '', 'note' => $c['note'] ?? ''];
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $id !== null) {
            Organi::eliminaCarica($id);
            Auth::messaggio('successo', 'Carica eliminata.');
        } else {
            Organi::salvaCarica($id, $_POST);
            Auth::messaggio('successo', 'Carica salvata.');
        }
        header('Location: index.php?p=organi');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $v = array_merge($v, array_intersect_key(array_map(static fn($x) => is_string($x) ? $x : '', $_POST), $v));
    }
}
$organi = Organi::organi(true);
$soci = Db::righe('SELECT id_socio, label_socio, attivo FROM soci ORDER BY attivo DESC, label_socio');
?>
<nav class="small mb-2"><a href="index.php?p=organi">Organi sociali</a></nav>
<h1 class="h3 mb-3"><?= $c === null ? 'Nuova carica' : 'Carica: ' . $e($c['ruolo']) . ' — ' . $e($c['organo']) ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<form method="post" action="index.php?p=carica-modulo<?= $id !== null ? '&amp;id=' . $e(rawurlencode($id)) : '' ?>" class="card card-body" style="max-width: 44rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <?php if ($c === null): ?>
    <div class="col-md-6"><label class="form-label" for="id_ruolo">Ruolo</label>
      <select class="form-select" id="id_ruolo" name="id_ruolo" required><option value="">Scegli…</option>
        <?php foreach ($organi as $o): ?><optgroup label="<?= $e($o['nome']) ?>"><?php foreach ($o['ruoli'] as $r): ?>
          <option value="<?= (int) $r['id_ruolo'] ?>"<?= (string) $r['id_ruolo'] === $v['id_ruolo'] ? ' selected' : '' ?>><?= $e($r['nome']) ?></option><?php endforeach; ?></optgroup><?php endforeach; ?>
      </select></div>
    <?php endif; ?>
    <div class="col-md-6"><label class="form-label" for="id_socio">Socio</label>
      <select class="form-select" id="id_socio" name="id_socio" required><option value="">Scegli…</option>
        <?php foreach ($soci as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= (string) $s['id_socio'] === $v['id_socio'] ? ' selected' : '' ?>><?= $e($s['label_socio']) ?><?= $s['attivo'] ? '' : ' (non attivo)' ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-sm-6 col-md-3"><label class="form-label" for="dal">Dal</label><input class="form-control" type="date" id="dal" name="dal" required value="<?= $e($v['dal']) ?>"></div>
    <div class="col-sm-6 col-md-3"><label class="form-label" for="al">Al</label><input class="form-control" type="date" id="al" name="al" value="<?= $e($v['al']) ?>">
      <div class="form-text">Vuoto: in carica.</div></div>
    <div class="col-12"><label class="form-label" for="note">Note</label><input class="form-control" id="note" name="note" maxlength="255" value="<?= $e($v['note']) ?>" placeholder="Es. dimissioni, cooptazione"></div>
  </div>
  <div class="d-flex flex-wrap gap-2 mt-3">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="index.php?p=organi">Annulla</a>
  </div>
</form>
<?php if ($c !== null): ?>
<details class="mt-3"><summary class="btn btn-sm btn-outline-danger">Elimina la carica</summary>
  <form method="post" action="index.php?p=carica-modulo&amp;id=<?= $e(rawurlencode($id)) ?>" class="mt-2"><?= Auth::campoToken() ?>
    <p class="small mb-2">Solo per un inserimento sbagliato: una carica finita si chiude con la data «al», così resta nello storico.</p>
    <button class="btn btn-sm btn-danger" type="submit" name="azione" value="elimina">Elimina definitivamente</button></form></details>
<?php endif; ?>
