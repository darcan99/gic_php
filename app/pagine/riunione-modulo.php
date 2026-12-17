<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riunione-modulo.php
 *  Descrizione ..: Convocazione nuova o corretta: chi si riunisce, prima e
 *                  seconda convocazione, luogo, ordine del giorno.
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
$r = $id !== null ? Riunioni::scheda($id) : null;
if ($id !== null && $r === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Riunione non trovata. <a href="index.php?p=riunioni" class="alert-link">Torna alle riunioni</a></div>';
    return;
}
if ($r !== null && ($r['chiusa'] || $r['stato'] === 'annullata')) {
    header('Location: index.php?p=riunione&id=' . rawurlencode($id));
    exit;
}
$v = [
    'chi' => $r === null ? (string) ($_GET['chi'] ?? 'assemblea') : ($r['tipo'] === 'assemblea' ? 'assemblea' : 'O' . $r['id_organo']),
    'straordinaria' => $r !== null && $r['straordinaria'] ? '1' : '',
    'prima_data' => $r !== null ? substr($r['prima_convocazione'], 0, 10) : '', 'prima_ora' => $r !== null ? substr($r['prima_convocazione'], 11, 5) : '',
    'seconda_data' => $r !== null && $r['seconda_convocazione'] ? substr($r['seconda_convocazione'], 0, 10) : '',
    'seconda_ora' => $r !== null && $r['seconda_convocazione'] ? substr($r['seconda_convocazione'], 11, 5) : '',
    'luogo' => $r['luogo'] ?? '', 'collegamento' => $r['collegamento'] ?? '', 'note_convocazione' => $r['note_convocazione'] ?? '',
    'punti' => $r !== null ? implode("\n", array_column($r['punti'], 'titolo')) : '',
];
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $nuova = Riunioni::salva($id, $_POST);
        Auth::messaggio('successo', $id === null ? 'Convocazione registrata.' : 'Convocazione aggiornata.');
        header('Location: index.php?p=riunione&id=' . rawurlencode($nuova));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $v = array_merge($v, ['straordinaria' => ''], array_intersect_key(array_map(static fn($x) => is_string($x) ? $x : '', $_POST), $v));
    }
}
$organi = Organi::organi(true);
?>
<nav class="small mb-2"><a href="index.php?p=riunioni">Assemblee e riunioni</a></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Nuova convocazione' : 'Modifica la convocazione' ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<form method="post" action="index.php?p=riunione-modulo<?= $id !== null ? '&amp;id=' . $e(rawurlencode($id)) : '' ?>" class="card card-body" style="max-width: 52rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <div class="col-md-6"><label class="form-label" for="chi">Chi si riunisce</label>
      <select class="form-select" id="chi" name="chi"><option value="assemblea"<?= $v['chi'] === 'assemblea' ? ' selected' : '' ?>>Assemblea dei soci</option>
        <?php foreach ($organi as $o): ?><option value="O<?= (int) $o['id_organo'] ?>"<?= $v['chi'] === 'O' . $o['id_organo'] ? ' selected' : '' ?>><?= $e($o['nome']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6 d-flex align-items-end"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="straordinaria" name="straordinaria" value="1"<?= $v['straordinaria'] ? ' checked' : '' ?>>
      <label class="form-check-label" for="straordinaria">Assemblea straordinaria (modifiche dello statuto, scioglimento)</label></div></div>
    <div class="col-6 col-md-3"><label class="form-label" for="prima_data">Prima convocazione</label><input class="form-control" type="date" id="prima_data" name="prima_data" required value="<?= $e($v['prima_data']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="prima_ora">Ora</label><input class="form-control" type="time" id="prima_ora" name="prima_ora" required value="<?= $e($v['prima_ora']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="seconda_data">Seconda convocazione</label><input class="form-control" type="date" id="seconda_data" name="seconda_data" value="<?= $e($v['seconda_data']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="seconda_ora">Ora</label><input class="form-control" type="time" id="seconda_ora" name="seconda_ora" value="<?= $e($v['seconda_ora']) ?>"></div>
    <div class="col-md-6"><label class="form-label" for="luogo">Luogo</label><input class="form-control" id="luogo" name="luogo" maxlength="255" required value="<?= $e($v['luogo']) ?>" placeholder="Es. Sede sociale, via delle Grotte 1"></div>
    <div class="col-md-6"><label class="form-label" for="collegamento">Collegamento online</label><input class="form-control" id="collegamento" name="collegamento" maxlength="500" value="<?= $e($v['collegamento']) ?>" placeholder="Se si partecipa anche a distanza"></div>
    <div class="col-12"><label class="form-label" for="punti">Ordine del giorno</label>
      <textarea class="form-control" id="punti" name="punti" rows="6" required placeholder="Approvazione del rendiconto 2026&#10;Programma delle attività 2027&#10;Varie ed eventuali"><?= $e($v['punti']) ?></textarea>
      <div class="form-text">Un punto per riga. Se correggi un punto già verbalizzato, tenendo lo stesso titolo il verbale resta.</div></div>
    <div class="col-12"><label class="form-label" for="note_convocazione">Note per i soci</label>
      <textarea class="form-control" id="note_convocazione" name="note_convocazione" rows="3"><?= $e($v['note_convocazione']) ?></textarea>
      <div class="form-text">Compaiono nell'avviso di convocazione: documenti da leggere, come delegare, ecc.</div></div>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $id !== null ? 'index.php?p=riunione&amp;id=' . $e(rawurlencode($id)) : 'index.php?p=riunioni' ?>">Annulla</a></div>
</form>
