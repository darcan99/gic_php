<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/riunione-stampa.php
 *  Descrizione ..: Stampe delle riunioni: l'avviso di convocazione, il
 *                  verbale di una riunione, il libro dei verbali di un anno
 *                  (?libro=A|O<id>&anno=). I soci stampano solo verbali
 *                  chiusi; la bozza è degli admin.
 *  Versione .....: 0.13.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.13.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$admin = Permessi::isAdmin();
$cosa = (string) ($_GET['cosa'] ?? 'verbale');
$riunioni = [];
if (is_string($_GET['libro'] ?? null)) {
    $f = Riunioni::filtri($_GET);
    if ($f['libro'] === '' || $f['anno'] === 0) {
        http_response_code(404);
        echo 'Libro o anno non validi.';
        return;
    }
    $cosa = 'verbale';
    $ids = Db::righe('SELECT id_riunione FROM riunioni WHERE libro = ? AND anno = ? AND numero IS NOT NULL ORDER BY numero', [$f['libro'], $f['anno']]);
    foreach ($ids as $x) {
        $riunioni[] = Riunioni::scheda($x['id_riunione']);
    }
    $titolo = 'Libro dei verbali — ' . Riunioni::nomeLibro($f['libro']) . ' — ' . $f['anno'];
    $torna = 'index.php?p=riunioni&amp;libro=' . $e($f['libro']) . '&amp;anno=' . $f['anno'];
} else {
    $r = Riunioni::scheda(is_string($_GET['id'] ?? null) ? $_GET['id'] : '');
    if ($r === null || ($cosa === 'verbale' && !$r['chiusa'] && (!$admin || $r['stato'] === 'annullata'))) {
        http_response_code(404);
        echo 'Riunione o verbale non trovati.';
        return;
    }
    $riunioni = [$r];
    $titolo = ($cosa === 'convocazione' ? 'Convocazione' : 'Verbale') . ' — ' . Riunioni::titolo($r);
    $torna = 'index.php?p=riunione&amp;id=' . $e(rawurlencode($r['id_riunione']));
}
$gruppo = Configurazione::gruppo();
$imp = Ricevute::impostazioni();
$ente = $imp['denominazione'] !== '' ? $imp['denominazione'] : (string) ($gruppo['nome_gruppo'] ?? '');
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$giorni = ['domenica', 'lunedì', 'martedì', 'mercoledì', 'giovedì', 'venerdì', 'sabato'];
$quando = static fn(string $dt): string => $giorni[(int) date('w', strtotime($dt))] . ' ' . Viste::data(substr($dt, 0, 10)) . ' alle ore ' . substr($dt, 11, 5);
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title><?= $e($titolo) ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}@page{size:A4 portrait;}.verbale{page-break-after:always;}.verbale:last-child{page-break-after:auto;}.bozza{color:#b00;font-weight:bold;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body>
<div class="comandi"><button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="<?= $torna ?>">Torna indietro</a></div>
<?php if ($riunioni === []): ?><p>Nessun verbale chiuso in questo libro per l'anno.</p><?php endif; ?>
<?php foreach ($riunioni as $r): ?>
<section class="verbale" data-gic="<?= $cosa ?>">
<header>
  <img src="<?= $e(Configurazione::urlLogo('stampa')) ?>" alt="" class="logo">
  <h1><?= $cosa === 'convocazione' ? 'Convocazione' : 'Verbale' . ($r['chiusa'] ? ' n. ' . (int) $r['numero'] . '/' . (int) $r['anno'] : '') ?> — <?= $e(Riunioni::titolo($r)) ?></h1>
  <p><?= $e($ente) ?><?= $imp['codice_fiscale'] !== '' ? ' · C.F. ' . $e($imp['codice_fiscale']) : '' ?><?= $cosa === 'verbale' && !$r['chiusa'] ? ' · <span class="bozza">BOZZA, non ancora chiusa</span>' : '' ?></p>
</header>
<?php if ($cosa === 'convocazione'): ?>
<p class="corpo">A<?= $r['tipo'] === 'assemblea' ? ' tutti i soci' : 'i componenti del ' . $e($r['nome_organo']) ?>,</p>
<p class="corpo">è convocat<?= $r['tipo'] === 'assemblea' ? 'a l\'' . $e(mb_strtolower(Riunioni::titolo($r), 'UTF-8')) : 'a la riunione del ' . $e($r['nome_organo']) ?>
  in prima convocazione <b><?= $quando($r['prima_convocazione']) ?></b><?= $r['seconda_convocazione'] ? ' e, occorrendo, in seconda convocazione <b>' . $quando($r['seconda_convocazione']) . '</b>,' : ',' ?>
  presso <b><?= $e($r['luogo']) ?></b><?= $r['collegamento'] ? ' (partecipazione anche a distanza: ' . $e($r['collegamento']) . ')' : '' ?>, per discutere e deliberare sul seguente</p>
<p class="corpo"><b>Ordine del giorno</b></p>
<ol><?php foreach ($r['punti'] as $p): ?><li><?= $e($p['titolo']) ?></li><?php endforeach; ?></ol>
<?php if ($r['note_convocazione']): ?><p class="corpo"><?= nl2br($e($r['note_convocazione'])) ?></p><?php endif; ?>
<?php if ($r['tipo'] === 'assemblea'): $o = Organi::impostazioni(); if ((int) $o['deleghe_massime'] > 0): ?>
<p class="corpo">Il socio che non può intervenire può farsi rappresentare da un altro socio con delega scritta; ogni socio può portare al più <?= (int) $o['deleghe_massime'] ?> deleghe.</p>
<p class="corpo" style="margin-top:2rem">Io sottoscritto/a ____________________________ delego il socio ____________________________ a rappresentarmi all'assemblea del <?= Viste::data(substr($r['prima_convocazione'], 0, 10)) ?>.</p>
<p>Data ______________ &nbsp; Firma ____________________________</p>
<?php endif; endif; ?>
<p>Data dell'avviso: ______________</p>
<div class="firma"><p>Il Presidente</p><p class="riga-firma"></p></div>
<?php else: $q = $r['tenuta_in'] ? Riunioni::quorum($r, $r['tenuta_in']) : null; ?>
<p class="corpo">Il giorno <?= Viste::data(substr($r[$r['tenuta_in'] === 'seconda' ? 'seconda_convocazione' : 'prima_convocazione'], 0, 10)) ?><?= $r['ora_inizio'] ? ', alle ore ' . substr($r['ora_inizio'], 0, 5) : '' ?>, presso <?= $e($r['luogo']) ?>,
  si è riunit<?= $r['tipo'] === 'assemblea' ? 'a l\'' . $e(mb_strtolower(Riunioni::titolo($r), 'UTF-8')) : 'o il ' . $e($r['nome_organo']) ?><?= $r['tenuta_in'] ? ' in ' . $r['tenuta_in'] . ' convocazione' : '' ?>.
  Presiede <?= $e($r['presidente'] ?? '________') ?>; verbalizza <?= $e($r['segretario'] ?? '________') ?>.</p>
<?php if ($q !== null): ?>
<p class="corpo">Sono presenti <?= $q['presenti'] ?> aventi diritto<?= $q['deleghe'] ? ' e ' . $q['deleghe'] . ' rappresentati per delega' : '' ?>, su <?= $q['aventi'] ?>: il numero legale (<?= Organi::QUORUM[$q['regola']] ?>, <?= $q['servono'] ?>) <?= $q['raggiunto'] ? 'è raggiunto e la riunione è validamente costituita' : 'NON è raggiunto' ?>.</p>
<p class="corpo" style="font-size:.9em">Presenti: <?= $e(implode(', ', array_column(array_filter($r['presenze'], static fn($p) => $p['modo'] === 'presente'), 'nome_socio'))) ?>.
<?php $del = array_filter($r['presenze'], static fn($p) => $p['modo'] === 'delega'); if ($del): ?> Per delega: <?= $e(implode(', ', array_map(static fn($p) => $p['nome_socio'] . ' (a ' . $p['nome_delegato'] . ')', $del))) ?>.<?php endif; ?></p>
<?php endif; ?>
<?php foreach ($r['punti'] as $i => $p): ?>
<h2 style="font-size:1.05em;margin-top:1rem"><?= $i + 1 ?>. <?= $e($p['titolo']) ?></h2>
<p class="corpo"><?= nl2br($e($p['verbale'])) ?></p>
<?php foreach ($p['delibere'] as $d): ?>
<p class="corpo" style="border-left:3px solid #888;padding-left:.5rem"><b>Delibera<?= $d['numero'] ? ' n. ' . (int) $d['numero'] . '/' . (int) $d['anno'] : '' ?></b> — <?= $d['esito'] ?><?= $d['favorevoli'] !== null || $d['contrari'] !== null ? ' con ' . (int) $d['favorevoli'] . ' voti favorevoli, ' . (int) $d['contrari'] . ' contrari e ' . (int) $d['astenuti'] . ' astenuti' : '' ?>:<br><?= nl2br($e($d['testo'])) ?></p>
<?php endforeach; endforeach; ?>
<p class="corpo">Esauriti i punti all'ordine del giorno, la riunione si chiude<?= $r['ora_fine'] ? ' alle ore ' . substr($r['ora_fine'], 0, 5) : '' ?>.</p>
<div style="display:flex;gap:2rem"><div class="firma" style="margin-left:0"><p>Il Presidente</p><p class="riga-firma"></p></div><div class="firma"><p>Il Segretario</p><p class="riga-firma"></p></div></div>
<?php endif; ?>
</section>
<?php endforeach; ?>
</body>
</html>
