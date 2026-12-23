<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/view/layout.php
 *  Descrizione ..: Cornice comune a tutte le pagine: barra, menu laterale
 *                  raggruppato per aree (pannello a scomparsa sotto i
 *                  992 px), messaggi, piede con versione e collegamento al
 *                  codice sorgente.
 *
 *                  Il collegamento al sorgente non è un ornamento: la AGPL
 *                  chiede di offrirlo a chi usa l'applicativo in rete.
 *  Versione .....: 0.28.0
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
 *  0.12.1 2026-12-17  D.Candela  Menu laterale raggruppato al posto della barra con diciassette voci.
 *  0.13.0 2026-12-17  D.Candela  Voci Organi sociali e Riunioni nel gruppo Associazione.
 *  0.15.0 2026-12-17  D.Candela  Voce «Tesseramenti» per gli admin.
 *  0.16.0 2026-12-17  D.Candela  La Contabilità nel menu di tutti (in lettura per i soci).
 *  0.19.0 2026-12-17  D.Candela  Voce «Archivio documenti» nel gruppo Associazione.
 *  0.20.0 2026-12-17  D.Candela  Gruppo «Scuola» nel menu: corsi, istruttori, allievi.
 *  0.28.0 2026-12-23  D.Candela  Voci «Dati associativi» e «Quote associative».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$gruppo = Configurazione::gruppo();
