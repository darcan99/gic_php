<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/associazione-modulo.php
 *  Descrizione ..: Modifica dei dati dell'associazione: valgono per ricevute,
 *                  rendiconti, convocazioni e per la pagina dei soci.
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.28.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiContabile();
$errore = '';
$v = Associazione::dati();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        Associazione::salvaDati($_POST);
        Auth::messaggio('successo', 'Dati dell\'associazione salvati.');
        header('Location: index.php?p=associazione');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $v = array_filter($_POST, 'is_string') + $v;
    }
}
$gruppo = Configurazione::gruppo();
$e = [Viste::class, 'esc'];
$campo = static fn(string $k, string $etichetta, string $classe, string $extra = '', string $aiuto = ''): string =>
    '<div class="' . $classe . '"><label class="form-label" for="' . $k . '">' . $etichetta . '</label><input class="form-control" id="' . $k . '" name="' . $k . '" value="' . Viste::esc($v[$k] ?? '') . '" ' . $extra . '>'
    . ($aiuto !== '' ? '<div class="form-text">' . $aiuto . '</div>' : '') . '</div>';
?>
<nav class="small mb-2"><a href="index.php?p=associazione">Dati associativi</a></nav>
<h1 class="h3 mb-1">Dati dell'associazione</h1>
<p class="small text-body-secondary">Si stampano su ricevute, rendiconti e convocazioni. Le ricevute già emesse restano come sono.</p>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<form method="post" action="index.php?p=associazione-modulo" class="card card-body" style="max-width: 60rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <?= $campo('denominazione', 'Denominazione', 'col-md-6', 'maxlength="200" placeholder="' . $e($gruppo['nome_gruppo'] ?? '') . '"', 'Vuota: si usa il nome del gruppo.') ?>
    <?= $campo('codice_fiscale', 'Codice fiscale', 'col-md-3', 'maxlength="16"') ?>
    <?= $campo('partita_iva', 'Partita IVA', 'col-md-3', 'maxlength="11" inputmode="numeric"', 'Se c\'è.') ?>
    <?= $campo('sede', 'Sede', 'col-md-6', 'maxlength="255"') ?>
    <?= $campo('iscrizione_runts', 'Iscrizione al RUNTS', 'col-md-3', 'maxlength="100" placeholder="Es. Rep. n. …"') ?>
    <?= $campo('data_costituzione', 'Costituita il', 'col-md-3', 'type="date"') ?>
    <?= $campo('email', 'Email', 'col-md-6', 'type="email" maxlength="255"') ?>
    <?= $campo('pec', 'PEC', 'col-md-6', 'type="email" maxlength="255"') ?>
    <?= $campo('telefono', 'Telefono', 'col-md-3', 'maxlength="50"') ?>
    <?= $campo('sito', 'Sito', 'col-md-4', 'maxlength="255"') ?>
    <?= $campo('iban', 'IBAN', 'col-md-5', 'maxlength="42"', 'I soci lo vedono: serve per versare la quota.') ?>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Salva</button><a class="btn btn-link" href="index.php?p=associazione">Annulla</a></div>
</form>
