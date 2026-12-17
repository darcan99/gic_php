<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/corso-registro.php
 *  Descrizione ..: Il registro del corso da stampare: allievi per righe,
 *                  lezioni per colonne, con le presenze segnate, la
 *                  frequenza e i requisiti; in fondo istruttori per lezione.
 *                  Lo vedono direttore e istruttori.
 *  Versione .....: 0.20.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$corso = Scuola::corso(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($corso === null || !Scuola::puoSeguire($corso)) {
    throw new AuthEccezione('Il registro lo vedono direttore e istruttori del corso.');
}
$lezioni = Scuola::lezioni($corso['id_corso']);
$iscritti = Scuola::iscritti($corso);
$presenze = [];
foreach (Db::righe('SELECT p.id_lezione, p.id_iscritto FROM corsi_presenze p JOIN corsi_lezioni l ON l.id_lezione = p.id_lezione WHERE l.id_corso = ?', [$corso['id_corso']]) as $p) {
    $presenze[$p['id_iscritto']][$p['id_lezione']] = true;
}
$gruppo = Configurazione::gruppo();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$sigla = ['teoria' => 'T', 'palestra' => 'P', 'grotta' => 'G', 'altro' => 'A'];
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Registro — <?= $e($corso['titolo']) ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=corso&amp;id=<?= $e(rawurlencode($corso['id_corso'])) ?>">Torna al corso</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1>Registro — <?= $e($corso['titolo']) ?></h1>
  <p><?= $e($gruppo['nome_gruppo'] ?? '') ?> · direttore <?= $e($corso['direttore'] ?? '—') ?> · dal <?= $e(Csv::data($corso['data_inizio'])) ?><?= $corso['data_fine'] !== null ? ' al ' . $e(Csv::data($corso['data_fine'])) : '' ?> · frequenza minima <?= (int) $corso['presenze_minime'] ?>%</p>
</header>
<table class="registro" data-gic="registro">
  <thead><tr><th>Allievo</th>
    <?php foreach ($lezioni as $n => $l): ?><th class="num" title="<?= $e($l['titolo']) ?>"><?= $n + 1 ?><br><?= $sigla[$l['tipo']] ?><br><?= $e(date('d/m', strtotime((string) $l['data']))) ?></th><?php endforeach; ?>
    <th class="num">%</th><th>Requisiti mancanti</th><th>Esito</th></tr></thead>
  <tbody>
  <?php foreach ($iscritti as $i): ?>
    <tr<?= $i['ritirato_il'] !== null ? ' class="annullata"' : '' ?>><td><?= $e($i['nome']) ?></td>
      <?php foreach ($lezioni as $l): ?><td class="num"><?= !$l['presenze_segnate'] ? '' : (isset($presenze[$i['id_iscritto']][$l['id_lezione']]) ? '●' : '<span class="text-danger">A</span>') ?></td><?php endforeach; ?>
      <td class="num"><?= $i['frequenza'] ?? '' ?></td><td><?= $e(implode(', ', $i['mancanti'])) ?></td><td><?= $i['esito'] !== null ? $e(Scuola::ESITI[$i['esito']]) : '' ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<h2>Lezioni e uscite</h2>
<table>
  <thead><tr><th class="num">N.</th><th>Data</th><th>Tipo</th><th>Argomento o meta</th><th>Istruttori presenti</th></tr></thead>
  <tbody>
  <?php foreach ($lezioni as $n => $l): ?>
    <tr><td class="num"><?= $n + 1 ?></td><td><?= $e(Csv::data($l['data'])) ?></td><td><?= $e(Scuola::TIPI_LEZIONE[$l['tipo']]) ?></td><td><?= $e($l['titolo']) ?><?= $l['luogo'] !== null ? ' — ' . $e($l['luogo']) : '' ?></td><td><?= $e($l['istruttori']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
</body>
</html>
