<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/tesseramenti-stampa.php
 *  Descrizione ..: La lista dei tesseramenti per ente e anno, da stampare
 *                  o salvare in PDF (solo admin).
 *  Versione .....: 0.15.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.15.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$f = Tesseramenti::filtri($_GET);
$ente = array_values(array_filter(Tesseramenti::enti(), static fn($x) => (int) $x['id_ente'] === $f['ente']))[0] ?? null;
$lista = Tesseramenti::lista($f);
$gruppo = Configurazione::gruppo();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$titolo = 'Tesseramenti ' . ($ente['sigla'] ?? '') . ' ' . $f['anno'] . ($f['filtro'] !== 'tutti' ? ' — ' . strtolower(Tesseramenti::FILTRI[$f['filtro']]) : '');
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title><?= $e($titolo) ?> · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="index.php?p=tesseramenti&amp;ente=<?= $f['ente'] ?>&amp;anno=<?= $f['anno'] ?>">Torna ai tesseramenti</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1><?= $e($titolo) ?></h1>
  <p><?= $e($gruppo['nome_gruppo'] ?? '') ?> · <?= $e($ente['nome'] ?? '') ?> · generato il <?= date('d/m/Y') ?> · <?= count($lista) ?> soci</p>
</header>
<table>
  <thead><tr><th>N.</th><th>Cognome e nome</th><th>Nascita</th><th>Codice fiscale</th><th>Residenza</th><th>Tessera</th><th>Rinnovo</th></tr></thead>
  <tbody>
  <?php foreach ($lista as $r): ?>
    <tr><td><?= $e($r['codice_socio']) ?></td><td><?= $e($r['cognome'] . ' ' . $r['nome']) ?></td>
        <td><?= $e(Csv::data($r['data_di_nascita'])) ?><?= $r['luogo_nascita'] !== null ? ' ' . $e($r['luogo_nascita']) . ($r['provincia_nascita'] !== null ? ' (' . $e($r['provincia_nascita']) . ')' : '') : '' ?></td>
        <td><?= $e($r['codice_fiscale']) ?></td>
        <td><?= $e(trim(implode(', ', array_filter([$r['indirizzo'], trim(($r['cap'] ?? '') . ' ' . ($r['comune'] ?? '') . ($r['provincia'] !== null ? ' (' . $r['provincia'] . ')' : ''))])))) ?></td>
        <td><?= $e($r['numero_tessera'] ?? $r['tessera_prima']) ?><?= ($r['categoria'] ?? $r['categoria_prima']) !== null ? ' · ' . $e($r['categoria'] ?? $r['categoria_prima']) : '' ?></td>
        <td><?= $r['stato'] === 'rinnovati' ? $e(Csv::data($r['data_rinnovo']) ?: 'sì') : $e(strtolower(Tesseramenti::FILTRI[$r['stato']])) ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
</body>
</html>
