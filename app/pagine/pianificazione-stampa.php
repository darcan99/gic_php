<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-stampa.php
 *  Descrizione ..: Le due stampe della pianificazione, al posto dei PDF che
 *                  l'originale crea con jsPDF:
 *                    ?da=&a=[&senza_data=1][&annullate=1]  programma di un
 *                        periodo, A4 orizzontale;
 *                    ?id=  scheda di un'uscita, A4 verticale, con le caselle
 *                        da spuntare a mano per preparare il materiale.
 *  Versione .....: 0.36.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 *  0.36.0 2026-12-28  D.Candela  Ritrovo e rientro previsto.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$gruppo = Configurazione::gruppo();
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$oggi = date('d/m/Y');
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : null;

if ($id !== null) {
    $v = Pianificazione::scheda($id);
    if ($v === null) {
        http_response_code(404);
        echo 'Voce non trovata.';
        return;
    }
    $materiale = Pianificazione::materiale($id);
    $titoloPagina = $v['topos'] ?: ($v['descrizione'] ?: ($v['tipo'] ?: 'Uscita'));
    $sotto = Pianificazione::periodo($v['data_inizio'], $v['data_fine']) . ' · ' . Pianificazione::STATI[$v['stato']] . ' · generato il ' . $oggi;
    $ritorno = 'index.php?p=pianificazione-scheda&id=' . rawurlencode($id);
    $verticale = true;
} else {
    $da = Campi::data($_GET['da'] ?? '', '', false) ?? date('Y-m-d');
    $a = Campi::data($_GET['a'] ?? '', '', false) ?? date('Y-m-d', strtotime('+3 months'));
    if ($a < $da) {
        [$da, $a] = [$a, $da];
    }
    $voci = Pianificazione::programma($da, $a, ($_GET['senza_data'] ?? '') === '1', ($_GET['annullate'] ?? '') === '1');
    $titoloPagina = 'Programma attività';
    $sotto = 'Dal ' . Viste::data($da) . ' al ' . Viste::data($a) . ' · generato il ' . $oggi;
    $ritorno = 'index.php?p=pianificazione';
    $verticale = false;
}
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title><?= $e($titoloPagina) ?> · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}<?= $verticale ? '@page{size:A4 portrait;}' : '' ?></style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="<?= $e($ritorno) ?>">Torna alla pianificazione</a></div>
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1><?= $e($titoloPagina) ?></h1>
  <p><?= $e($gruppo['nome_gruppo'] ?? '') ?> · <?= $e($sotto) ?></p>
</header>

<?php if ($id === null): ?>
<?php if ($voci === []): ?><p>Nessuna uscita in programma nel periodo scelto.</p><?php else: ?>
<table data-gic="programma">
  <thead><tr><th>Data</th><th>Tipo</th><th>Luogo</th><th>Descrizione</th><th>Organizzatore</th><th>Partecipanti previsti</th><th>Note</th><th>Stato</th></tr></thead>
  <tbody>
  <?php foreach ($voci as $x): ?>
    <tr<?= $x['stato'] === 'annullata' ? ' class="annullata"' : '' ?>><td><?= $e(Pianificazione::periodo($x['data_inizio'], $x['data_fine'])) ?></td><td><?= $e($x['tipo']) ?></td>
      <td><?= $e($x['topos']) ?></td><td><?= $e($x['descrizione']) ?></td><td><?= $e($x['organizzatore']) ?></td><td><?= $e($x['nomi_partecipanti']) ?></td>
      <td><?= $e($x['note']) ?></td><td><?= Pianificazione::STATI[$x['stato']] ?></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<?php else: ?>
<dl class="campi" data-gic="scheda">
  <?php foreach ([
      'Tipo' => $v['tipo'],
      'Ritrovo' => trim(($v['ora_inizio'] !== null ? 'ore ' . substr($v['ora_inizio'], 0, 5) : '') . ($v['ora_inizio'] !== null && $v['ritrovo'] !== null ? ', ' : '') . $v['ritrovo']),
      'Rientro previsto' => $v['ora_fine'] !== null ? 'ore ' . substr($v['ora_fine'], 0, 5) : null, 'Descrizione' => $v['descrizione'], 'Organizzatore' => $v['organizzatore'],
      'Partecipanti previsti' => $v['nomi_partecipanti'], 'Progetto collegato' => $v['label_progetto'],
      'Priorità' => $v['priorita'] !== null ? Pianificazione::PRIORITA[$v['priorita']] : null, 'N. catasto' => $v['numero_catasto'],
      'Coordinate' => $v['coordinate'] !== null ? $v['coordinate'] . ($v['tipo_coordinate'] ? ' (' . $v['tipo_coordinate'] . ')' : '') : null,
      'Perché è interessante' => $v['perche_interessante'], 'Note' => $v['note'], 'Segnalata da' => $v['segnalata_da'], 'Allegati' => $v['link_allegati'],
  ] as $nome => $valore): if ($valore === null || $valore === '') { continue; } ?>
  <dt><?= $nome ?></dt><dd><?= $e($valore) ?></dd>
  <?php endforeach; ?>
</dl>
<h2>Materiale da preparare</h2>
<?php if ($materiale === []): ?><p>Nessun articolo di magazzino indicato.</p><?php else: ?>
<table data-gic="materiale">
  <thead><tr><th></th><th>Articolo</th><th class="num">Serve</th><th class="num">Già sul posto</th><th class="num">Da portare</th></tr></thead>
  <tbody>
  <?php foreach ($materiale as $m): ?>
    <tr><td><span class="casella"></span></td><td><?= $e(trim((string) $m['label_articolo']) ?: $m['codice_articolo']) ?></td>
      <td class="num"><?= (int) $m['necessario'] ?></td><td class="num"><?= (int) $m['in_loco'] ?></td><td class="num"><b><?= (int) $m['da_portare'] ?></b></td></tr>
  <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>
<?php if ($v['materiale_extra'] !== null): ?>
<h2>Altro materiale (non a magazzino)</h2>
<p style="white-space: pre-wrap"><?= $e($v['materiale_extra']) ?></p>
<?php endif; ?>
<?php endif; ?>
</body>
</html>
