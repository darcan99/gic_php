<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riunione.php
 *  Descrizione ..: Scheda di una riunione. Tutti vedono la convocazione e,
 *                  a verbale chiuso, presenze, verbale e delibere. Gli
 *                  admin registrano presenze e deleghe (con il numero
 *                  legale), scrivono il verbale con le delibere, lo
 *                  chiudono e registrano le cariche elette.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 *  0.14.0 2026-12-17  D.Candela  Invio della convocazione per email, con chi l'ha ricevuta e chi non ha l'indirizzo.
 *  0.19.0 2026-12-17  D.Candela  Riquadro «Documenti» collegati alla riunione (verbale firmato, allegati).
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$e = [Viste::class, 'esc'];
$r = Riunioni::scheda($id);
if ($r === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Riunione non trovata. <a href="index.php?p=riunioni" class="alert-link">Torna alle riunioni</a></div>';
    return;
}
$errore = '';
$bozzaVerbale = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = (string) ($_POST['azione'] ?? '');
    $ancora = '';
    try {
        switch ($azione) {
            case 'presenze':
                Riunioni::salvaPresenze($id, (array) ($_POST['modo'] ?? []), (array) ($_POST['delegato'] ?? []));
                Auth::messaggio('successo', 'Presenze salvate.');
                $ancora = '#presenze';
                break;
            case 'verbale':
                $bozzaVerbale = $_POST;
                Riunioni::salvaVerbale($id, $_POST);
                Auth::messaggio('successo', 'Verbale salvato (bozza).');
                $ancora = '#verbale';
                break;
            case 'chiudi':
                Riunioni::chiudi($id);
                Auth::messaggio('successo', 'Verbale chiuso e numerato.');
                break;
            case 'riapri':
                Riunioni::riapri($id);
                Auth::messaggio('successo', 'Verbale riaperto: numero tolto, si può correggere.');
                break;
            case 'email':
                $esito = Riunioni::inviaConvocazione($id, empty($_POST['tutti']));
                Auth::messaggio($esito['errori'] === [] ? 'successo' : 'avviso', "Convocazione inviata a {$esito['inviate']} soci."
                    . ($esito['errori'] !== [] ? ' Non partite: ' . implode('; ', $esito['errori']) . '.' : '')
                    . ($esito['senza'] !== [] ? ' Senza indirizzo email: ' . implode(', ', $esito['senza']) . '.' : ''));
                $ancora = '#email';
                break;
            case 'annulla':
                Riunioni::annulla($id);
                Auth::messaggio('successo', 'Riunione annullata.');
                break;
            case 'ripristina':
                Riunioni::ripristina($id);
                Auth::messaggio('successo', 'Riunione di nuovo convocata.');
                break;
            case 'elimina':
                Riunioni::elimina($id);
                Auth::messaggio('successo', 'Riunione eliminata.');
                header('Location: index.php?p=riunioni');
                exit;
            case 'elezione':
                $n = Organi::registraElezione($id, (int) ($_POST['id_organo'] ?? 0), (array) ($_POST['eletti'] ?? []), !empty($_POST['rinnovo']));
                Auth::messaggio('successo', "Registrate $n cariche.");
                $ancora = '#elezione';
                break;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: index.php?p=riunione&id=' . rawurlencode($id) . $ancora);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $r = Riunioni::scheda($id);
    }
}

