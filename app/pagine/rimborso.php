<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rimborso.php
 *  Descrizione ..: Scheda di una nota spese. Il socio la corregge o la
 *                  elimina finché non è approvata; l'admin la approva, la
 *                  respinge, la rimborsa o annulla il rimborso.
 *  Versione .....: 0.30.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Spese autocertificate segnalate.
 *  0.24.0 2026-12-23  D.Candela  Pulsanti di gestione anche al tesoriere (R-TES-1).
 *  0.30.0 2026-12-23  D.Candela  «Approva e rimborsa» in un solo passaggio.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$e = [Viste::class, 'esc'];
$n = Rimborsi::scheda($id);
if ($n === null || !Rimborsi::puoVedere($n)) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Nota spese non trovata. <a href="index.php?p=rimborsi" class="alert-link">Torna ai rimborsi</a></div>';
    return;
}
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['azione'] ?? '') {
            case 'approva':
                Rimborsi::approva($id);
                Auth::messaggio('successo', 'Nota approvata: ora resta da rimborsare.');
                break;
            case 'respingi':
                Rimborsi::respingi($id, $_POST['motivo'] ?? '');
                Auth::messaggio('successo', 'Nota respinta: il socio vede il motivo e può correggerla.');
                break;
            case 'rimborsa':
                Rimborsi::rimborsa($id, $_POST);
                Auth::messaggio('successo', 'Rimborso registrato: uscite nella prima nota e materiale caricato in magazzino.');
                break;
            case 'approva-rimborsa':
                Rimborsi::approvaERimborsa($id, $_POST);
                Auth::messaggio('successo', 'Nota approvata e rimborsata: uscite nella prima nota e materiale caricato in magazzino.');
                break;
            case 'annulla-rimborso':
                Rimborsi::annullaRimborso($id);
                Auth::messaggio('successo', 'Rimborso annullato: uscite e carichi tolti, la nota è di nuovo da rimborsare.');
                break;
            case 'elimina':
                Rimborsi::elimina($id);
                Auth::messaggio('successo', 'Nota spese eliminata.');
                header('Location: index.php?p=rimborsi');
                exit;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=rimborso&id=' . rawurlencode($id));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $n = Rimborsi::scheda($id);
    }
}
$contabile = Permessi::isContabile();
$c = $e(rawurlencode($id));
$badge = ['presentata' => 'text-bg-warning', 'approvata' => 'text-bg-primary', 'respinta' => 'text-bg-danger', 'rimborsata' => 'text-bg-success'];
$campoToken = Auth::campoToken();
?>
<nav class="small mb-2"><a href="index.php?p=rimborsi">Rimborsi spese</a></nav>
<div class="d-flex flex-wrap align-items-center gap-2 mb-1">
  <h1 class="h3 mb-0">Nota spese di <?= $e($n['nome_socio']) ?></h1>
  <span class="badge <?= $badge[$n['stato']] ?>" data-gic="stato"><?= Rimborsi::STATI[$n['stato']] ?></span>
</div>
<p class="text-body-secondary small">Del <?= Viste::data($n['data']) ?><?= $n['descrizione'] !== null ? ' · ' . $e($n['descrizione']) : '' ?>
  · inserita da <?= $e($n['email_inserita'] ?? '—') ?><?= $n['approvata_il'] !== null ? ' · approvata da ' . $e($n['email_approvata'] ?? '—') . ' il ' . $e(Testo::dataOra($n['approvata_il'])) : '' ?></p>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($n['stato'] === 'respinta'): ?><div class="alert alert-warning" data-gic="motivo">Respinta: <?= $e($n['motivo_respinta']) ?></div><?php endif; ?>
<?php if ($n['stato'] === 'rimborsata'): ?>
<div class="alert alert-success" data-gic="rimborsata">Rimborsata il <?= Viste::data($n['rimborsata_il']) ?> da <?= $e($n['nome_conto']) ?>, <?= $e(mb_strtolower(Contabilita::METODI[$n['metodo']] ?? '', 'UTF-8')) ?>.</div>
<?php endif; ?>

<div class="table-responsive">
<table class="table table-sm align-middle" data-gic="spese">
  <thead><tr><th>Data</th><th>Descrizione</th><th>Scontrino</th><?= $contabile ? '<th>Voce</th>' : '' ?><th>Magazzino</th><th class="text-end">Importo</th></tr></thead>
  <tbody>
  <?php foreach ($n['righe'] as $r): ?>
    <tr<?= $r['codice_articolo'] !== null ? ' data-articolo="' . $e($r['codice_articolo']) . '"' : '' ?>>
      <td class="text-nowrap"><?= Viste::data($r['data_spesa']) ?></td><td><?= $e($r['descrizione']) ?></td><td class="small"><?= $r['autocertificata'] ? '<span class="badge text-bg-light border" data-gic="autocertificata">autocertificata</span> ' . $e($r['tipologia']) : $e($r['documento']) ?></td>
      <?= $contabile ? '<td class="small">' . ($r['id_movimento'] !== null ? '<a href="index.php?p=contabilita-movimento&amp;id=' . $e(rawurlencode($r['id_movimento'])) . '">' . $e(Contabilita::nomeVoce($r['voce'])) . '</a>' : $e(Contabilita::nomeVoce($r['voce']))) . '</td>' : '' ?>
      <td class="small"><?php if ($r['codice_articolo'] !== null): ?><a href="index.php?p=articolo&amp;codice=<?= $e(rawurlencode($r['codice_articolo'])) ?>"><?= $e($r['nome_articolo'] ?: $r['codice_articolo']) ?></a> × <?= (int) $r['pezzi'] ?>
        <?= $r['id_carico'] !== null ? '<span class="badge text-bg-success">caricato</span>' : '' ?><?php endif; ?></td>
      <td class="text-end text-nowrap">€ <?= Contabilita::euro($r['importo']) ?></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
  <tfoot><tr class="fw-semibold"><td colspan="<?= $contabile ? 5 : 4 ?>">Totale</td><td class="text-end text-nowrap" data-gic="totale">€ <?= Contabilita::euro($n['totale']) ?></td></tr></tfoot>
