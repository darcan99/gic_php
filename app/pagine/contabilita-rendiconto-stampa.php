<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/contabilita-rendiconto-stampa.php
 *  Descrizione ..: Il Modello D da stampare o salvare in PDF (A4 verticale).
 *  Versione .....: 0.10.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.10.0  2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$gruppo = Configurazione::gruppo();
$imp = Ricevute::impostazioni();
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$annoScelto = Contabilita::filtri($_GET)['anno'];
$md = Contabilita::modelloD($annoScelto);
$collegamenti = false;
$ente = $imp['denominazione'] !== '' ? $imp['denominazione'] : (string) ($gruppo['nome_gruppo'] ?? '');
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Rendiconto per cassa <?= $annoScelto ?> · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}@page{size:A4 portrait;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=contabilita-rendiconto&amp;anno=<?= $annoScelto ?>">Torna al rendiconto</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1>Rendiconto per cassa — esercizio <?= $annoScelto ?></h1>
  <p><?= $e($ente) ?><?= $imp['codice_fiscale'] !== '' ? ' · C.F. ' . $e($imp['codice_fiscale']) : '' ?><?= $imp['sede'] !== '' ? ' · ' . $e($imp['sede']) : '' ?> · generato il <?= date('d/m/Y') ?></p>
</header>
<?php require GIC_ROOT . '/app/view/modello-d.php'; ?>
</body>
</html>
