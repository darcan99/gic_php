<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/corso-esiti.php
 *  Descrizione ..: Gli esiti di fine corso in un solo elenco (R-SCU-12):
 *                  frequenza e requisiti accanto a ogni allievo, esito già
 *                  proposto, un solo salvataggio. Per admin e direttore.
 *  Versione .....: 0.32.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.32.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$corso = Scuola::corso($id);
if ($corso === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Corso non trovato. <a href="index.php?p=corsi" class="alert-link">Torna ai corsi</a></div>';
    return;
}
Scuola::esigiGestione($corso);
$ritorno = 'index.php?p=corso&id=' . rawurlencode($id);
$aperto = !in_array($corso['stato'], ['concluso', 'annullato'], true);
$errore = '';
$inviato = $_SERVER['REQUEST_METHOD'] === 'POST';
$scelti = $inviato && is_array($_POST['esito'] ?? null) ? array_filter($_POST['esito'], 'is_string') : [];
$forzati = $inviato && is_array($_POST['forza'] ?? null) ? array_map('strval', array_keys($_POST['forza'])) : [];
$concludi = $inviato ? ($_POST['concludi'] ?? '') === '1' : $corso['data_fine'] !== null && $corso['data_fine'] <= date('Y-m-d');
if ($inviato) {
    try {
        if (($_POST['completo'] ?? '') !== '1') {
            throw new RegolaEccezione('Il modulo è arrivato incompleto: riprova.');
        }
        $n = Scuola::salvaEsiti($corso, $scelti, $forzati, $aperto && $concludi);
        Auth::messaggio('successo', ($n === 0 ? 'Nessun esito cambiato' : ($n === 1 ? '1 esito salvato' : "$n esiti salvati")) . ($aperto && $concludi ? '; il corso è concluso.' : '.'));
        header('Location: ' . $ritorno);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$iscritti = Scuola::iscritti($corso);
$attivi = array_filter($iscritti, static fn(array $i): bool => $i['ritirato_il'] === null);
$ritirati = array_filter($iscritti, static fn(array $i): bool => $i['ritirato_il'] !== null);
$e = [Viste::class, 'esc'];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=corsi">Corsi</a> › <a href="<?= $e($ritorno) ?>"><?= $e($corso['titolo']) ?></a></nav>
<h1 class="h3 mb-1">Esiti di fine corso</h1>
<p class="text-body-secondary">Dove si può l'esito è già proposto, da frequenza e requisiti: controlla, correggi e salva una volta sola.</p>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($attivi === []): ?>
<div class="alert alert-info" data-gic="nessuno">Nessun allievo da valutare.</div>
<?php else: ?>
<form method="post" action="index.php?p=corso-esiti&amp;id=<?= $e(rawurlencode($id)) ?>" data-gic="esiti">
  <?= Auth::campoToken() ?>
  <div class="table-responsive"><table class="table align-middle">
    <thead><tr><th>Nome</th><th class="text-center">Frequenza</th><th>Requisiti</th><th style="min-width: 14rem">Esito</th></tr></thead>
    <tbody>
    <?php foreach ($attivi as $i): $c = $i['id_iscritto'];
        $proposto = $i['esito'] === null ? Scuola::esitoProposto($i, $corso) : '';
        $valore = $scelti[$c] ?? ($i['esito'] ?? $proposto); ?>
      <tr data-iscritto="<?= $e($c) ?>">
        <td><a href="index.php?p=iscritto&amp;id=<?= $e(rawurlencode($c)) ?>"><?= $e($i['nome']) ?></a></td>
        <td class="text-center"><?php if ($i['frequenza'] === null): ?>—<?php else: ?><span class="<?= $i['frequenza'] < (int) $corso['presenze_minime'] ? 'text-danger fw-semibold' : '' ?>"><?= $i['frequenza'] ?>%</span><?php endif; ?></td>
        <td class="small"><?= $i['mancanti'] === [] ? '<span class="text-success">completi</span>' : '<span class="text-danger">Mancano: ' . $e(implode(', ', $i['mancanti'])) . '</span>' ?></td>
        <td><select class="form-select form-select-sm" name="esito[<?= $e($c) ?>]" aria-label="Esito di <?= $e($i['nome']) ?>">
            <option value="">— da decidere</option>
            <?php foreach (Scuola::ESITI as $k => $l): if ($k === 'ritirato' && $i['esito'] !== 'ritirato') { continue; } ?><option value="<?= $k ?>"<?= $k === $valore ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
          <?php if ($proposto !== '' && !$inviato): ?><span class="small text-body-secondary" data-gic="proposto">proposto, non ancora salvato</span><?php endif; ?>
          <?php if ($i['mancanti'] !== []): ?><div class="form-check"><input class="form-check-input" type="checkbox" id="f-<?= $e($c) ?>" name="forza[<?= $e($c) ?>]" value="1"<?= in_array($c, $forzati, true) ? ' checked' : '' ?>><label class="form-check-label small" for="f-<?= $e($c) ?>">idoneo anche se manca qualcosa</label></div><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php if ($ritirati !== []): ?><p class="small text-body-secondary" data-gic="ritirati">Ritirati: <?= $e(implode(', ', array_column($ritirati, 'nome'))) ?>.</p><?php endif; ?>
  <?php if ($aperto): ?>
  <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="concludi" name="concludi" value="1"<?= $concludi ? ' checked' : '' ?>><label class="form-check-label" for="concludi">Segna il corso come concluso</label></div>
  <?php endif; ?>
  <input type="hidden" name="completo" value="1">
  <button class="btn btn-primary" type="submit">Salva gli esiti</button> <a class="btn btn-link" href="<?= $e($ritorno) ?>">Annulla</a>
</form>
<?php endif; ?>
