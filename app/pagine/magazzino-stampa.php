<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/magazzino-stampa.php
 *  Descrizione ..: «Stampa giacenza»: tutti gli articoli con la quantità in
 *                  giacenza, impaginati per A4 orizzontale.
 *
 *                  L'originale generava il PDF nel browser con jsPDF. Qui
 *                  è una pagina da stampare: il browser la salva in PDF da
 *                  sé («Stampa → Salva come PDF»), senza librerie da
 *                  installare sul server. Stesse colonne e stesso ordine.
 *  Versione .....: 0.5.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.4.0  2026-12-16  D.Candela  Prima stesura.
 *  0.5.0  2026-12-16  D.Candela  Logo del gruppo nell'intestazione.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$articoli = Magazzino::articoli(['ordine' => 'label_articolo']);
$gruppo = Configurazione::gruppo();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Giacenza materiale · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=magazzino">Torna al magazzino</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1>Giacenza materiale speleo</h1>
  <p><?= $e($gruppo['nome_gruppo'] ?? '') ?> · generato il <?= date('d/m/Y') ?> · <?= count($articoli) ?> articoli</p>
</header>
<table>
  <thead><tr><th>Codice articolo</th><th>Articolo</th><th>Marca</th><th>Modello</th><th class="num">Q.tà in giacenza</th></tr></thead>
  <tbody>
  <?php foreach ($articoli as $a): ?>
    <tr><td><?= $e($a['codice_articolo']) ?></td><td><?= $e($a['label_articolo']) ?></td><td><?= $e($a['marca']) ?></td>
        <td><?= $e($a['modello']) ?></td><td class="num"><?= (int) $a['giacenza'] ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
</body>
</html>
