<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riconsegna.php
 *  Descrizione ..: Riconsegna del materiale di un socio, tutto insieme
 *                  (?tipo=attivita|progetto&trasf=ID, R-MOV-5). I pezzi
 *                  ancora in giro sono già compilati: si corregge solo se
 *                  manca qualcosa. Permesso «movimentazione».
 *  Versione .....: 0.27.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.27.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigi('movimentazione');
$tipo = ($_GET['tipo'] ?? '') === 'progetto' ? 'progetto' : 'attivita';
$idTrasf = is_string($_GET['trasf'] ?? null) ? $_GET['trasf'] : '';
$t = Movimentazione::trasferimento($tipo, $idTrasf);
if ($t === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Trasferimento non trovato (forse già eliminato).</div>';
    return;
}
$dest = (string) $t['id_padre'];
$ritorno = Viste::urlDestinazione($tipo, $dest);
$magazziniere = (string) (Movimentazione::mioMagazziniere() ?? $t['id_magazziniere'] ?? '');
$data = date('Y-m-d');
$pezzi = null; // null: modulo appena aperto, si propone tutto
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $magazziniere = is_string($_POST['id_magazziniere'] ?? null) ? $_POST['id_magazziniere'] : '';
    $data = is_string($_POST['data'] ?? null) ? $_POST['data'] : '';
    $pezzi = Movimentazione::scelti(is_array($_POST['pezzi'] ?? null) ? $_POST['pezzi'] : []);
    try {
        $n = Movimentazione::riconsegnaMolti($tipo, $idTrasf, $pezzi, $data, ctype_digit($magazziniere) ? (int) $magazziniere : null);
        $resta = array_sum(Movimentazione::inGiroSocio($tipo, $dest, (int) $t['id_socio']));
        Auth::messaggio('successo', ($n === 1 ? 'Riconsegna registrata.' : "Riconsegna registrata: $n articoli.")
            . ($resta === 0 ? ' Il socio ha restituito tutto.' : ($resta === 1 ? ' Resta in giro 1 pezzo.' : " Restano in giro $resta pezzi.")), 'materiale');
        header('Location: ' . $ritorno);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$giro = [];
foreach (Movimentazione::inGiroSocio($tipo, $dest, (int) $t['id_socio']) as $cod => $n) {
    // Come R-MOV-2: mai oltre l'in giro della destinazione.
    $n = min($n, Movimentazione::inGiroDestinazione($tipo, $dest, (string) $cod));
    if ($n > 0) {
        $giro[] = ['codice' => (string) $cod, 'label' => (string) (Magazzino::articolo((string) $cod)['label_articolo'] ?? $cod), 'pezzi' => $n];
    }
}
usort($giro, static fn(array $a, array $b): int => strcasecmp($a['label'], $b['label']));
$e = [Viste::class, 'esc'];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="<?= $e($ritorno) ?>">Torna al materiale</a></nav>
<h1 class="h3 mb-1">Riconsegna materiale</h1>
<p class="text-body-secondary mb-3">Socio che riconsegna: <strong><?= $e($t['socio'] ?? '—') ?></strong></p>
<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>
<?php if ($giro === []): ?>
<div class="alert alert-info">Questo socio non ha materiale in giro da riconsegnare. <a class="alert-link" href="<?= $e($ritorno) ?>">Torna indietro</a></div>
<?php else: ?>
<form method="post" action="index.php?p=riconsegna&amp;tipo=<?= $tipo ?>&amp;trasf=<?= $e(rawurlencode($idTrasf)) ?>" class="card card-body mb-3" style="max-width: 56rem" data-gic="consegna-molti">
  <?= Auth::campoToken() ?>
  <div class="row g-3 mb-3">
    <div class="col-sm-8"><label class="form-label" for="id_magazziniere">Magazziniere che riceve</label>
      <select class="form-select" id="id_magazziniere" name="id_magazziniere">
        <option value="">—</option>
        <?php foreach (Movimentazione::magazzinieriDaProporre(ctype_digit($magazziniere) ? (int) $magazziniere : null) as $m): ?>
        <option value="<?= $m['id_magazziniere'] ?>"<?= (string) $m['id_magazziniere'] === $magazziniere ? ' selected' : '' ?>><?= $e($m['label']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-sm-4"><label class="form-label" for="data">Data</label>
      <input class="form-control" type="date" id="data" name="data" required value="<?= $e($data) ?>"></div>
  </div>
  <p class="small text-body-secondary mb-2">I pezzi sono già compilati con tutto quello che il socio ha in giro. Se manca qualcosa correggi il numero, o svuota la casella: il resto rimane in giro.</p>
  <div class="table-responsive border rounded mb-3">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>Articolo</th><th class="text-center">In giro</th><th style="width: 8rem">Riconsegnati</th></tr></thead>
    <tbody>
    <?php foreach ($giro as $g): ?>
      <tr data-articolo="<?= $e($g['codice']) ?>">
        <td><?= $e($g['label']) ?> <span class="small text-body-secondary font-monospace"><?= $e($g['codice']) ?></span></td>
        <td class="text-center"><?= $g['pezzi'] ?></td>
        <td><input class="form-control form-control-sm" type="number" min="0" max="<?= $g['pezzi'] ?>" name="pezzi[<?= $e($g['codice']) ?>]" aria-label="Pezzi riconsegnati di <?= $e($g['label']) ?>" value="<?= $e($pezzi === null ? (string) $g['pezzi'] : ($pezzi[$g['codice']] ?? '')) ?>"></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>
  <div class="d-flex align-items-center gap-2">
    <button class="btn btn-success" type="submit">Riconsegna</button>
    <a class="btn btn-link" href="<?= $e($ritorno) ?>">Annulla</a>
    <span class="small text-body-secondary ms-auto" data-gic="scelti" aria-live="polite"></span>
  </div>
  <script src="assets/js/consegna.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</form>
<?php endif; ?>
