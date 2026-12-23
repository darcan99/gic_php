<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-impostazioni.php
 *  Descrizione ..: Impostazioni delle ricevute per chi gestisce la
 *                  contabilità (R-TES-3): le stesse della Configurazione,
 *                  dove il tesoriere non entra.
 *  Versione .....: 0.24.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.24.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiContabile();
$errore = '';
$ci = Ricevute::impostazioni();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Ricevute::salvaImpostazioni($_POST);
        Auth::messaggio('successo', 'Dati per la contabilità e le ricevute salvati.');
        header('Location: index.php?p=contabilita-impostazioni');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $ci = array_filter($_POST, 'is_string') + $ci;
    }
}
$gruppo = Configurazione::gruppo();
$e = [Viste::class, 'esc'];
?>
<nav class="small mb-2"><a href="index.php?p=contabilita">Contabilità</a></nav>
<h1 class="h3 mb-1">Impostazioni delle ricevute</h1>
<p class="text-secondary small">Dati dell'associazione da stampare sulle ricevute e sul rendiconto, e regime dell'imposta di bollo. Valgono per le ricevute emesse da ora in poi: quelle già emesse restano come sono.</p>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<div class="card card-body" style="max-width: 64rem">
  <?php $ciAzione = 'contabilita-impostazioni'; require GIC_ROOT . '/app/view/impostazioni-ricevute.php'; ?>
</div>