</table>
</div>

<div class="d-flex flex-wrap gap-2 align-items-start mb-3">
  <?php if (Rimborsi::puoModificare($n)): ?><a class="btn btn-sm btn-outline-primary" href="index.php?p=rimborso-modulo&amp;id=<?= $c ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a><?php endif; ?>
  <a class="btn btn-sm btn-outline-secondary" href="index.php?p=rimborso-stampa&amp;id=<?= $c ?>" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Stampa da firmare</a>
  <?php if ($contabile && $n['stato'] === 'presentata'): ?>
  <form method="post" action="index.php?p=rimborso&amp;id=<?= $c ?>"><?= $campoToken ?><button class="btn btn-sm btn-outline-success" type="submit" name="azione" value="approva"><i class="bi bi-check-lg" aria-hidden="true"></i> Approva, pago dopo</button></form>
  <?php endif; ?>
  <?php if ($contabile && in_array($n['stato'], ['presentata', 'approvata'], true)): ?>
  <details><summary class="btn btn-sm btn-outline-danger">Respingi</summary>
    <form method="post" action="index.php?p=rimborso&amp;id=<?= $c ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 24rem; z-index: 5">
      <?= $campoToken ?><label class="form-label small" for="motivo">Motivo (lo vede il socio)</label>
      <input class="form-control form-control-sm mb-2" id="motivo" name="motivo" maxlength="255" required>
      <button class="btn btn-sm btn-danger" type="submit" name="azione" value="respingi">Respingi la nota</button></form></details>
  <?php endif; ?>
  <?php if ($n['stato'] === 'rimborsata' && $contabile): ?>
  <details><summary class="btn btn-sm btn-outline-danger">Annulla il rimborso</summary>
    <form method="post" action="index.php?p=rimborso&amp;id=<?= $c ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 24rem; z-index: 5">
      <?= $campoToken ?><p class="small mb-2">Toglie le uscite dalla prima nota e i carichi dal magazzino; la nota torna da rimborsare.</p>
      <button class="btn btn-sm btn-danger" type="submit" name="azione" value="annulla-rimborso">Annulla il rimborso</button></form></details>
  <?php endif; ?>
  <?php if (Rimborsi::puoModificare($n)): ?>
  <details><summary class="btn btn-sm btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
    <form method="post" action="index.php?p=rimborso&amp;id=<?= $c ?>" class="mt-2"><?= $campoToken ?>
      <button class="btn btn-sm btn-danger" type="submit" name="azione" value="elimina">Elimina definitivamente</button></form></details>
  <?php endif; ?>
</div>

<?php if ($contabile && in_array($n['stato'], ['presentata', 'approvata'], true)):
    $daApprovare = $n['stato'] === 'presentata';
    // Dopo un errore i campi restano come li si era scritti.
    $scritto = static fn(string $k, string $serie): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : $serie; ?>
<form method="post" action="index.php?p=rimborso&amp;id=<?= $c ?>" class="card card-body" style="max-width: 40rem" data-gic="rimborsa">
  <?= $campoToken ?>
  <h2 class="h6"><?= $daApprovare ? 'Approva e rimborsa' : 'Registra il rimborso' ?></h2>
  <div class="row g-2">
    <div class="col-sm-4"><label class="form-label small" for="data_r">Data</label><input class="form-control" type="date" id="data_r" name="data" required max="<?= date('Y-m-d') ?>" value="<?= $e($scritto('data', date('Y-m-d'))) ?>"></div>
    <div class="col-sm-4"><label class="form-label small" for="conto_r">Pagato da</label>
      <select class="form-select" id="conto_r" name="id_conto"><?php foreach (Contabilita::conti(true) as $k): ?><option value="<?= (int) $k['id_conto'] ?>"<?= $scritto('id_conto', '') === (string) $k['id_conto'] ? ' selected' : '' ?>><?= $e($k['nome']) ?> (€ <?= Contabilita::euro($k['saldo']) ?>)</option><?php endforeach; ?></select></div>
    <div class="col-sm-4"><label class="form-label small" for="metodo_r">Con</label>
      <select class="form-select" id="metodo_r" name="metodo" required><option value="">Scegli…</option><?php foreach (Contabilita::METODI as $k => $t): ?><option value="<?= $k ?>"<?= $scritto('metodo', '') === $k ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
  </div>
  <p class="small text-body-secondary mt-2 mb-2">Si registra un'uscita nella prima nota per ogni voce del rendiconto, e un carico in magazzino per ogni spesa con un articolo.</p>
  <button class="btn btn-primary align-self-start" type="submit" name="azione" value="<?= $daApprovare ? 'approva-rimborsa' : 'rimborsa' ?>"><i class="bi bi-cash-coin" aria-hidden="true"></i> <?= $daApprovare ? 'Approva e rimborsa' : 'Rimborsa' ?> € <?= Contabilita::euro($n['totale']) ?></button>
</form>
<?php endif; ?>
