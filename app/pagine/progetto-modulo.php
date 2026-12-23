<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/progetto-modulo.php
 *  Descrizione ..: Nuovo progetto, modifica (?id=…) o clonazione
 *                  (?clona=…: titolo con « (copia)», inizio oggi, nessuna
 *                  fine, aperto; come nell'originale).
 *  Versione .....: 0.23.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  Il modulo di modifica si apre solo a chi può (R-REL-1); clonare resta di tutti.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$clona = is_string($_GET['clona'] ?? null) && $_GET['clona'] !== '' ? $_GET['clona'] : null;
$chiavi = ['descrizione_progetto', 'tipo_progetto', 'topos_progetto', 'organizzatore', 'data_inizio_progetto', 'data_fine_progetto', 'chiuso', 'note'];
$v = array_fill_keys($chiavi, '');
$v['data_inizio_progetto'] = date('Y-m-d');
$v['chiuso'] = '0';
$partecipanti = ['soci' => [], 'ospiti' => []];
$compilatore = (string) (Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [Campi::compilatore() ?? 0]) ?: '');
$errore = '';

$origine = $id ?? $clona;
if ($origine !== null) {
    $p = Progetti::scheda($origine);
    if ($p === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Progetto non trovato. <a href="index.php?p=progetti" class="alert-link">Torna ai progetti</a></div>';
        return;
    }
    if ($id !== null) {
        Permessi::esigiModificaRelazione($p['id_socio']);
    }
    foreach ($chiavi as $k) {
        $v[$k] = (string) ($p[$k] ?? '');
    }
    $partecipanti = Viste::partecipantiDa('progetto', $origine);
    if ($id !== null) {
        $compilatore = (string) ($p['label_socio'] ?? '');
    } else {
        $v['descrizione_progetto'] .= ' (copia)';
        $v['data_inizio_progetto'] = date('Y-m-d');
        $v['data_fine_progetto'] = '';
        $v['chiuso'] = '0';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($chiavi as $k) {
        $v[$k] = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    }
    $partecipanti = Partecipanti::daModulo($_POST);
    try {
        $nuovo = Progetti::salva($id, $v, $partecipanti);
        Auth::messaggio('successo', $id === null ? 'Progetto creato.' : 'Progetto salvato.');
        header('Location: index.php?p=progetto&id=' . rawurlencode($nuovo));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$e = [Viste::class, 'esc'];
$azione = 'index.php?p=progetto-modulo' . ($id !== null ? '&amp;id=' . $e(rawurlencode($id)) : ($clona !== null ? '&amp;clona=' . $e(rawurlencode($clona)) : ''));
$annulla = $origine !== null ? 'index.php?p=progetto&amp;id=' . $e(rawurlencode($origine)) : 'index.php?p=progetti';
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=progetti">Progetti</a></nav>
<h1 class="h3 mb-3"><?= $id !== null ? 'Modifica progetto' : ($clona !== null ? 'Clona progetto' : 'Nuovo progetto') ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<form method="post" action="<?= $azione ?>" class="card card-body" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <div class="col-12"><label class="form-label" for="descrizione_progetto">Titolo</label>
      <input class="form-control" id="descrizione_progetto" name="descrizione_progetto" required value="<?= $e($v['descrizione_progetto']) ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="tipo_progetto">Tipo</label>
      <input class="form-control" id="tipo_progetto" name="tipo_progetto" list="tipi-progetto" maxlength="100" autocomplete="off" value="<?= $e($v['tipo_progetto']) ?>">
      <datalist id="tipi-progetto"><?php foreach (Progetti::TIPI as $t): ?><option value="<?= $e($t) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-sm-6"><label class="form-label" for="topos_progetto">Luogo</label>
      <input class="form-control" id="topos_progetto" name="topos_progetto" maxlength="255" value="<?= $e($v['topos_progetto']) ?>"></div>
    <div class="col-sm-6"><?= Viste::compilatore($compilatore) ?></div>
    <div class="col-sm-6"><?= Viste::persona('organizzatore', 'Referente', $v['organizzatore']) ?></div>
    <div class="col-12"><?= Viste::partecipanti($partecipanti) ?></div>
    <div class="col-sm-4"><label class="form-label" for="data_inizio_progetto">Inizio</label>
      <input class="form-control" type="date" id="data_inizio_progetto" name="data_inizio_progetto" required value="<?= $e($v['data_inizio_progetto']) ?>"></div>
    <div class="col-sm-4"><label class="form-label" for="data_fine_progetto">Fine</label>
      <input class="form-control" type="date" id="data_fine_progetto" name="data_fine_progetto" value="<?= $e($v['data_fine_progetto']) ?>"></div>
    <div class="col-sm-4"><label class="form-label" for="chiuso">Chiuso</label>
      <select class="form-select" id="chiuso" name="chiuso"><option value="0">No</option><option value="1"<?= $v['chiuso'] === '1' ? ' selected' : '' ?>>Sì</option></select></div>
    <div class="col-12"><label class="form-label" for="note">Note</label>
      <textarea class="form-control" id="note" name="note" rows="2"><?= $e($v['note']) ?></textarea></div>
  </div>
  <div class="d-flex gap-2 mt-3">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $annulla ?>">Annulla</a>
  </div>
</form>
