<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/attestato.php
 *  Descrizione ..: L'attestato di frequenza del corso, uno per pagina A4
 *                  orizzontale: per un iscritto (?iscritto=) o per tutti
 *                  gli idonei del corso (?corso=). Lo stampano admin e
 *                  direttore, e solo per chi ha esito «idoneo» (R-SCU-11).
 *                  Firme del direttore e del presidente in carica.
 *  Versione .....: 0.20.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

if (is_string($_GET['iscritto'] ?? null)) {
    $i = Scuola::iscritto($_GET['iscritto']);
    $corso = $i['corso'] ?? null;
    $iscritti = $i !== null ? [$i] : [];
} else {
    $corso = Scuola::corso(is_string($_GET['corso'] ?? null) ? $_GET['corso'] : '');
    $iscritti = $corso !== null ? Scuola::iscritti($corso) : [];
}
if ($corso === null || !Scuola::puoGestire($corso)) {
    throw new AuthEccezione('Gli attestati li stampano gli amministratori e il direttore del corso.');
}
$iscritti = array_values(array_filter($iscritti, static fn($x) => $x['esito'] === 'idoneo'));
$gruppo = Configurazione::gruppo();
$fine = (string) ($corso['data_fine'] ?? $corso['data_inizio']);
$presidente = Tesserini::presidente((int) substr($fine, 0, 4));
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$ore = (int) Db::valore('SELECT COUNT(*) FROM corsi_lezioni WHERE id_corso = ? AND presenze_segnate = 1', [$corso['id_corso']]);
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Attestati — <?= $e($corso['titolo']) ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body class="attestati">
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=corso&amp;id=<?= $e(rawurlencode($corso['id_corso'])) ?>">Torna al corso</a>
  <p><?= count($iscritti) ?> attestati<?= $presidente === null ? ' · nessun presidente in carica: la firma resta vuota (Organi sociali)' : '' ?>.</p></div>
<?php if ($iscritti === []): ?><p data-gic="nessun-attestato">Nessun iscritto con esito «idoneo».</p><?php endif; ?>
<?php foreach ($iscritti as $x): ?>
<section class="attestato" data-iscritto="<?= $e($x['id_iscritto']) ?>">
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="a-logo">
  <p class="a-gruppo"><?= $e($gruppo['nome_gruppo'] ?? '') ?></p>
  <?php if ($corso['ente'] !== null): ?><p class="a-ente">sotto l'egida di <?= $e($corso['ente']) ?></p><?php endif; ?>
  <h1>Attestato di frequenza</h1>
  <p>si attesta che</p>
  <p class="a-nome" data-gic="nome"><?= $e($x['nome']) ?></p>
  <?php if ($x['data_nascita'] !== null): ?><p>nato/a il <?= $e(Csv::data($x['data_nascita'])) ?></p><?php endif; ?>
  <p>ha frequentato con esito positivo il</p>
  <p class="a-corso"><?= $e($corso['titolo']) ?></p>
  <p><?= $e(implode(' · ', array_filter([$corso['livello'], 'dal ' . Csv::data($corso['data_inizio']) . ($corso['data_fine'] !== null ? ' al ' . Csv::data($corso['data_fine']) : ''), $corso['luogo']]))) ?></p>
  <p class="a-piccolo">presente a <?= (int) $x['presenze'] ?> delle <?= $ore ?> lezioni e uscite del corso</p>
  <div class="a-firme">
    <div><span>Il Direttore del corso</span><div class="riga-firma"></div><b><?= $e($corso['direttore'] ?? '') ?></b></div>
    <div><span>Il Presidente</span><div class="riga-firma"></div><b><?= $e($presidente ?? '') ?></b></div>
  </div>
  <p class="a-piccolo"><?= $e(Csv::data($fine)) ?></p>
</section>
<?php endforeach; ?>
</body>
</html>
