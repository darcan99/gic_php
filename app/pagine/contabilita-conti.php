<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-conti.php
 *  Descrizione ..: Cassa e conti in banca o in posta: saldo iniziale con la
 *                  sua data, saldo di oggi, conti non più in uso.
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$errore = '';
$erroreDi = null;
$bozza = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $idConto = (int) ($_POST['id_conto'] ?? 0) ?: null;
    try {
        if (($_POST['azione'] ?? '') === 'elimina') {
            Contabilita::eliminaConto((int) $idConto);
            Auth::messaggio('successo', 'Conto eliminato.');
        } else {
            Contabilita::salvaConto($idConto, $_POST);
            Auth::messaggio('successo', $idConto === null ? 'Conto aggiunto.' : 'Conto salvato.');
        }
        header('Location: index.php?p=contabilita-conti');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $erroreDi = $idConto ?? 0;
        $bozza = $_POST;
    }
}

$e = [Viste::class, 'esc'];
$conti = Contabilita::conti();
$modulo = static function (?array $c) use ($e, $erroreDi, $bozza, $errore): string {
    $id = $c === null ? 0 : (int) $c['id_conto'];
    $v = $erroreDi === $id ? $bozza + ['attivo' => ''] : ($c ?? ['nome' => '', 'tipo' => 'banca', 'saldo_iniziale' => '0', 'data_saldo_iniziale' => date('Y') . '-01-01', 'attivo' => 1]);
    $saldo = $erroreDi === $id ? (string) $v['saldo_iniziale'] : Contabilita::euro($v['saldo_iniziale']);
    $h = $erroreDi === $id ? '<div class="alert alert-danger py-2" role="alert" data-gic="errore">' . $e($errore) . '</div>' : '';
    $h .= '<form method="post" action="index.php?p=contabilita-conti" class="row g-2 align-items-end"' . ($id ? ' data-conto="' . $id . '"' : ' data-gic="nuovo-conto"') . '>'
        . Auth::campoToken() . '<input type="hidden" name="id_conto" value="' . $id . '">'
        . '<div class="col-md-3"><label class="form-label small" for="nome' . $id . '">Nome</label><input class="form-control" id="nome' . $id . '" name="nome" maxlength="100" required value="' . $e($v['nome']) . '"></div>'
        . '<div class="col-md-2"><label class="form-label small" for="tipo' . $id . '">Tipo</label><select class="form-select" id="tipo' . $id . '" name="tipo">';
    foreach (Contabilita::TIPI_CONTO as $k => $t) {
        $h .= '<option value="' . $k . '"' . ($v['tipo'] === $k ? ' selected' : '') . '>' . $t . '</option>';
    }
    $h .= '</select></div>'
        . '<div class="col-md-2"><label class="form-label small" for="saldo' . $id . '">Saldo iniziale (€)</label><input class="form-control text-end" id="saldo' . $id . '" name="saldo_iniziale" inputmode="decimal" value="' . $e($saldo) . '"></div>'
        . '<div class="col-md-2"><label class="form-label small" for="dsaldo' . $id . '">alla data</label><input class="form-control" type="date" id="dsaldo' . $id . '" name="data_saldo_iniziale" required value="' . $e($v['data_saldo_iniziale']) . '"></div>'
        . '<div class="col-md-1"><div class="form-check mb-2"><input class="form-check-input" type="checkbox" id="attivo' . $id . '" name="attivo" value="1"' . (!empty($v['attivo']) ? ' checked' : '') . '><label class="form-check-label small" for="attivo' . $id . '">In uso</label></div></div>'
        . '<div class="col-md-2 d-flex gap-1"><button class="btn btn-primary btn-sm" type="submit">' . ($id ? 'Salva' : 'Aggiungi') . '</button>';
    if ($id && (int) $c['movimenti'] === 0) {
        $h .= '<button class="btn btn-outline-danger btn-sm" type="submit" name="azione" value="elimina" title="Elimina il conto"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Elimina</span></button>';
    }
    return $h . '</div></form>';
};
?>
<nav class="small mb-2"><a href="index.php?p=contabilita">Contabilità</a></nav>
<h1 class="h3 mb-1">Conti</h1>
<p class="text-secondary small">La cassa contante e ogni conto in banca o in posta. Il saldo iniziale è quello alla data indicata: i movimenti
  si registrano da quella data in poi. Nel rendiconto le casse vanno nella riga «Cassa», gli altri in «Depositi bancari e postali».</p>
<?php foreach ($conti as $c): ?>
<div class="card card-body mb-2<?= $c['attivo'] ? '' : ' bg-body-tertiary' ?>">
  <div class="small text-body-secondary mb-1">Saldo a oggi <b class="<?= (float) $c['saldo'] < 0 ? 'text-danger' : 'text-body' ?>" data-gic="saldo-<?= (int) $c['id_conto'] ?>">€ <?= Contabilita::euro($c['saldo']) ?></b>
    · <?= (int) $c['movimenti'] ?> movimenti<?= $c['attivo'] ? '' : ' · non più in uso' ?></div>
  <?= $modulo($c) ?>
</div>
<?php endforeach; ?>
<h2 class="h5 mt-4">Aggiungi un conto</h2>
<div class="card card-body"><?= $modulo(null) ?></div>
