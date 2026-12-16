<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/rendiconto-stampa.php
 *  Descrizione ..: Il rendiconto da stampare o salvare in PDF dal browser,
 *                  al posto del PDF che l'originale crea con jsPDF. Come lì,
 *                  qui valgono TUTTI i filtri scelti (a schermo invece ogni
 *                  grafico ignora il proprio).
 *  Versione .....: 0.7.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Rendiconto::filtri($_GET);
$righe = Rendiconto::righe($f['anno']);
$base = Rendiconto::filtra($righe, $f);
$perMese = Rendiconto::perMese($base);
$perTipo = Rendiconto::perTipo($base);
$perProgetto = Rendiconto::perProgetto($base);
$presenze = Rendiconto::presenze($base);
$riep = Rendiconto::riepilogo($base, $presenze, $f['anno']);
$filtri = Rendiconto::descriviFiltri($f, Rendiconto::perProgetto($righe));
$gruppo = Configurazione::gruppo();
$e = [Viste::class, 'esc'];
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$max = max([1, ...array_column($perMese, 'totale'), ...array_column($perTipo, 'totale')]);
$barra = static fn(int $a, int $u): string => '<span class="barra" style="width: ' . round(($a + $u) / $max * 160) . 'px">'
    . ($a ? '<span class="a" style="flex: ' . $a . '"></span>' : '') . ($u ? '<span class="u" style="flex: ' . $u . '"></span>' : '') . '</span>';
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Rendiconto <?= $f['anno'] ?> · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="<?= $e(Rendiconto::url($f)) ?>">Torna al rendiconto</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1>Rendiconto <?= $f['anno'] ?></h1>
  <p><?= $e($gruppo['nome_gruppo'] ?? '') ?> · generato il <?= date('d/m/Y') ?></p>
  <?php if ($filtri !== ''): ?><p class="filtri">Filtri: <?= $e($filtri) ?></p><?php endif; ?>
</header>

<section class="riquadri">
  <?php foreach ([['Totale attività e uscite', 'totale'], ['Attività singole', 'attivita'], ['Uscite di progetto', 'uscite'], ['Progetti con uscite', 'progetti'],
                  ['Partecipazioni totali', 'partecipazioni'], ['Soci diversi coinvolti', 'soci'], ['Soci attivi nel ' . $f['anno'], 'soci_attivi'],
                  ['Ospiti esterni nel ' . $f['anno'], 'ospiti']] as [$nome, $k]): ?>
  <div><b><?= $riep[$k] ?></b><?= $e($nome) ?></div>
  <?php endforeach; ?>
</section>
<p><span class="barra" style="width: 12px"><span class="a" style="flex: 1"></span></span> attività singole &nbsp; <span class="barra" style="width: 12px"><span class="u" style="flex: 1"></span></span> uscite di progetto</p>

<h2>Attività per mese</h2>
<table><thead><tr><th>Mese</th><th class="num">Attività singole</th><th class="num">Uscite di progetto</th><th class="num">Totale</th><th></th></tr></thead><tbody>
<?php foreach ($perMese as $m): ?>
  <tr><td><?= $m['mese'] ?></td><td class="num"><?= $m['attivita'] ?: '—' ?></td><td class="num"><?= $m['uscite'] ?: '—' ?></td><td class="num"><b><?= $m['totale'] ?: '—' ?></b></td><td><?= $m['totale'] ? $barra($m['attivita'], $m['uscite']) : '' ?></td></tr>
<?php endforeach; ?>
</tbody></table>

<h2>Per tipo</h2>
<?php if ($perTipo === []): ?><p>Nessuna attività o uscita nel periodo.</p><?php else: ?>
<table><thead><tr><th>Tipo</th><th class="num">Attività singole</th><th class="num">Uscite di progetto</th><th class="num">Totale</th><th></th></tr></thead><tbody>
<?php foreach ($perTipo as $t): ?>
  <tr><td><?= $e($t['tipo']) ?></td><td class="num"><?= $t['attivita'] ?: '—' ?></td><td class="num"><?= $t['uscite'] ?: '—' ?></td><td class="num"><b><?= $t['totale'] ?></b></td><td><?= $barra($t['attivita'], $t['uscite']) ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>

<h2>Per progetto</h2>
<?php if ($perProgetto === []): ?><p>Nessuna uscita di progetto nel periodo.</p><?php else: ?>
<table><thead><tr><th>Progetto</th><th class="num">Uscite nel periodo</th></tr></thead><tbody>
<?php foreach ($perProgetto as $p): ?><tr><td><?= $e($p['progetto']) ?></td><td class="num"><?= $p['uscite'] ?></td></tr><?php endforeach; ?>
</tbody></table>
<?php endif; ?>

<h2>Presenze</h2>
<?php if ($presenze === []): ?><p>Nessuna partecipazione nel periodo.</p><?php else: ?>
<table><thead><tr><th>Partecipante</th><th>Socio / ospite</th><th class="num">Totale</th><th class="num">In attività singole</th><th class="num">In uscite di progetto</th></tr></thead><tbody>
<?php foreach ($presenze as $p): ?>
  <tr><td><?= $e($p['partecipante']) ?></td><td><?= $p['socio'] ? 'Socio' : 'Ospite' ?></td><td class="num"><?= $p['totale'] ?></td><td class="num"><?= $p['attivita'] ?: '—' ?></td><td class="num"><?= $p['uscite'] ?: '—' ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>

<h2>Elenco completo (<?= count($base) ?>)</h2>
<?php if ($base === []): ?><p>Nessuna attività o uscita nel periodo.</p><?php else: ?>
<table><thead><tr><th>Data</th><th>Origine</th><th>Tipo</th><th>Luogo</th><th>Progetto</th><th>Descrizione</th><th>Organizzatore</th><th class="num">N.</th><th>Partecipanti</th></tr></thead><tbody>
<?php foreach ($base as $r): $nomi = array_column($r['partecipanti'], 'nome'); ?>
  <tr><td><?= Viste::data($r['data']) ?></td><td><?= $e($r['origine']) ?></td><td><?= $e($r['tipo']) ?></td><td><?= $e($r['luogo']) ?></td><td><?= $e($r['progetto']) ?></td>
    <td><?= $e($r['descrizione']) ?></td><td><?= $e($r['organizzatore']) ?></td><td class="num"><?= count($nomi) ?></td><td><?= $e(implode('; ', $nomi)) ?></td></tr>
<?php endforeach; ?>
</tbody></table>
<?php endif; ?>
</body>
</html>