$admin = Permessi::isAdmin();
$c = $e(rawurlencode($id));
$tok = Auth::campoToken();
$aperta = !$r['chiusa'] && $r['stato'] !== 'annullata';
$iniziata = $r['prima_convocazione'] <= date('Y-m-d H:i:s');
$quando = static fn(?string $dt): string => $dt === null ? '' : Viste::data(substr($dt, 0, 10)) . ' ore ' . substr($dt, 11, 5);
$badge = ['convocata' => 'text-bg-primary', 'svolta' => 'text-bg-success', 'annullata' => 'text-bg-secondary'];
$data = substr($r['prima_convocazione'], 0, 10);
$eletti = Db::righe('SELECT c.nome_socio, r.nome AS ruolo, o.nome AS organo FROM cariche c JOIN organi_ruoli r ON r.id_ruolo = c.id_ruolo JOIN organi o ON o.id_organo = r.id_organo
                      WHERE c.id_riunione = ? ORDER BY o.posizione, r.posizione, c.nome_socio', [$id]);
?>
<nav class="small mb-2"><a href="index.php?p=riunioni">Assemblee e riunioni</a></nav>
<div class="d-flex flex-wrap align-items-center gap-2 mb-1">
  <h1 class="h3 mb-0"><?= $e(Riunioni::titolo($r)) ?></h1>
  <span class="badge <?= $badge[$r['stato']] ?>" data-gic="stato"><?= Riunioni::STATI[$r['stato']] ?></span>
  <?php if ($r['chiusa']): ?><span class="badge text-bg-light border" data-gic="numero">verbale n. <?= (int) $r['numero'] ?>/<?= (int) $r['anno'] ?></span><?php endif; ?>
</div>
<p class="mb-1"><b>Prima convocazione:</b> <?= $quando($r['prima_convocazione']) ?><?= $r['seconda_convocazione'] ? ' · <b>seconda:</b> ' . $quando($r['seconda_convocazione']) : '' ?></p>
<p class="mb-1"><b>Luogo:</b> <?= $e($r['luogo']) ?><?= $r['collegamento'] ? ' · <b>online:</b> ' . (preg_match('#^https?://#i', $r['collegamento']) ? '<a href="' . $e($r['collegamento']) . '" rel="noopener" target="_blank">' . $e($r['collegamento']) . '</a>' : $e($r['collegamento'])) : '' ?></p>
<?php if ($r['note_convocazione']): ?><p class="small text-body-secondary"><?= nl2br($e($r['note_convocazione'])) ?></p><?php endif; ?>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<div class="d-flex flex-wrap gap-2 align-items-start my-3">
  <a class="btn btn-sm btn-outline-secondary" href="index.php?p=riunione-stampa&amp;id=<?= $c ?>&amp;cosa=convocazione" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Avviso di convocazione</a>
  <?php if ($admin && $r['stato'] !== 'annullata'): ?><?= Stampa::pulsante('riunione-stampa', ['id' => $id, 'cosa' => 'presenze'], 'Foglio presenze', 'btn btn-sm btn-outline-secondary') ?><?php endif; ?>
  <?php if ($r['chiusa'] || ($admin && $r['stato'] !== 'annullata')): ?>
  <a class="btn btn-sm btn-outline-secondary" href="index.php?p=riunione-stampa&amp;id=<?= $c ?>&amp;cosa=verbale" target="_blank"><i class="bi bi-file-earmark-text" aria-hidden="true"></i> <?= $r['chiusa'] ? 'Verbale' : 'Bozza del verbale' ?></a>
  <?php endif; ?>
  <?php if ($admin && $aperta): ?>
  <a class="btn btn-sm btn-outline-primary" href="index.php?p=riunione-modulo&amp;id=<?= $c ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica la convocazione</a>
  <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>"><?= $tok ?><button class="btn btn-sm btn-outline-warning" type="submit" name="azione" value="annulla">Annulla la riunione</button></form>
  <?php endif; ?>
  <?php if ($admin && $r['stato'] === 'annullata'): ?>
  <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>"><?= $tok ?><button class="btn btn-sm btn-outline-primary" type="submit" name="azione" value="ripristina">Riporta a convocata</button></form>
  <?php endif; ?>
  <?php if ($admin && !$r['chiusa']): ?>
  <details><summary class="btn btn-sm btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
    <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>" class="mt-2"><?= $tok ?><button class="btn btn-sm btn-danger" type="submit" name="azione" value="elimina">Elimina definitivamente</button></form></details>
  <?php endif; ?>
  <?php if ($admin && $r['chiusa']): ?>
  <details><summary class="btn btn-sm btn-outline-danger">Riapri il verbale</summary>
    <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 24rem; z-index: 5"><?= $tok ?>
      <p class="small mb-2">Toglie il numero al verbale e alle delibere per correggerli. Si può solo per l'ultimo verbale del libro.</p>
      <button class="btn btn-sm btn-danger" type="submit" name="azione" value="riapri">Riapri</button></form></details>
  <?php endif; ?>
</div>

<h2 class="h5">Ordine del giorno</h2>
<?php if (!$r['chiusa']): ?>
<ol data-gic="odg"><?php foreach ($r['punti'] as $p): ?><li><?= $e($p['titolo']) ?></li><?php endforeach; ?></ol>
<?php elseif ($r['chiusa']): ?>
<p class="small text-body-secondary">Tenuta in <?= $r['tenuta_in'] ?> convocazione<?= $r['ora_inizio'] ? ', dalle ' . substr($r['ora_inizio'], 0, 5) : '' ?><?= $r['ora_fine'] ? ' alle ' . substr($r['ora_fine'], 0, 5) : '' ?>.
  Presiede <?= $e($r['presidente']) ?>, verbalizza <?= $e($r['segretario']) ?>.</p>
<ol class="gic-verbale" data-gic="verbale-chiuso">
  <?php foreach ($r['punti'] as $p): ?>
  <li class="mb-3"><b><?= $e($p['titolo']) ?></b>
    <div class="mt-1"><?= nl2br($e($p['verbale'])) ?></div>
    <?php foreach ($p['delibere'] as $d): ?>
    <div class="border-start border-3 ps-2 mt-2 <?= $d['esito'] === 'approvata' ? 'border-success' : 'border-danger' ?>" data-gic="delibera">
      <b>Delibera n. <?= (int) $d['numero'] ?>/<?= (int) $d['anno'] ?></b> — <?= $d['esito'] === 'approvata' ? 'approvata' : 'respinta' ?>
      <?= $d['favorevoli'] !== null || $d['contrari'] !== null ? '(' . (int) $d['favorevoli'] . ' favorevoli, ' . (int) $d['contrari'] . ' contrari, ' . (int) $d['astenuti'] . ' astenuti)' : '' ?>
      <div><?= nl2br($e($d['testo'])) ?></div></div>
    <?php endforeach; ?>
  </li>
  <?php endforeach; ?>
</ol>
<?php endif; ?>

<?php if ($r['chiusa']): $q = Riunioni::quorum($r, (string) $r['tenuta_in']); ?>
<h2 class="h5 mt-4">Presenze</h2>
<p data-gic="quorum">Aventi diritto <?= $q['aventi'] ?>: presenti <?= $q['presenti'] ?>, per delega <?= $q['deleghe'] ?> — numero legale <?= Organi::QUORUM[$q['regola']] ?> (<?= $q['servono'] ?>).</p>
<ul class="small" data-gic="presenti">
  <?php foreach ($r['presenze'] as $p): ?><li><?= $e($p['nome_socio']) ?><?= $p['modo'] === 'delega' ? ' — per delega a ' . $e($p['nome_delegato'] ?? '?') : '' ?></li><?php endforeach; ?>
</ul>
<?php endif; ?>

<div class="mt-4"></div>
<?php $dcTipo = 'riunione'; $dcId = $id; $dcPuoCaricare = Permessi::isAdmin(); require GIC_ROOT . '/app/view/documenti-collegati.php'; ?>

<?php if ($eletti !== []): ?>
<h2 class="h5 mt-4">Cariche elette in questa riunione</h2>
<ul data-gic="eletti"><?php foreach ($eletti as $x): ?><li><?= $e($x['organo']) ?> — <?= $e($x['ruolo']) ?>: <?= $e($x['nome_socio']) ?></li><?php endforeach; ?></ul>
<?php endif; ?>

<?php if ($admin && $aperta):
    $aventi = Riunioni::aventiDiritto($r);
    $salvate = array_column($r['presenze'], null, 'id_socio');
    $votanti = array_filter($aventi, static fn(array $a): bool => ($salvate[$a['id_socio']]['modo'] ?? '') === 'presente');
    $qPrima = Riunioni::quorum($r, 'prima');
    $qSeconda = $r['seconda_convocazione'] ? Riunioni::quorum($r, 'seconda') : null;
    $imp = Organi::impostazioni();
?>
<section class="card card-body mt-4" id="presenze">
  <h2 class="h5">Presenze<?= $r['tipo'] === 'assemblea' ? ' e deleghe' : '' ?></h2>
  <div class="d-flex flex-wrap gap-3 mb-2" data-gic="quorum">
    <?php foreach (['prima' => $qPrima, 'seconda' => $qSeconda] as $conv => $q): if ($q === null) { continue; } ?>
    <div class="alert <?= $q['raggiunto'] ? 'alert-success' : 'alert-warning' ?> py-2 mb-0 small" data-quorum="<?= $conv ?>">
      <b><?= ucfirst($conv) ?> convocazione:</b> <?= $q['votanti'] ?> su <?= $q['aventi'] ?>, ne servono <?= $q['servono'] ?> (<?= Organi::QUORUM[$q['regola']] ?>)
      — <?= $q['raggiunto'] ? 'numero legale raggiunto' : 'numero legale non raggiunto' ?></div>
    <?php endforeach; ?>
  </div>
  <p class="small text-body-secondary"><?= $r['tipo'] === 'assemblea'
      ? 'Aventi diritto: i soci attivi' . ($imp['voto_solo_quota'] ? ' con la quota dell\'anno' : '') . '. Una delega va a un socio presente, al più ' . (int) $imp['deleghe_massime'] . ' per socio: segna prima i presenti e salva.'
      : 'Aventi diritto: i componenti in carica il giorno della riunione.' ?></p>
  <?php if ($aventi === []): ?>
  <div class="alert alert-light border">Nessun avente diritto<?= $r['tipo'] === 'organo' ? ': registra prima le cariche dell\'organo.' : '.' ?></div>
  <?php else: ?>
  <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>#presenze"><?= $tok ?>
    <div class="table-responsive" style="max-height: 28rem">
    <table class="table table-sm align-middle mb-2" data-gic="tabella-presenze">
      <thead><tr><th>Socio</th><th style="width: 10rem">Presenza</th><?= $r['tipo'] === 'assemblea' ? '<th>Delega a</th>' : '' ?></tr></thead>
      <tbody>
      <?php foreach ($aventi as $a): $s = (int) $a['id_socio']; $modo = $salvate[$s]['modo'] ?? 'assente'; ?>
        <tr>
          <td><?= $e($a['nome']) ?></td>
          <td><select class="form-select form-select-sm" name="modo[<?= $s ?>]" aria-label="Presenza di <?= $e($a['nome']) ?>">
            <option value="assente">assente</option><option value="presente"<?= $modo === 'presente' ? ' selected' : '' ?>>presente</option>
            <?php if ($r['tipo'] === 'assemblea'): ?><option value="delega"<?= $modo === 'delega' ? ' selected' : '' ?>>per delega</option><?php endif; ?></select></td>
          <?php if ($r['tipo'] === 'assemblea'): ?>
          <td><select class="form-select form-select-sm" name="delegato[<?= $s ?>]" aria-label="Delega di <?= $e($a['nome']) ?>"><option value="">—</option>
            <?php foreach ($votanti as $v): if ((int) $v['id_socio'] === $s) { continue; } ?><option value="<?= (int) $v['id_socio'] ?>"<?= (int) ($salvate[$s]['id_delegato'] ?? 0) === (int) $v['id_socio'] ? ' selected' : '' ?>><?= $e($v['nome']) ?></option><?php endforeach; ?></select></td>
          <?php endif; ?>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <button class="btn btn-primary btn-sm" type="submit" name="azione" value="presenze">Salva le presenze</button>
  </form>
  <?php endif; ?>
</section>

<?php $destinatari = Riunioni::destinatari($r); if ($destinatari !== []):
    $conEmail = array_filter($destinatari, static fn(array $d): bool => $d['email'] !== '');
    $ricevuta = array_filter($destinatari, static fn(array $d): bool => $d['ricevuta']);
    $senzaEmail = array_column(array_filter($destinatari, static fn(array $d): bool => $d['email'] === ''), 'nome');
    $errori = array_filter(Posta::registro(0, $id), static fn(array $i): bool => $i['esito'] === 'errore'); ?>
<section class="card card-body mt-4" id="email" data-gic="invio-email">
  <h2 class="h5">Convocazione per email</h2>
  <p class="mb-2" data-gic="conteggio-email"><?= count($destinatari) ?> aventi diritto: <?= count($conEmail) ?> con l'indirizzo, <?= count($ricevuta) ?> l'hanno già ricevuta.</p>
  <?php if ($senzaEmail !== []): ?><p class="small text-body-secondary">Senza indirizzo nella scheda (avvisali in altro modo): <?= $e(implode(', ', $senzaEmail)) ?>.</p><?php endif; ?>
  <?php if ($errori !== []): ?><p class="small text-danger">Invii non riusciti: <?= $e(implode('; ', array_map(static fn(array $i): string => ($i['nome'] ?? $i['destinatario']) . ' (' . $i['errore'] . ')', array_slice($errori, 0, 5)))) ?>.</p><?php endif; ?>
  <?php if (!Posta::attiva()): ?>
  <div class="alert alert-light border mb-0">L'invio delle email è spento: si accende in <a href="index.php?p=configurazione#email">Configurazione</a>.</div>
  <?php else: ?>
  <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>#email" class="d-flex flex-wrap gap-2 align-items-start"><?= $tok ?>
    <button class="btn btn-primary btn-sm" type="submit" name="azione" value="email"<?= count($conEmail) === count($ricevuta) ? ' disabled' : '' ?>><i class="bi bi-send" aria-hidden="true"></i> Invia a chi non l'ha ancora ricevuta (<?= count($conEmail) - count($ricevuta) ?>)</button>
  </form>
  <?php if ($ricevuta !== []): ?>
  <details class="mt-2"><summary class="small">Invia di nuovo a tutti (dopo una correzione della convocazione)</summary>
    <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>#email" class="mt-2"><?= $tok ?><input type="hidden" name="tutti" value="1">
      <button class="btn btn-outline-primary btn-sm" type="submit" name="azione" value="email">Invia a tutti i <?= count($conEmail) ?> con l'indirizzo</button></form></details>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php
    $v = $bozzaVerbale ?? [];
    $presidenza = Organi::inCarica($data);
    $organoRif = $r['tipo'] === 'organo' ? $r['nome_organo'] : (array_key_first($presidenza) ?? '');
    $ruoloDi = static function (string $ruolo) use ($presidenza, $organoRif): string {
        foreach ($presidenza[$organoRif] ?? [] as $x) {
            if ($x['ruolo'] === $ruolo) {
                return (string) $x['nome_socio'];
            }
        }
        return '';
    };
    $val = static fn(string $k, ?string $dalDb): string => is_string($v[$k] ?? null) ? $v[$k] : (string) $dalDb;
?>
<section class="card card-body mt-4" id="verbale">
  <h2 class="h5">Verbale</h2>
  <?php if (!$iniziata): ?><p class="small text-body-secondary">La riunione non è ancora cominciata: il verbale si può preparare, ma si chiude dopo.</p><?php endif; ?>
  <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>#verbale"><?= $tok ?>
    <datalist id="soci-nomi"><?php foreach (Db::righe('SELECT label_socio FROM soci WHERE attivo = 1 ORDER BY label_socio') as $s): ?><option value="<?= $e($s['label_socio']) ?>"><?php endforeach; ?></datalist>
    <div class="row g-2 mb-3">
      <div class="col-md-3"><label class="form-label small" for="tenuta_in">Tenuta in</label>
        <select class="form-select" id="tenuta_in" name="tenuta_in"><option value="">—</option><option value="prima"<?= $val('tenuta_in', $r['tenuta_in']) === 'prima' ? ' selected' : '' ?>>prima convocazione</option>
          <?php if ($r['seconda_convocazione']): ?><option value="seconda"<?= $val('tenuta_in', $r['tenuta_in']) === 'seconda' ? ' selected' : '' ?>>seconda convocazione</option><?php endif; ?></select></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="ora_inizio">Inizio</label><input class="form-control" type="time" id="ora_inizio" name="ora_inizio" value="<?= $e(substr($val('ora_inizio', $r['ora_inizio']), 0, 5)) ?>"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="ora_fine">Fine</label><input class="form-control" type="time" id="ora_fine" name="ora_fine" value="<?= $e(substr($val('ora_fine', $r['ora_fine']), 0, 5)) ?>"></div>
      <div class="col-md-5"></div>
      <div class="col-md-6"><label class="form-label small" for="presidente">Presiede</label><input class="form-control" id="presidente" name="presidente" list="soci-nomi" maxlength="204" value="<?= $e($val('presidente', $r['presidente'] ?? $ruoloDi('Presidente'))) ?>"></div>
      <div class="col-md-6"><label class="form-label small" for="segretario">Verbalizza</label><input class="form-control" id="segretario" name="segretario" list="soci-nomi" maxlength="204" value="<?= $e($val('segretario', $r['segretario'] ?? $ruoloDi('Segretario'))) ?>"></div>
    </div>
    <?php foreach ($r['punti'] as $i => $p): $pid = $e($p['id_punto']);
        $delibere = is_array($v['delibere'][$p['id_punto']] ?? null) ? array_values(array_filter($v['delibere'][$p['id_punto']], 'is_array')) : $p['delibere']; ?>
    <fieldset class="border rounded p-2 mb-3" data-punto="<?= $pid ?>">
      <legend class="fs-6 fw-semibold float-none w-auto px-1 mb-1"><?= $i + 1 ?>. <?= $e($p['titolo']) ?></legend>
      <textarea class="form-control mb-2" name="verbale[<?= $pid ?>]" rows="4" aria-label="Verbale del punto <?= $i + 1 ?>" placeholder="Discussione e decisioni sul punto"><?= $e(is_string($v['verbale'][$p['id_punto']] ?? null) ? $v['verbale'][$p['id_punto']] : $p['verbale']) ?></textarea>
      <?php foreach ([...$delibere, ...array_fill(0, 1, ['testo' => '', 'favorevoli' => '', 'contrari' => '', 'astenuti' => '', 'esito' => ''])] as $k => $d): $nome = "delibere[$pid][$k]"; $nuova = $k >= count($delibere); ?>
      <div class="row g-2 align-items-end mb-2 <?= $nuova ? 'gic-delibera-nuova' : '' ?>">
        <div class="col-lg-6"><label class="form-label small mb-0" for="<?= $pid . '-' . $k ?>"><?= $nuova ? 'Nuova delibera' : 'Delibera' ?></label>
          <textarea class="form-control form-control-sm" id="<?= $pid . '-' . $k ?>" name="<?= $nome ?>[testo]" rows="2"><?= $e($d['testo']) ?></textarea></div>
        <div class="col-4 col-lg-1"><label class="form-label small mb-0">Sì</label><input class="form-control form-control-sm" inputmode="numeric" name="<?= $nome ?>[favorevoli]" value="<?= $e((string) $d['favorevoli']) ?>" aria-label="Favorevoli"></div>
        <div class="col-4 col-lg-1"><label class="form-label small mb-0">No</label><input class="form-control form-control-sm" inputmode="numeric" name="<?= $nome ?>[contrari]" value="<?= $e((string) $d['contrari']) ?>" aria-label="Contrari"></div>
        <div class="col-4 col-lg-1"><label class="form-label small mb-0">Ast.</label><input class="form-control form-control-sm" inputmode="numeric" name="<?= $nome ?>[astenuti]" value="<?= $e((string) $d['astenuti']) ?>" aria-label="Astenuti"></div>
        <div class="col-8 col-lg-2"><select class="form-select form-select-sm" name="<?= $nome ?>[esito]" aria-label="Esito"><option value="">esito…</option>
          <option value="approvata"<?= $d['esito'] === 'approvata' ? ' selected' : '' ?>>approvata</option><option value="respinta"<?= $d['esito'] === 'respinta' ? ' selected' : '' ?>>respinta</option></select></div>
        <div class="col-4 col-lg-1"><?php if (!$nuova): ?><div class="form-check"><input class="form-check-input" type="checkbox" name="<?= $nome ?>[togli]" value="1" id="togli-<?= $pid . '-' . $k ?>"><label class="form-check-label small" for="togli-<?= $pid . '-' . $k ?>">togli</label></div><?php endif; ?></div>
      </div>
      <?php endforeach; ?>
    </fieldset>
    <?php endforeach; ?>
    <div class="d-flex flex-wrap gap-2">
      <button class="btn btn-primary" type="submit" name="azione" value="verbale">Salva il verbale</button>
    </div>
  </form>
  <?php if ($iniziata): ?>
  <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>" class="mt-3 border-top pt-3"><?= $tok ?>
    <p class="small mb-2">Chiudendo, il verbale e le delibere prendono il numero del libro <?= $e(Riunioni::nomeLibro($r['libro'])) ?> per il <?= substr($data, 0, 4) ?> e non si modificano più; i soci li possono leggere.</p>
    <button class="btn btn-success" type="submit" name="azione" value="chiudi"><i class="bi bi-lock" aria-hidden="true"></i> Chiudi il verbale</button>
  </form>
  <?php endif; ?>
</section>
<?php endif; ?>

<?php if ($admin && $r['stato'] !== 'annullata' && $iniziata): $organi = Organi::organi(true); $soci = Db::righe('SELECT id_socio, label_socio FROM soci WHERE attivo = 1 ORDER BY label_socio'); ?>
<section class="card card-body mt-4" id="elezione">
  <h2 class="h5">Registra le cariche elette</h2>
  <p class="small text-body-secondary">Le nuove cariche partono dal <?= Viste::data($data) ?>. Con il rinnovo, quelle in corso dell'organo si chiudono il giorno prima.</p>
  <?php foreach ($organi as $o): if ($o['ruoli'] === []) { continue; } ?>
  <details class="mb-2" data-elezione="<?= (int) $o['id_organo'] ?>"><summary class="fw-semibold"><?= $e($o['nome']) ?></summary>
    <form method="post" action="index.php?p=riunione&amp;id=<?= $c ?>#elezione" class="mt-2"><?= $tok ?>
      <input type="hidden" name="id_organo" value="<?= (int) $o['id_organo'] ?>">
      <div class="row g-2">
        <?php foreach ($o['ruoli'] as $ru): ?>
        <div class="col-md-6"><label class="form-label small" for="el-<?= (int) $ru['id_ruolo'] ?>"><?= $e($ru['nome']) ?><?= $ru['unico'] ? '' : ' (più di uno: Ctrl o Cmd per sceglierne altri)' ?></label>
          <select class="form-select form-select-sm" id="el-<?= (int) $ru['id_ruolo'] ?>" name="eletti[<?= (int) $ru['id_ruolo'] ?>][]"<?= $ru['unico'] ? '' : ' multiple size="5"' ?>>
            <?= $ru['unico'] ? '<option value="">—</option>' : '' ?><?php foreach ($soci as $s): ?><option value="<?= (int) $s['id_socio'] ?>"><?= $e($s['label_socio']) ?></option><?php endforeach; ?></select></div>
        <?php endforeach; ?>
      </div>
      <div class="form-check mt-2"><input class="form-check-input" type="checkbox" id="rinnovo-<?= (int) $o['id_organo'] ?>" name="rinnovo" value="1" checked>
        <label class="form-check-label" for="rinnovo-<?= (int) $o['id_organo'] ?>">Rinnovo dell'intero organo: chiudi le cariche in corso</label></div>
      <button class="btn btn-sm btn-primary mt-2" type="submit" name="azione" value="elezione">Registra</button>
    </form>
  </details>
  <?php endforeach; ?>
</section>
<?php endif; ?>
