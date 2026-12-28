<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/progetto.php
 *  Descrizione ..: Scheda di un progetto, con tre schede: Dati (con gli
 *                  allegati delle uscite), Uscite, Materiale.
 *
 *                  Qui si conferma anche la proposta R-USC-2: dopo aver
 *                  tolto qualcuno da un'uscita, chi non è in altre uscite
 *                  si propone per la rimozione dal progetto. La proposta
 *                  viaggia in sessione dalla pagina dell'uscita a questa.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  I pulsanti di modifica solo a chi può (R-REL-1); si tolgono solo i partecipanti proposti.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$scheda = in_array($_GET['scheda'] ?? '', ['uscite', 'materiale'], true) ? $_GET['scheda'] : 'dati';
$qui = 'index.php?p=progetto&id=' . rawurlencode($id);
$errore = '';
$proponiChiusura = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    try {
        switch ($azione) {
            case 'elimina':
                try {
                    Progetti::elimina($id);
                } catch (RegolaEccezione $ex) {
                    $proponiChiusura = true;
                    throw $ex;
                }
                Auth::messaggio('successo', 'Progetto eliminato.');
                header('Location: index.php?p=progetti');
                exit;
            case 'chiudi':
                Progetti::segnaChiuso($id);
                Auth::messaggio('successo', 'Progetto segnato come chiuso.');
                header('Location: ' . $qui);
                exit;
            case 'togli-partecipanti':
                $chiavi = array_values(array_filter((array) ($_POST['chiavi'] ?? []), 'is_string'));
                Progetti::togliPartecipanti($id, $chiavi, array_column($_SESSION['gic_proposte'][$id] ?? [], 'chiave'));
                unset($_SESSION['gic_proposte'][$id]);
                Auth::messaggio('successo', $chiavi === [] ? 'Partecipanti del progetto lasciati com\'erano.' : 'Partecipanti del progetto aggiornati.');
                header('Location: ' . $qui . '&scheda=uscite');
                exit;
            case 'tieni-partecipanti':
                unset($_SESSION['gic_proposte'][$id]);
                header('Location: ' . $qui . '&scheda=uscite');
                exit;
        }
        throw new RegolaEccezione('Azione non riconosciuta.');
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$p = Progetti::scheda($id);
if ($p === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Progetto non trovato. <a href="index.php?p=progetti" class="alert-link">Torna ai progetti</a></div>';
    return;
}
$uscite = Progetti::uscite($id);
$puoModificare = Permessi::puoModificareRelazione($p['id_socio']);
$proposte = $_SESSION['gic_proposte'][$id] ?? [];
$e = [Viste::class, 'esc'];
$c = $e(rawurlencode($id));
$tab = static fn(string $k, string $testo): string => '<li class="nav-item"><a class="nav-link' . ($k === $scheda ? ' active" aria-current="page' : '')
    . '" href="index.php?p=progetto&amp;id=' . rawurlencode($id) . ($k === 'dati' ? '' : '&amp;scheda=' . $k) . '">' . $testo . '</a></li>';
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=progetti">Progetti</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div>
    <h1 class="h3 mb-0"><?= $e($p['descrizione_progetto']) ?>
      <?= $p['chiuso'] ? '<span class="badge text-bg-secondary fs-6 align-middle">Chiuso</span>' : '<span class="badge text-bg-success fs-6 align-middle">Aperto</span>' ?></h1>
    <p class="small text-body-secondary mb-0"><?= $e($p['label_progetto']) ?> · compilato il <?= Viste::data($p['data_compilazione']) ?> da <?= $e($p['label_socio'] ?? '—') ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-primary btn-sm" href="index.php?p=uscita&amp;progetto=<?= $c ?>&amp;modifica=1"><i class="bi bi-plus-lg" aria-hidden="true"></i> Registra uscita</a>
    <?php if ($puoModificare): ?><a class="btn btn-outline-primary btn-sm" href="index.php?p=progetto-modulo&amp;id=<?= $c ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a><?php endif; ?>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=progetto-modulo&amp;clona=<?= $c ?>"><i class="bi bi-copy" aria-hidden="true"></i> Clona</a>
    <?= Stampa::pulsante('scheda-stampa', ['cosa' => 'progetto', 'id' => $id]) ?>
    <?php if ($puoModificare): ?>
    <details class="text-start"<?= $proponiChiusura ? ' open' : '' ?>>
      <summary class="btn btn-outline-danger btn-sm"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
      <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 shadow-sm position-absolute end-0 me-3" style="max-width: 24rem; z-index: 5">
        <?= Auth::campoToken() ?>
        <p class="small mb-2">Eliminare questo progetto? Si può solo se non ha uscite né materiale. Non si può annullare.</p>
        <div class="d-flex gap-2">
          <button class="btn btn-danger btn-sm" type="submit" name="azione" value="elimina">Elimina definitivamente</button>
          <?php if (!$p['chiuso']): ?><button class="btn btn-outline-secondary btn-sm" type="submit" name="azione" value="chiudi">Segna come chiuso</button><?php endif; ?>
        </div>
      </form>
    </details>
    <?php endif; ?>
  </div>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?>
  <?php if ($proponiChiusura && !$p['chiuso']): ?>
  <form method="post" action="<?= $e($qui) ?>" class="mt-2"><?= Auth::campoToken() ?><button class="btn btn-sm btn-outline-secondary" type="submit" name="azione" value="chiudi">Segna il progetto come chiuso</button></form>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($proposte !== []): ?>
<form method="post" action="<?= $e($qui) ?>" class="alert alert-warning" data-gic="proposte">
  <?= Auth::campoToken() ?>
  <p class="mb-2">Queste persone non partecipano più a nessuna uscita del progetto. Vuoi toglierle anche dai partecipanti del progetto?</p>
  <?php foreach ($proposte as $i => $pr): ?>
  <div class="form-check"><input class="form-check-input" type="checkbox" name="chiavi[]" value="<?= $e($pr['chiave']) ?>" id="prop-<?= $i ?>" checked>
    <label class="form-check-label" for="prop-<?= $i ?>"><?= $e($pr['nome']) ?></label></div>
  <?php endforeach; ?>
  <div class="d-flex gap-2 mt-2">
    <button class="btn btn-sm btn-warning" type="submit" name="azione" value="togli-partecipanti">Togli quelle spuntate</button>
    <button class="btn btn-sm btn-link" type="submit" name="azione" value="tieni-partecipanti">Lascia tutto com'è</button>
  </div>
</form>
<?php endif; ?>

<ul class="nav nav-tabs mb-3">
  <?= $tab('dati', 'Dati') ?>
  <?= $tab('uscite', 'Uscite <span class="badge text-bg-light border">' . count($uscite) . '</span>') ?>
  <?= $tab('materiale', 'Materiale') ?>
</ul>

<?php if ($scheda === 'dati'): ?>
<dl class="row" style="max-width: 56rem">
  <dt class="col-sm-3">Tipo</dt><dd class="col-sm-9"><?= $e($p['tipo_progetto']) ?: '—' ?></dd>
  <dt class="col-sm-3">Luogo</dt><dd class="col-sm-9"><?= $e($p['topos_progetto']) ?: '—' ?></dd>
  <dt class="col-sm-3">Inizio</dt><dd class="col-sm-9"><?= Viste::data($p['data_inizio_progetto']) ?></dd>
  <dt class="col-sm-3">Fine</dt><dd class="col-sm-9"><?= Viste::data($p['data_fine_progetto']) ?></dd>
  <dt class="col-sm-3">Referente</dt><dd class="col-sm-9"><?= $e($p['organizzatore']) ?: '—' ?></dd>
  <dt class="col-sm-3">Partecipanti</dt><dd class="col-sm-9" data-gic="partecipanti"><?= Viste::elencoPartecipanti('progetto', $id) ?></dd>
  <dt class="col-sm-3">Note</dt><dd class="col-sm-9"><?= nl2br($e($p['note'])) ?: '—' ?></dd>
</dl>
<?php $album = Progetti::albumUscite($id); if ($album !== []): ?>
<h2 class="h6">Allegati delle uscite</h2>
<ul class="small">
  <?php foreach ($album as $u): ?>
  <li><a href="index.php?p=uscita&amp;id=<?= $e(rawurlencode($u['id_uscita'])) ?>"><?= Viste::data($u['data_uscita']) ?><?= $u['topos_uscita'] ? ' · ' . $e($u['topos_uscita']) : '' ?></a> — <?= Viste::allegati($u['link_allegati']) ?></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

<?php elseif ($scheda === 'uscite'): ?>
<div class="d-flex justify-content-end mb-2">
  <?php if ($uscite !== []): ?><a class="btn btn-outline-secondary btn-sm" href="index.php?p=progetti-csv&amp;uscite=<?= $c ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a><?php endif; ?>
</div>
<?php if ($uscite === []): ?>
<p class="text-body-secondary">Nessuna uscita registrata. Usa «Registra uscita» per iniziare.</p>
<?php else: ?>
<div class="table-responsive"><table class="table table-hover table-sm align-middle">
  <thead><tr><th>Data</th><th>Tipo</th><th>Luogo</th><th>Descrizione</th><th>Organizzatore</th><th>Partecipanti</th></tr></thead>
  <tbody>
  <?php foreach ($uscite as $u): ?>
    <tr data-uscita="<?= $e($u['id_uscita']) ?>">
      <td class="text-nowrap"><a href="index.php?p=uscita&amp;id=<?= $e(rawurlencode($u['id_uscita'])) ?>"><?= Viste::data($u['data_uscita']) ?></a></td>
      <td><?= $e($u['tipo_uscita']) ?: '—' ?></td>
      <td><?= Viste::tronca($u['topos_uscita'], 40) ?></td>
      <td><?= Viste::tronca($u['descrizione_uscita'], 60) ?></td>
      <td><?= $e($u['organizzatore']) ?: '—' ?></td>
      <td><?= Viste::abbrevia($u['partecipanti']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table></div>
<?php endif; ?>

<?php else: ?>
<?= Viste::materiale('progetto', $id) ?>
<?php endif; ?>
