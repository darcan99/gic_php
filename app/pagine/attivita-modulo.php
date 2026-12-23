<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/attivita-modulo.php
 *  Descrizione ..: Nuova attività, modifica (?id=…) o clonazione
 *                  (?clona=…: stessi dati con la data di oggi, il link
 *                  vuoto e chi clona come compilatore, come nell'originale).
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
$chiavi = ['data_attivita', 'tipo_attivita', 'topos_attivita', 'descrizione_attivita', 'organizzatore', 'note', 'link_allegati'];
$v = array_fill_keys($chiavi, '');
$v['data_attivita'] = date('Y-m-d');
$partecipanti = ['soci' => [], 'ospiti' => []];
$compilatore = (string) (Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [Campi::compilatore() ?? 0]) ?: '');
$errore = '';

$origine = $id ?? $clona;
if ($origine !== null) {
    $a = Attivita::scheda($origine);
    if ($a === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Attività non trovata. <a href="index.php?p=attivita" class="alert-link">Torna alle attività</a></div>';
        return;
    }
    if ($id !== null) {
        Permessi::esigiModificaRelazione($a['id_socio']);
    }
    foreach ($chiavi as $k) {
        $v[$k] = (string) ($a[$k] ?? '');
    }
    $partecipanti = Viste::partecipantiDa('attivita', $origine);
    if ($id !== null) {
        $compilatore = (string) ($a['label_socio'] ?? '');
    } else {
        $v['data_attivita'] = date('Y-m-d');
        $v['link_allegati'] = '';
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($chiavi as $k) {
        $v[$k] = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    }
    $partecipanti = Partecipanti::daModulo($_POST);
    try {
        $nuovo = Attivita::salva($id, $v, $partecipanti);
        Auth::messaggio('successo', $id === null ? 'Attività registrata.' : 'Attività salvata.');
        header('Location: index.php?p=attivita-scheda&id=' . rawurlencode($nuovo));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$e = [Viste::class, 'esc'];
$azione = 'index.php?p=attivita-modulo' . ($id !== null ? '&amp;id=' . $e(rawurlencode($id)) : ($clona !== null ? '&amp;clona=' . $e(rawurlencode($clona)) : ''));
$annulla = $origine !== null ? 'index.php?p=attivita-scheda&amp;id=' . $e(rawurlencode($origine)) : 'index.php?p=attivita';
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=attivita">Attività</a></nav>
<h1 class="h3 mb-3"><?= $id !== null ? 'Modifica attività' : ($clona !== null ? 'Clona attività' : 'Nuova attività') ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<form method="post" action="<?= $azione ?>" class="card card-body" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <?= Viste::campiScheda('attivita', $v, Attivita::TIPI, $compilatore) ?>
  <div class="mt-3"><?= Viste::partecipanti($partecipanti) ?></div>
  <?= Viste::campiFinali($v) ?>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $annulla ?>">Annulla</a>
  </div>
</form>