$utente = Auth::utente();
$nomeApp = (string) ($gruppo['nome_app'] ?? 'Gestionale');
// Gruppi del menu: titolo → voci [pagina => [etichetta, icona]]. Un gruppo
// senza voci visibili non si mostra.
$gruppi = [];
if ($utente !== null && !$utente['deve_cambiare_password']) {
    $gruppi[''] = ['home' => ['Pagina iniziale', 'bi-house']];
    $gruppi['Uscite e attività'] = [
        'attivita'       => ['Attività', 'bi-signpost-2'],
        'progetti'       => ['Progetti', 'bi-kanban'],
        'pianificazione' => ['Pianificazione', 'bi-clipboard'],
        'rendiconto'     => ['Rendiconto', 'bi-bar-chart'],
    ];
    $gruppi['Magazzino'] = [
        'magazzino'      => ['Articoli', 'bi-box-seam'],
        'carico-scarico' => ['Carico/Scarico', 'bi-arrow-left-right'],
        'magazzinieri'   => ['Magazzinieri', 'bi-person-badge'],
    ];
    if (Permessi::ha('tipi_articolo')) {
        $gruppi['Magazzino']['tipologie'] = ['Tipologie', 'bi-tags'];
    }
    $gruppi['Scuola'] = [
        'corsi'      => ['Corsi', 'bi-mortarboard'],
        'istruttori' => ['Istruttori', 'bi-person-check'],
    ];
    if (Scuola::haRuolo()) {
        $gruppi['Scuola']['allievi'] = ['Allievi', 'bi-people-fill'];
    }
    $gruppi['Associazione'] = ['associazione' => ['Dati associativi', 'bi-building']];
    if (Permessi::isContabile()) {
        $gruppi['Associazione']['quote'] = ['Quote associative', 'bi-cash-stack'];
    }
    if (Soci::paginaVisibile()) {
        $gruppi['Associazione']['soci'] = ['Soci', 'bi-people'];
    }
    if (Permessi::isAdmin()) {
        $gruppi['Associazione']['tesseramenti'] = ['Tesseramenti', 'bi-person-vcard'];
    }
    $gruppi['Associazione']['organi'] = ['Organi sociali', 'bi-diagram-3'];
    $gruppi['Associazione']['riunioni'] = ['Assemblee e riunioni', 'bi-calendar-event'];
    $gruppi['Associazione']['archivio'] = ['Archivio documenti', 'bi-archive'];
    if (Rimborsi::accessibile()) {
        $gruppi['Associazione']['rimborsi'] = ['Rimborsi spese', 'bi-receipt-cutoff'];
    }
    $gruppi['Associazione']['contabilita'] = ['Contabilità', 'bi-cash-coin'];
    if (Permessi::isAdmin()) {
        $gruppi['Amministrazione'] = [
            'utenze'         => ['Utenze', 'bi-person-gear'],
            'configurazione' => ['Configurazione', 'bi-gear'],
        ];
    }
    $gruppi = array_filter($gruppi);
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
<header class="navbar gic-barra sticky-top">
  <div class="container-fluid px-3 flex-nowrap gap-2">
    <div class="d-flex align-items-center gap-2 gic-min-0">
      <?php if ($gruppi !== []): ?>
      <button class="btn gic-apri-menu d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#gic-menu" aria-controls="gic-menu" aria-label="Apri il menu">
        <i class="bi bi-list" aria-hidden="true"></i></button>
      <?php endif; ?>
      <a class="navbar-brand fw-semibold d-flex align-items-center gap-2 me-0 gic-min-0" href="index.php">
        <img src="<?= Testo::esc(Configurazione::urlLogo()) ?>" alt="" class="gic-logo">
        <span class="gic-min-0"><span class="d-block text-truncate"><?= Testo::esc($nomeApp) ?></span>
        <small class="d-block gic-sottotitolo text-truncate"><?= Testo::esc((string) ($gruppo['sottotitolo'] ?? '')) ?></small></span></a>
    </div>
    <?php if ($utente !== null): ?>
    <div class="d-flex align-items-center gap-2 flex-shrink-0">
      <a class="nav-link small gic-utente" href="index.php?p=cambia-password" title="Cambia password">
        <i class="bi bi-person-circle" aria-hidden="true"></i>
        <span class="d-none d-sm-inline"><?= Testo::esc($utente['label_socio'] ?? $utente['email']) ?></span></a>
      <form method="post" action="index.php?p=esci" class="m-0">
        <?= Auth::campoToken() ?>
        <button class="btn btn-sm btn-outline-light" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i><span class="d-none d-sm-inline"> Esci</span><span class="visually-hidden d-sm-none">Esci</span></button>
      </form>
    </div>
    <?php endif; ?>
  </div>
</header>

<div class="d-flex flex-grow-1">
  <?php if ($gruppi !== []): ?>
  <nav class="offcanvas-lg offcanvas-start gic-laterale" tabindex="-1" id="gic-menu" aria-label="Menu principale">
    <div class="offcanvas-header">
      <span class="offcanvas-title fw-semibold">Menu</span>
      <button type="button" class="btn-close" data-bs-dismiss="offcanvas" data-bs-target="#gic-menu" aria-label="Chiudi il menu"></button>
    </div>
    <div class="offcanvas-body flex-column p-2">
      <?php foreach ($gruppi as $titoloGruppo => $voci): ?>
      <?php if ($titoloGruppo !== ''): ?><div class="gic-gruppo"><?= Testo::esc($titoloGruppo) ?></div><?php endif; ?>
      <ul class="nav flex-column">
        <?php foreach ($voci as $chiave => [$etichetta, $icona]): ?>
        <li class="nav-item"><a class="nav-link<?= $chiave === $paginaAttiva ? ' active' : '' ?>"<?= $chiave === $paginaAttiva ? ' aria-current="page"' : '' ?>
            href="index.php?p=<?= Testo::esc($chiave) ?>"><i class="bi <?= $icona ?>" aria-hidden="true"></i> <?= Testo::esc($etichetta) ?></a></li>
        <?php endforeach; ?>
      </ul>
      <?php endforeach; ?>
    </div>
  </nav>
  <?php endif; ?>

  <div class="d-flex flex-column flex-grow-1 gic-colonna">
    <main class="container-xxl px-3 px-lg-4 my-4 flex-grow-1">
      <?= Viste::messaggi() ?>
      <?= $contenuto ?>
    </main>

    <footer class="py-3 border-top small text-body-secondary">
      <div class="container-xxl px-3 px-lg-4 d-flex flex-wrap justify-content-between gap-2">
        <span>GIC-PHP <?= Testo::esc(GIC_VERSIONE) ?> · derivato da Gestionale Speleo di POPORNI</span>
        <a href="<?= Testo::esc(GIC_SORGENTE) ?>" rel="noopener">Codice sorgente (AGPL-3.0)</a>
      </div>
    </footer>
  </div>
</div>
<?php if ($utente !== null && ($avvioPasso = Avvio::ridotto()) !== null && ($_GET['p'] ?? '') !== 'avvio'): ?>
<a class="btn gic-torna-avvio shadow" href="index.php?p=avvio&amp;passo=<?= $avvioPasso ?>" data-gic="torna-avvio"><i class="bi bi-compass" aria-hidden="true"></i> Torna all'avvio guidato · passo <?= $avvioPasso + 1 ?></a>
<?php endif; ?>

<script src="assets/vendor/bootstrap-5.3.8/js/bootstrap.bundle.min.js"></script>
</body>
</html>
