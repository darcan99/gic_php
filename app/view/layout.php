<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/view/layout.php
 *  Descrizione ..: Cornice comune a tutte le pagine: barra, messaggi, piede
 *                  con versione e collegamento al codice sorgente.
 *
 *                  Il collegamento al sorgente non è un ornamento: la AGPL
 *                  chiede di offrirlo a chi usa l'applicativo in rete.
 *  Versione .....: 0.11.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.2.0  2026-12-16  D.Candela  Prima stesura.
 *  0.3.0  2026-12-16  D.Candela  Voce Soci nel menu.
 *  0.4.0  2026-12-16  D.Candela  Voci del magazzino nel menu; menu raccolto sotto i 1200 px.
 *  0.5.0  2026-12-16  D.Candela  Logo del gruppo nella barra e come icona; voce
 *                                Configurazione; menu raccolto sotto i 1400 px.
 *  0.6.0  2026-12-16  D.Candela  Voci Attività e Progetti nel menu.
 *  0.7.0  2026-12-16  D.Candela  Voce Rendiconto nel menu.
 *  0.8.0  2026-12-16  D.Candela  Pulsante «Torna all'avvio guidato».
 *  0.9.0  2026-12-16  D.Candela  Voce Pianificazione nel menu.
 *  0.10.0 2026-12-17  D.Candela  Voce Contabilità nel menu, solo per gli admin.
 *  0.11.0 2026-12-17  D.Candela  Voce Rimborsi nel menu, per gli admin e per chi ha un socio collegato.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$gruppo = Configurazione::gruppo();
