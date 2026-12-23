<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/ricevuta.php
 *  Descrizione ..: Scheda di una ricevuta: stampa e annullamento (R-RIC-3).
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 *  0.16.0 2026-12-17  D.Candela  Il socio apre la propria ricevuta in lettura: senza annullamento né collegamento alla prima nota.
 *  0.24.0 2026-12-23  D.Candela  Pulsanti di gestione anche al tesoriere (R-TES-1).
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Ricevute::annulla($id, $_POST['motivo'] ?? '');
        Auth::messaggio('successo', 'Ricevuta annullata. L\'entrata resta nella prima nota: se la somma è stata restituita o era sbagliata, correggila o eliminala.');
        header('Location: index.php?p=ricevuta&id=' . rawurlencode($id));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$r = Ricevute::scheda($id);
if ($r === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Ricevuta non trovata. <a href="index.php?p=ricevute" class="alert-link">Torna alle ricevute</a></div>';
    return;
}
$e = [Viste::class, 'esc'];
$contabile = Permessi::isContabile();
$c = $e(rawurlencode($id));
?>
<nav class="small mb-2"><a href="index.php?p=contabilita&amp;anno=<?= (int) $r['anno'] ?>">Contabilità</a> › <a href="index.php?p=ricevute&amp;anno=<?= (int) $r['anno'] ?>">Ricevute</a></nav>
<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Ricevuta n. <?= (int) $r['numero'] ?>/<?= (int) $r['anno'] ?></h1>
  <?php if ($r['annullata']): ?><span class="badge text-bg-secondary" data-gic="annullata">Annullata</span><?php else: ?><span class="badge text-bg-success">Valida</span><?php endif; ?>
  <a class="btn btn-sm btn-primary ms-auto" href="index.php?p=ricevuta-stampa&amp;id=<?= $c ?>" target="_blank" data-gic="stampa"><i class="bi bi-printer" aria-hidden="true"></i> Stampa</a>
</div>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($r['annullata']): ?>
<div class="alert alert-secondary">Annullata il <?= $e(Testo::dataOra($r['annullata_il'])) ?>: <?= $e($r['motivo_annullamento']) ?></div>
<?php endif; ?>
<dl class="row" style="max-width: 48rem" data-gic="dati">
  <dt class="col-sm-4">Data</dt><dd class="col-sm-8"><?= Viste::data($r['data']) ?></dd>
  <dt class="col-sm-4">Tipo</dt><dd class="col-sm-8"><?= Ricevute::TIPI[$r['tipo']] ?></dd>
  <dt class="col-sm-4">Ricevuta da</dt><dd class="col-sm-8"><?= $e($r['intestatario']) ?><?= $r['codice_fiscale'] !== null ? ' · C.F. ' . $e($r['codice_fiscale']) : '' ?>
    <?= $r['indirizzo'] !== null ? '<div class="small">' . $e($r['indirizzo']) . '</div>' : '' ?></dd>
  <dt class="col-sm-4">Importo</dt><dd class="col-sm-8 fw-semibold">€ <?= Contabilita::euro($r['importo']) ?> <span class="fw-normal small text-body-secondary">(<?= $e(Ricevute::inLettere($r['importo'])) ?>)</span></dd>
  <dt class="col-sm-4">Causale</dt><dd class="col-sm-8"><?= $e($r['causale']) ?></dd>
  <dt class="col-sm-4">Pagata con</dt><dd class="col-sm-8"><?= Contabilita::METODI[$r['metodo']] ?></dd>
  <dt class="col-sm-4">Bollo</dt><dd class="col-sm-8" data-gic="bollo"><?= Ricevute::BOLLO[$r['bollo']] ?><?= $r['testo_bollo'] !== null ? '<div class="small">' . $e($r['testo_bollo']) . '</div>' : '' ?></dd>
  <dt class="col-sm-4">Prima nota</dt><dd class="col-sm-8"><?php if ($r['id_movimento'] !== null && !$contabile): ?>Entrata su <?= $e($r['nome_conto']) ?> · <?= $e(Contabilita::nomeVoce($r['voce'])) ?><?php elseif ($r['id_movimento'] !== null): ?><a href="index.php?p=contabilita-movimento&amp;id=<?= $e(rawurlencode($r['id_movimento'])) ?>" data-gic="movimento">Entrata su <?= $e($r['nome_conto']) ?> · <?= $e(Contabilita::nomeVoce($r['voce'])) ?></a><?php else: ?><span class="text-body-secondary">L'entrata è stata eliminata.</span><?php endif; ?></dd>
</dl>
<?php if (!$r['annullata'] && $contabile): ?>
<details class="mt-3">
  <summary class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle" aria-hidden="true"></i> Annulla la ricevuta</summary>
  <form method="post" action="index.php?p=ricevuta&amp;id=<?= $c ?>" class="card card-body mt-2" style="max-width: 36rem">
    <?= Auth::campoToken() ?>
    <label class="form-label" for="motivo">Motivo</label>
    <input class="form-control mb-2" id="motivo" name="motivo" maxlength="255" required placeholder="Es. importo sbagliato, sostituita dalla n. …">
    <p class="small text-body-secondary">Il numero <?= (int) $r['numero'] ?>/<?= (int) $r['anno'] ?> resta nel registro come annullato e non si riusa.</p>
    <button class="btn btn-danger btn-sm align-self-start" type="submit">Annulla la ricevuta</button>
  </form>
</details>
<?php endif; ?>
