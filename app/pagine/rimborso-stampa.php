<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rimborso-stampa.php
 *  Descrizione ..: La nota spese da stampare: il socio la firma e la
 *                  consegna con gli scontrini, come giustificativo del
 *                  rimborso.
 *  Versione .....: 0.12.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.11.0 2026-12-17  D.Candela  Prima stesura.
 *  0.12.0 2026-12-17  D.Candela  Dichiarazione sostitutiva per le spese autocertificate.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$n = Rimborsi::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
if ($n === null || !Rimborsi::puoVedere($n)) {
    http_response_code(404);
    echo 'Nota spese non trovata.';
    return;
}
$gruppo = Configurazione::gruppo();
$imp = Ricevute::impostazioni();
$ente = $imp['denominazione'] !== '' ? $imp['denominazione'] : (string) ($gruppo['nome_gruppo'] ?? '');
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Nota spese · <?= $e($n['nome_socio']) ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}@page{size:A4 portrait;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=rimborso&amp;id=<?= $e(rawurlencode($n['id_nota'])) ?>">Torna alla nota</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1>Nota spese — richiesta di rimborso</h1>
  <p><?= $e($ente) ?><?= $imp['codice_fiscale'] !== '' ? ' · C.F. ' . $e($imp['codice_fiscale']) : '' ?> · stato: <?= Rimborsi::STATI[$n['stato']] ?></p>
</header>
<p class="corpo">Il/la sottoscritto/a <b><?= $e($n['nome_socio']) ?></b>, socio/a dell'associazione, chiede il rimborso delle spese sostenute per conto dell'associazione<?= $n['descrizione'] !== null ? ' (' . $e($n['descrizione']) . ')' : '' ?>,
  documentate dagli scontrini e dalle fatture allegati.</p>
<table data-gic="spese">
  <thead><tr><th>Data</th><th>Descrizione</th><th>Documento</th><th class="num">Importo (€)</th></tr></thead>
  <tbody>
  <?php foreach ($n['righe'] as $r): ?>
    <tr><td><?= Viste::data($r['data_spesa']) ?></td><td><?= $e($r['descrizione']) ?><?= $r['codice_articolo'] !== null ? ' — in magazzino: ' . $e($r['codice_articolo']) . ' × ' . (int) $r['pezzi'] : '' ?></td>
      <td><?= $r['autocertificata'] ? 'Autocertificata*' : $e($r['documento']) ?></td><td class="num"><?= Contabilita::euro($r['importo']) ?></td></tr>
  <?php endforeach; ?>
    <tr><td colspan="3"><b>Totale</b></td><td class="num"><b><?= Contabilita::euro($n['totale']) ?></b></td></tr>
  </tbody>
</table>
<?php $autocertificate = array_values(array_filter($n['righe'], static fn(array $r): bool => (bool) $r['autocertificata'])); if ($autocertificate !== []): $ac = Rimborsi::autocert(); ?>
<div class="corpo" data-gic="dichiarazione"><p><b>* Dichiarazione sostitutiva di certificazione</b> (art. 46 DPR 445/2000; art. 17, comma 4, D.Lgs. 117/2017)</p>
<p>Il/la sottoscritto/a <b><?= $e($n['nome_socio']) ?></b>, consapevole delle sanzioni penali previste dall'art. 76 del DPR 445/2000 per le dichiarazioni mendaci,
  dichiara di aver sostenuto personalmente, per le attività di volontariato svolte per l'associazione, le spese contrassegnate con l'asterisco, 
  per complessivi € <?= Contabilita::euro(array_sum(array_map(static fn(array $r): float => (float) $r['importo'], $autocertificate))) ?>, nelle tipologie ammesse<?= $ac['delibera'] !== '' ? ' dalla ' . $e($ac['delibera']) : '' ?>:</p>
<ul><?php foreach ($autocertificate as $r): ?><li><?= Viste::data($r['data_spesa']) ?> — <?= $e($r['tipologia']) ?>: <?= $e($r['descrizione']) ?>, € <?= Contabilita::euro($r['importo']) ?></li><?php endforeach; ?></ul>
<p>Dichiara inoltre che le stesse spese non gli/le sono state rimborsate da altri.</p></div>
<?php endif; ?>
<p>Luogo ______________________ &nbsp; Data <?= Viste::data($n['data']) ?></p>
<div class="firma"><p>Firma del socio</p><p class="riga-firma"></p></div>
<?php if ($n['stato'] === 'rimborsata'): ?>
<p class="corpo">Rimborsato il <?= Viste::data($n['rimborsata_il']) ?>, <?= $e(mb_strtolower(Contabilita::METODI[$n['metodo']] ?? '', 'UTF-8')) ?>.</p>
<?php endif; ?>
<div class="firma"><p>Visto, si rimborsi — <?= $e($imp['firmatario']) ?></p><p class="riga-firma"></p></div>
</body>
</html>