$utente = Auth::utente();
$nomeApp = (string) ($gruppo['nome_app'] ?? 'Gestionale');
$voci = [];
if ($utente !== null && !$utente['deve_cambiare_password']) {
    $voci['home'] = ['Pagina iniziale', 'bi-house'];
    $voci['attivita'] = ['Attività', 'bi-signpost-2'];
    $voci['progetti'] = ['Progetti', 'bi-kanban'];
    $voci['pianificazione'] = ['Pianificazione', 'bi-clipboard'];
    if (Rimborsi::accessibile()) {
        $voci['rimborsi'] = ['Rimborsi', 'bi-receipt-cutoff'];
    }
    $voci['rendiconto'] = ['Rendiconto', 'bi-bar-chart'];
    $voci['magazzino'] = ['Magazzino', 'bi-box-seam'];
    $voci['carico-scarico'] = ['Carico/Scarico', 'bi-arrow-left-right'];
    if (Soci::paginaVisibile()) {
        $voci['soci'] = ['Soci', 'bi-people'];
    }
    $voci['magazzinieri'] = ['Magazzinieri', 'bi-person-badge'];
    if (Permessi::ha('tipi_articolo')) {
        $voci['tipologie'] = ['Tipologie', 'bi-tags'];
    }
    if (Permessi::isAdmin()) {
        $voci['utenze'] = ['Utenze', 'bi-person-gear'];
        $voci['contabilita'] = ['Contabilità', 'bi-cash-coin'];
        $voci['configurazione'] = ['Configurazione', 'bi-gear'];
    }
}
$colori = [
    '--gic-blu'          => $gruppo['colore_blu_logo'] ?? '#1F3A5F',
    '--gic-blu-sfondo'   => $gruppo['colore_blu_sfondo'] ?? '#BBD6F2',
    '--gic-giallo'       => $gruppo['colore_giallo_logo'] ?? '#F5C400',
    '--gic-giallo-sfondo' => $gruppo['colore_giallo_sfondo'] ?? '#FFF1A8',
];
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= Testo::esc($titolo . ' · ' . $nomeApp) ?></title>
<link rel="icon" type="image/png" href="<?= Testo::esc(Configurazione::urlLogo()) ?>">
<link rel="stylesheet" href="assets/vendor/bootstrap-5.3.8/css/bootstrap.min.css">
<link rel="stylesheet" href="assets/vendor/bootstrap-icons-1.13.1/bootstrap-icons.min.css">
<link rel="stylesheet" href="assets/css/gic.css?v=<?= Testo::esc(GIC_VERSIONE) ?>">
<style>:root{<?php foreach ($colori as $nome => $valore) {
    // I colori arrivano dal database, dove un CHECK li vincola a #RRGGBB:
    // il filtro qui è la seconda cintura, perché dentro <style> l'escape
    // HTML non basta.
    if (preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $valore)) {
        echo $nome . ':' . $valore . ';';
    }
} ?>}</style>
</head>
<body class="d-flex flex-column min-vh-100">
<nav class="navbar navbar-expand-xxl gic-barra">
  <div class="container">
    <a class="navbar-brand fw-semibold d-flex align-items-center gap-2" href="index.php">
      <img src="<?= Testo::esc(Configurazione::urlLogo()) ?>" alt="" class="gic-logo">
      <span><?= Testo::esc($nomeApp) ?>
      <small class="d-block gic-sottotitolo"><?= Testo::esc((string) ($gruppo['sottotitolo'] ?? '')) ?></small></span></a>
    <?php if ($utente !== null): ?>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#gic-menu"
            aria-controls="gic-menu" aria-expanded="false" aria-label="Menu"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="gic-menu">
      <ul class="navbar-nav me-auto">
        <?php foreach ($voci as $chiave => [$etichetta, $icona]): ?>
        <li class="nav-item"><a class="nav-link<?= $chiave === $paginaAttiva ? ' active' : '' ?>"
            <?= $chiave === $paginaAttiva ? 'aria-current="page"' : '' ?>
            href="index.php?p=<?= Testo::esc($chiave) ?>"><i class="bi <?= $icona ?>" aria-hidden="true"></i> <?= Testo::esc($etichetta) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <div class="d-flex align-items-center gap-2">
        <a class="nav-link small" href="index.php?p=cambia-password" title="Cambia password">
          <i class="bi bi-person-circle" aria-hidden="true"></i>
          <?= Testo::esc($utente['label_socio'] ?? $utente['email']) ?></a>
        <form method="post" action="index.php?p=esci" class="m-0">
          <?= Auth::campoToken() ?>
          <button class="btn btn-sm btn-outline-light" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Esci</button>
        </form>
      </div>
    </div>
    <?php endif; ?>
  </div>
</nav>

<main class="container my-4 flex-grow-1">
  <?php foreach (Auth::messaggi() as $m):
      $classe = ['successo' => 'success', 'avviso' => 'warning', 'errore' => 'danger'][$m['tipo']] ?? 'info'; ?>
  <div class="alert alert-<?= $classe ?>" role="alert"><?= Testo::esc($m['testo']) ?></div>
  <?php endforeach; ?>
  <?= $contenuto ?>
</main>
<?php if ($utente !== null && ($avvioPasso = Avvio::ridotto()) !== null && ($_GET['p'] ?? '') !== 'avvio'): ?>
<a class="btn gic-torna-avvio shadow" href="index.php?p=avvio&amp;passo=<?= $avvioPasso ?>" data-gic="torna-avvio"><i class="bi bi-compass" aria-hidden="true"></i> Torna all'avvio guidato · passo <?= $avvioPasso + 1 ?></a>
<?php endif; ?>

<footer class="py-3 border-top small text-body-secondary">
  <div class="container d-flex flex-wrap justify-content-between gap-2">
    <span>GIC-PHP <?= Testo::esc(GIC_VERSIONE) ?> · derivato da Gestionale Speleo di POPORNI</span>
    <a href="<?= Testo::esc(GIC_SORGENTE) ?>" rel="noopener">Codice sorgente (AGPL-3.0)</a>
  </div>
</footer>
<script src="assets/vendor/bootstrap-5.3.8/js/bootstrap.bundle.min.js"></script>
</body>
</html>
