<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/consegna-articolo.php
 *  Descrizione ..: Consegna di un articolo partendo dalla sua scheda
 *                  (?articolo=CODICE): si scelgono destinazione, socio e
 *                  pezzi in un solo modulo (R-MOV-3). Permesso
 *                  «movimentazione».
 *  Versione .....: 0.25.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.25.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('movimentazione');
$codice = is_string($_GET['articolo'] ?? null) ? $_GET['articolo'] : '';
$a = Magazzino::articolo($codice);
if ($a === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Articolo non trovato. <a href="index.php?p=magazzino" class="alert-link">Torna al magazzino</a></div>';
    return;
}
$ritorno = 'index.php?p=articolo&codice=' . rawurlencode($codice);
$v = ['destinazione' => '', 'id_socio' => '', 'id_magazziniere' => (string) (Movimentazione::mioMagazziniere() ?? ''), 'pezzi' => '1', 'data' => date('Y-m-d')];
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($v) as $k) {
        $v[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
    }
    try {
        [$tipo, $dest] = array_pad(explode(':', $v['destinazione'], 2), 2, '');
        if (!isset(Movimentazione::DEST[$tipo]) || $dest === '') {
            throw new RegolaEccezione('Scegli il progetto o l\'attività.');
        }
        Movimentazione::consegna($tipo, $dest, (int) $v['id_socio'], ctype_digit($v['id_magazziniere']) ? (int) $v['id_magazziniere'] : null, $codice, $v['pezzi'], $v['data']);
        Auth::messaggio('successo', 'Consegna registrata.');
        header('Location: ' . $ritorno);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $a = Magazzino::articolo($codice) ?? $a;
    }
}
$dove = Movimentazione::destinazioni();
$disp = max(0, (int) $a['disponibilita']);
$e = [Viste::class, 'esc'];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=magazzino">Magazzino</a> › <a href="<?= $e($ritorno) ?>"><?= $e($codice) ?></a></nav>
<h1 class="h3 mb-1">Consegna <?= $e($a['label_articolo']) ?><?= Magazzino::segnoScadenza($a) ?></h1>
<p class="text-body-secondary mb-3">Pezzi disponibili: <strong data-gic="disponibili"><?= $disp ?></strong></p>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($a['rottamato'] || $disp === 0): ?>
<div class="alert alert-info"><?= $a['rottamato'] ? 'L\'articolo è rottamato: non si può consegnare.' : 'Nessun pezzo disponibile: sono tutti in giro, o la giacenza è zero.' ?> <a class="alert-link" href="<?= $e($ritorno) ?>">Torna all'articolo</a></div>
<?php elseif ($dove['progetto'] === [] && $dove['attivita'] === []): ?>
<div class="alert alert-info">Il materiale si consegna per un'attività o un progetto: <a class="alert-link" href="index.php?p=attivita-modulo">registra prima l'attività</a> o <a class="alert-link" href="index.php?p=progetto-modulo">il progetto</a>.</div>
<?php else: ?>
<?php if (($a['stato_scadenza'] ?? null) === 'scaduto'): ?>
<div class="alert alert-warning" role="alert" data-gic="avviso-scaduto" style="max-width: 40rem"><strong>Articolo scaduto</strong> (fine <?= (int) $a['anno_scadenza'] ?>). Consegnalo solo per usi in cui non serve alla sicurezza delle persone.</div>
<?php endif; ?>
<form method="post" action="index.php?p=consegna-articolo&amp;articolo=<?= $e(rawurlencode($codice)) ?>" class="card card-body" style="max-width: 40rem">
  <?= Auth::campoToken() ?>
  <label class="form-label" for="destinazione">Per quale progetto o attività</label>
  <select class="form-select" id="destinazione" name="destinazione" required>
    <option value="">Scegli…</option>
    <?php foreach (['progetto' => 'Progetti aperti', 'attivita' => 'Attività recenti'] as $t => $gruppo): if ($dove[$t] === []) { continue; } ?>
    <optgroup label="<?= $gruppo ?>">
      <?php foreach ($dove[$t] as $d): $val = $t . ':' . $d['id']; ?><option value="<?= $e($val) ?>"<?= $val === $v['destinazione'] ? ' selected' : '' ?>><?= $e(mb_strimwidth((string) $d['nome'], 0, 90, '…')) ?></option><?php endforeach; ?>
    </optgroup>
    <?php endforeach; ?>
  </select>
  <div class="form-text mb-3">Per un progetto chiuso o un'attività più vecchia, apri la sua scheda, sezione Materiale.</div>
  <label class="form-label" for="id_socio">Socio che preleva</label>
  <select class="form-select mb-3" id="id_socio" name="id_socio" required>
    <option value="">Scegli il socio…</option>
    <?php foreach (Partecipanti::sociDaProporre(ctype_digit($v['id_socio']) ? [(int) $v['id_socio']] : []) as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= (string) $s['id_socio'] === $v['id_socio'] ? ' selected' : '' ?>><?= $e($s['label_socio']) ?></option><?php endforeach; ?>
  </select>
  <label class="form-label" for="id_magazziniere">Magazziniere</label>
  <select class="form-select mb-3" id="id_magazziniere" name="id_magazziniere">
    <option value="">—</option>
    <?php foreach (Movimentazione::magazzinieriDaProporre(ctype_digit($v['id_magazziniere']) ? (int) $v['id_magazziniere'] : null) as $m): ?><option value="<?= (int) $m['id_magazziniere'] ?>"<?= (string) $m['id_magazziniere'] === $v['id_magazziniere'] ? ' selected' : '' ?>><?= $e($m['label']) ?></option><?php endforeach; ?>
  </select>
  <div class="row g-3 mb-3">
    <div class="col-6"><label class="form-label" for="pezzi">Pezzi</label>
      <input class="form-control" type="number" min="1" max="<?= $disp ?>" id="pezzi" name="pezzi" required value="<?= $e($v['pezzi']) ?>"></div>
    <div class="col-6"><label class="form-label" for="data">Data</label>
      <input class="form-control" type="date" id="data" name="data" required value="<?= $e($v['data']) ?>"></div>
  </div>
  <div class="d-flex gap-2"><button class="btn btn-primary" type="submit">Consegna</button><a class="btn btn-link" href="<?= $e($ritorno) ?>">Annulla</a></div>
</form>
<?php endif; ?>
