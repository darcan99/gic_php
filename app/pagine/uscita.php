<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/uscita.php
 *  Descrizione ..: Un'uscita di progetto: scheda (?id=…), modifica
 *                  (?id=…&modifica=1) o registrazione (?progetto=…&modifica=1,
 *                  che parte con organizzatore e partecipanti del progetto,
 *                  come nell'originale).
 *
 *                  Dopo il salvataggio: R-USC-1 aggiunge al progetto i
 *                  partecipanti nuovi e lo dice; R-USC-2 propone di
 *                  togliere dal progetto chi non è più in nessuna uscita
 *                  (la conferma è nella pagina del progetto).
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  Modifica ed Elimina solo a chi può (R-REL-1).
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$modifica = ($_GET['modifica'] ?? '') === '1' || $id === null;
$chiavi = ['data_uscita', 'tipo_uscita', 'topos_uscita', 'descrizione_uscita', 'organizzatore', 'note', 'link_allegati'];
$v = array_fill_keys($chiavi, '');
$v['data_uscita'] = date('Y-m-d');
$compilatore = (string) (Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [Campi::compilatore() ?? 0]) ?: '');
$errore = '';

$u = $id !== null ? Progetti::uscita($id) : null;
$idProgetto = $u !== null ? (string) $u['progetto_padre'] : (is_string($_GET['progetto'] ?? null) ? $_GET['progetto'] : '');
$p = $idProgetto !== '' ? Progetti::scheda($idProgetto) : null;
if (($id !== null && $u === null) || $p === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Uscita o progetto non trovati. <a href="index.php?p=progetti" class="alert-link">Torna ai progetti</a></div>';
    return;
}
$urlProgetto = 'index.php?p=progetto&id=' . rawurlencode($idProgetto);
$puoModificare = $u === null || Permessi::puoModificareRelazione($u['id_socio'], $p['id_socio']);
if ($modifica && !$puoModificare) {
    Permessi::esigiModificaRelazione($u['id_socio'], $p['id_socio']);
}

if ($u !== null) {
    foreach ($chiavi as $k) {
        $v[$k] = (string) ($u[$k] ?? '');
    }
    $partecipanti = Viste::partecipantiDa('uscita', $id);
    $compilatore = (string) ($u['label_socio'] ?? '');
} else {
    $v['organizzatore'] = (string) ($p['organizzatore'] ?? '');
    $partecipanti = Viste::partecipantiDa('progetto', $idProgetto);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $id !== null) {
            $proposte = Progetti::eliminaUscita($id);
            Auth::messaggio('successo', 'Uscita eliminata.');
        } else {
            foreach ($chiavi as $k) {
                $v[$k] = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
            }
            $partecipanti = Partecipanti::daModulo($_POST);
            $esito = Progetti::salvaUscita($idProgetto, $id, $v, $partecipanti);
            $proposte = $esito['proposte'];
            Auth::messaggio('successo', $id === null ? 'Uscita registrata.' : 'Uscita salvata.');
            if ($esito['aggiunti'] !== []) {
                Auth::messaggio('info', 'Aggiunti ai partecipanti del progetto: ' . implode('; ', $esito['aggiunti']) . '.');
            }
        }
        if ($proposte !== []) {
            $_SESSION['gic_proposte'][$idProgetto] = $proposte;
        }
        header('Location: ' . $urlProgetto . '&scheda=uscite');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $modifica = ($_POST['azione'] ?? '') !== 'elimina';
    }
}

$e = [Viste::class, 'esc'];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=progetti">Progetti</a> ›
  <a href="<?= $e($urlProgetto) ?>&amp;scheda=uscite"><?= $e($p['descrizione_progetto']) ?></a></nav>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<?php if ($modifica): ?>
<h1 class="h3 mb-3"><?= $id === null ? 'Registra uscita' : 'Modifica uscita' ?></h1>
<form method="post" action="index.php?p=uscita<?= $id !== null ? '&amp;id=' . $e(rawurlencode($id)) . '&amp;modifica=1' : '&amp;progetto=' . $e(rawurlencode($idProgetto)) . '&amp;modifica=1' ?>" class="card card-body" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <?= Viste::campiScheda('uscita', $v, Progetti::TIPI_USCITA, $compilatore) ?>
  <div class="mt-3"><?= Viste::partecipanti($partecipanti) ?></div>
  <p class="small text-body-secondary">Chi partecipa all'uscita entra anche nei partecipanti del progetto.</p>
  <?= Viste::campiFinali($v) ?>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $id !== null ? 'index.php?p=uscita&amp;id=' . $e(rawurlencode($id)) : $e($urlProgetto) . '&amp;scheda=uscite' ?>">Annulla</a>
  </div>
</form>

<?php else: ?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div>
    <h1 class="h3 mb-0">Uscita del <?= Viste::data($u['data_uscita']) ?><?= $u['topos_uscita'] ? ' · ' . $e($u['topos_uscita']) : '' ?></h1>
    <p class="small text-body-secondary mb-0">Compilata il <?= Viste::data($u['data_compilazione']) ?> da <?= $e($u['label_socio'] ?? '—') ?></p>
  </div>
  <?= Viste::frecce(Progetti::usciteVicine($id, $idProgetto), 'index.php?p=uscita&id=', 'id_uscita', 'data_uscita') ?>
</div>
<div class="d-flex flex-wrap align-items-start gap-2 mb-3">
  <?= Stampa::pulsante('scheda-stampa', ['cosa' => 'uscita', 'id' => $id]) ?>
<?php if ($puoModificare): ?>
  <a class="btn btn-outline-primary btn-sm" href="index.php?p=uscita&amp;id=<?= $e(rawurlencode($id)) ?>&amp;modifica=1"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a>
  <details class="text-start">
    <summary class="btn btn-outline-danger btn-sm"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
    <form method="post" action="index.php?p=uscita&amp;id=<?= $e(rawurlencode($id)) ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 24rem; z-index: 5">
      <?= Auth::campoToken() ?>
      <input type="hidden" name="azione" value="elimina">
      <p class="small mb-2">Eliminare questa uscita? Non si può annullare.</p>
      <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
    </form>
  </details>
<?php endif; ?>
</div>
<dl class="row" style="max-width: 56rem">
  <dt class="col-sm-3">Data</dt><dd class="col-sm-9"><?= Viste::data($u['data_uscita']) ?></dd>
  <dt class="col-sm-3">Tipo</dt><dd class="col-sm-9"><?= $e($u['tipo_uscita']) ?: '—' ?></dd>
  <dt class="col-sm-3">Luogo</dt><dd class="col-sm-9"><?= $e($u['topos_uscita']) ?: '—' ?></dd>
  <dt class="col-sm-3">Descrizione</dt><dd class="col-sm-9"><?= nl2br($e($u['descrizione_uscita'])) ?: '—' ?></dd>
  <dt class="col-sm-3">Organizzatore</dt><dd class="col-sm-9"><?= $e($u['organizzatore']) ?: '—' ?></dd>
  <dt class="col-sm-3">Partecipanti</dt><dd class="col-sm-9" data-gic="partecipanti"><?= Viste::elencoPartecipanti('uscita', $id) ?></dd>
  <dt class="col-sm-3">Allegati</dt><dd class="col-sm-9"><?= Viste::allegati($u['link_allegati']) ?></dd>
  <dt class="col-sm-3">Note</dt><dd class="col-sm-9"><?= nl2br($e($u['note'])) ?: '—' ?></dd>
</dl>
<?php endif; ?>
