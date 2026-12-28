<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-sicurezza.php
 *  Descrizione ..: Scheda di sicurezza dell'uscita, da stampare e lasciare a chi aspetta notizie.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.37.0 2026-12-28  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$v = Pianificazione::scheda($id);
if ($v === null) {
    http_response_code(404);
    echo 'Voce non trovata.';
    return;
}
$persone = Sicurezza::persone($id);
$gruppo = Configurazione::gruppo();
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$rientro = Sicurezza::rientro($v);
$allarme = Sicurezza::allarme($v);
$quando = static fn(?DateTimeImmutable $d): string => $d === null ? '' : 'ore ' . $d->format('H:i') . ' del ' . Viste::data($d->format('Y-m-d'));
// Dove manca un dato resta la riga da riempire a penna.
$oPenna = static fn(?string $t): string => $t === null || trim($t) === '' ? '<span class="a-penna"></span>' : $e($t);
$mancano = array_column(array_filter($persone, static fn(array $p): bool => $p['id_socio'] !== null && $p['emergenza_telefono'] === null), 'nome');
$titolo = $v['topos'] ?: ($v['descrizione'] ?: ($v['tipo'] ?: 'Uscita'));
$mappa = Pianificazione::linkMappa($v['tipo_coordinate'], $v['coordinate']);
header('Cache-Control: no-store');
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Scheda di sicurezza · <?= $e($titolo) ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}@page{size:A4 portrait;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi">
  <button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=pianificazione-scheda&amp;id=<?= $e(rawurlencode($id)) ?>">Torna all'uscita</a>
  <p>Lasciala a chi aspetta vostre notizie. Contiene numeri privati: a uscita finita va distrutta.</p>
  <?php if ($mancano !== []): ?><p class="text-danger" data-gic="mancano">Senza contatto di emergenza: <?= $e(implode('; ', $mancano)) ?>. Ognuno può scriverlo nella propria scheda socio.</p><?php endif; ?>
</div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1>Scheda di sicurezza: <?= $e($titolo) ?></h1>
  <p><?= $e($gruppo['nome_gruppo'] ?? '') ?> · <?= $e(Pianificazione::periodo($v['data_inizio'], $v['data_fine'])) ?><?= $v['stato'] === 'annullata' ? ' · <b>ANNULLATA</b>' : '' ?> · stampata il <?= date('d/m/Y') ?></p>
</header>

<div class="allarme" data-gic="allarme">
  <p>Se non hai notizie entro: <b><?= $oPenna($quando($allarme)) ?></b></p>
  <ol>
    <li>prova a chiamare i partecipanti, ai numeri qui sotto;</li>
    <li>se non risponde nessuno, chiama il <b>112</b> (o il <b>118</b>) e chiedi il <b>Soccorso Alpino e Speleologico</b>: di' che è un incidente o un ritardo in grotta, e leggi questa scheda.</li>
  </ol>
</div>

<dl class="campi" data-gic="dove">
  <dt>Rientro previsto</dt><dd><?= $oPenna($quando($rientro)) ?></dd>
  <dt>Chi aspetta notizie</dt><dd><?= $oPenna($v['referente']) ?></dd>
  <dt>Luogo</dt><dd><?= $oPenna($v['topos']) ?><?= $v['numero_catasto'] !== null ? ' · catasto ' . $e($v['numero_catasto']) : '' ?></dd>
  <dt>Coordinate</dt><dd><?= $oPenna($v['coordinate']) ?><?= $v['coordinate'] !== null && $v['tipo_coordinate'] ? ' (' . $e($v['tipo_coordinate']) . ')' : '' ?><?= $mappa !== null && $mappa !== '' ? ' <a class="comandi" href="' . $e($mappa) . '" target="_blank" rel="noopener noreferrer">mappa</a>' : '' ?></dd>
  <dt>Ritrovo</dt><dd><?= $oPenna(trim(($v['ora_inizio'] !== null ? 'ore ' . substr($v['ora_inizio'], 0, 5) : '') . ($v['ora_inizio'] !== null && $v['ritrovo'] !== null ? ', ' : '') . $v['ritrovo'])) ?></dd>
  <?php if ($v['organizzatore'] !== null): ?><dt>Organizza</dt><dd><?= $e($v['organizzatore']) ?></dd><?php endif; ?>
  <?php if ($v['descrizione'] !== null): ?><dt>Che cosa si fa</dt><dd><?= $e($v['descrizione']) ?></dd><?php endif; ?>
  <dt>Auto e targhe</dt><dd><?= $oPenna(null) ?></dd>
</dl>

<h2>Chi va (<?= count($persone) ?>)</h2>
<?php if ($persone === []): ?><p>Ancora nessun partecipante.</p><?php else: ?>
<table data-gic="persone">
  <thead><tr><th>Nome</th><th>Telefono</th><th>In caso di emergenza avvisare</th><th>Telefono</th></tr></thead>
  <tbody>
  <?php foreach ($persone as $p): ?>
    <tr><td><b><?= $e($p['nome']) ?></b><?= $p['id_socio'] === null ? ' (ospite)' : '' ?></td><td><?= $oPenna($p['numero_telefono']) ?></td>
      <td><?= $oPenna($p['emergenza_nome']) ?></td><td><?= $oPenna($p['emergenza_telefono']) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
</body>
</html>
