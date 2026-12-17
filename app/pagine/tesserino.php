<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/tesserino.php
 *  Descrizione ..: Il tesserino del socio, formato carta di credito
 *                  (85,6 × 54 mm), dieci per foglio A4, da stampare o
 *                  salvare in PDF. Il socio stampa il proprio, l'admin
 *                  quello di chiunque o tutti insieme (R-TESSERINO-1).
 *  Versione .....: 0.18.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.18.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$admin = Permessi::isAdmin();
$anno = isset($_GET['anno']) && ctype_digit((string) $_GET['anno']) && (int) $_GET['anno'] >= 1950 && (int) $_GET['anno'] <= 2100
      ? (int) $_GET['anno'] : (int) date('Y');
$blocco = $admin && ($_GET['blocco'] ?? '') === '1';
$quali = isset(Tesserini::QUALI[$_GET['quali'] ?? '']) ? $_GET['quali'] : 'attivi';
$ente = isset($_GET['ente']) && ctype_digit((string) $_GET['ente']) ? (int) $_GET['ente'] : 0;

if ($blocco) {
    $ids = Tesserini::sociInBlocco($quali, $ente, $anno);
} else {
    $io = Auth::utente();
    $socio = isset($_GET['socio']) && ctype_digit((string) $_GET['socio']) ? (int) $_GET['socio'] : (int) ($io['id_socio'] ?? 0);
    if ($socio === 0 || !Tesserini::puoStampare($socio)) {
        throw new AuthEccezione('Puoi stampare solo il tuo tesserino.');
    }
    $ids = [$socio];
}
$tesserini = array_values(array_filter(array_map(static fn(int $id) => Tesserini::dati($id, $anno), $ids)));

$gruppo = Configurazione::gruppo();
$presidente = Tesserini::presidente($anno);
$logo = Configurazione::urlLogo('stampa');
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$blu = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($gruppo['colore_blu_logo'] ?? '')) ? $gruppo['colore_blu_logo'] : '#1F3A5F';
$ritorno = $blocco ? 'index.php?p=soci' : 'index.php?p=socio&amp;id=' . ($ids[0] ?? 0);
$query = static fn(array $extra): string => 'index.php?' . http_build_query($extra + ['p' => 'tesserino', 'anno' => $anno]);
?><!doctype html>
<html lang="it">
<head>
<meta charset="utf-8">
<title>Tesserini <?= $anno ?> · <?= $e($gruppo['nome_app'] ?? 'Gestionale') ?></title>
<link rel="stylesheet" href="assets/css/stampa.css?v=<?= $e(GIC_VERSIONE) ?>">
<style>:root{--gic-blu:<?= $blu ?>;}</style>
<script src="assets/js/stampa.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
</head>
<body class="tesserini">
<div class="comandi">
  <button type="button" data-gic="stampa">Stampa o salva in PDF</button> <a href="<?= $ritorno ?>">Torna indietro</a>
  <?php if ($admin): ?>
  <form method="get" action="index.php" class="scelta">
    <input type="hidden" name="p" value="tesserino">
    <?php if ($blocco): ?><input type="hidden" name="blocco" value="1">
    <label>Soci <select name="quali"><?php foreach (Tesserini::QUALI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $quali ? ' selected' : '' ?>><?= $e($l) ?></option><?php endforeach; ?></select></label>
    <label>Ente <select name="ente"><option value="0">—</option><?php foreach (Tesseramenti::enti() as $x): ?><option value="<?= (int) $x['id_ente'] ?>"<?= (int) $x['id_ente'] === $ente ? ' selected' : '' ?>><?= $e($x['sigla']) ?></option><?php endforeach; ?></select></label>
    <?php else: ?><input type="hidden" name="socio" value="<?= (int) $ids[0] ?>"><?php endif; ?>
    <label>Anno <input type="number" name="anno" min="1950" max="2100" value="<?= $anno ?>"></label>
    <button type="submit">Aggiorna</button>
  </form>
  <?php endif; ?>
  <p><?= count($tesserini) ?> tesserini<?= $presidente === null ? ' · nessun presidente in carica: la firma resta vuota (Organi sociali)' : '' ?>. In stampa scegli «dimensioni reali» (100%) e ritaglia lungo i bordi.</p>
</div>
<?php if ($tesserini === []): ?>
<p data-gic="nessun-tesserino">Nessun socio da stampare con questa scelta.</p>
<?php endif; ?>
<main class="fogli">
<?php foreach ($tesserini as $t): ?>
  <section class="tesserino" data-socio="<?= (int) $t['id_socio'] ?>">
    <div class="t-testa">
      <img src="<?= $e($logo) ?>" alt="" class="t-logo">
      <div><strong><?= $e($gruppo['nome_gruppo'] ?? '') ?></strong><span>Tessera socio <?= $anno ?></span></div>
    </div>
    <div class="t-corpo">
      <?php if ($t['foto'] !== null): ?><img src="<?= $e($t['foto']) ?>" alt="Foto" class="t-foto"><?php else: ?><div class="t-foto t-senza">foto</div><?php endif; ?>
      <div class="t-dati">
        <b class="t-nome"><?= $e($t['cognome'] . ' ' . $t['nome']) ?></b>
        <?php if ($t['codice_socio'] !== null): ?><span>Socio n. <b data-gic="codice"><?= $e($t['codice_socio']) ?></b></span><?php endif; ?>
        <?php if ($t['data_di_nascita'] !== null): ?><span>Nato/a il <?= $e(Csv::data($t['data_di_nascita'])) ?><?= $t['luogo_nascita'] !== null ? ' a ' . $e($t['luogo_nascita']) : '' ?></span><?php endif; ?>
        <?php if ($t['anno_di_associazione'] !== null): ?><span>Socio dal <?= (int) $t['anno_di_associazione'] ?></span><?php endif; ?>
        <?php foreach ($t['iscrizioni'] as $i): ?><span class="t-ente"><?= $e($i['sigla']) ?><?= $i['numero_tessera'] !== null ? ' n. ' . $e($i['numero_tessera']) : '' ?><?= $i['categoria'] !== null ? ' · ' . $e($i['categoria']) : '' ?></span><?php endforeach; ?>
      </div>
    </div>
    <div class="t-firma"><span>Il Presidente</span><b><?= $e($presidente ?? '') ?></b></div>
  </section>
<?php endforeach; ?>
</main>
</body>
</html>
