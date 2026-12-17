<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/ricevuta-stampa.php
 *  Descrizione ..: La ricevuta da stampare o salvare in PDF, con i dati
 *                  dell'ente e il bollo fissati all'emissione (R-RIC-5).
 *                  Una ricevuta annullata si stampa con la scritta
 *                  «ANNULLATA».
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
$r = Ricevute::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($r === null) {
    http_response_code(404);
    echo 'Ricevuta non trovata.';
    return;
}
$gruppo = Configurazione::gruppo();
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$ente = $r['ente'];
$numero = (int) $r['numero'] . '/' . (int) $r['anno'];
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Ricevuta n. <?= $numero ?> · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}@page{size:A4 portrait;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body class="ricevuta<?= $r['annullata'] ? ' annullata' : '' ?>">
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=ricevuta&amp;id=<?= $e(rawurlencode($r['id_ricevuta'])) ?>">Torna alla ricevuta</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1><?= $e($ente['denominazione'] ?? '') ?></h1>
  <p><?= $e(implode(' · ', array_filter([$ente['sede'] ?? '', ($ente['codice_fiscale'] ?? '') !== '' ? 'C.F. ' . $ente['codice_fiscale'] : '', $ente['iscrizione_runts'] ?? '']))) ?></p>
</header>
<?php if ($r['annullata']): ?><p class="timbro" data-gic="annullata">ANNULLATA — <?= $e($r['motivo_annullamento']) ?></p><?php endif; ?>
<h2 class="titolo-ricevuta">Ricevuta n. <?= $numero ?> del <?= Viste::data($r['data']) ?></h2>
<p class="corpo">Si dichiara di aver ricevuto da <b><?= $e($r['intestatario']) ?></b><?= $r['codice_fiscale'] !== null ? ', codice fiscale ' . $e($r['codice_fiscale']) : '' ?><?= $r['indirizzo'] !== null ? ', ' . $e($r['indirizzo']) : '' ?>,
  la somma di <b>€ <?= Contabilita::euro($r['importo']) ?></b> (euro <?= $e(Ricevute::inLettere($r['importo'])) ?>)
  a titolo di <b><?= $e(mb_strtolower(Ricevute::TIPI[$r['tipo']], 'UTF-8')) ?></b>: <?= $e($r['causale']) ?>.</p>
<p>Pagamento: <?= $e(mb_strtolower(Contabilita::METODI[$r['metodo']], 'UTF-8')) ?>.</p>
<?php if (!empty($ente['testo_liberalita'])): ?><p class="corpo"><?= $e($ente['testo_liberalita']) ?></p><?php endif; ?>
<?php if ($r['testo_bollo'] !== null): ?><p class="bollo<?= $r['bollo'] === 'marca' ? ' marca' : '' ?>" data-gic="bollo"><?= $e($r['testo_bollo']) ?></p><?php endif; ?>
<div class="firma"><p><?= $e($ente['firmatario'] ?? '') ?></p><p class="riga-firma"></p></div>
</body>
</html>
