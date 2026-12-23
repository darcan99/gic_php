<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/controllo.php
 *  Descrizione ..: Controllo del server: requisiti, limiti e cartelle protette.
 *  Versione .....: 0.35.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.35.0 2026-12-23  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;
require_once GIC_ROOT . '/app/requisiti.php';

$e = [Viste::class, 'esc'];
$voci = gicRequisiti(GIC_ROOT);
$versioneDb = (string) Db::valore('SELECT VERSION()');
$voci[] = ['nome' => 'Database', 'ok' => Schema::versioneIdonea($versioneDb), 'indispensabile' => true, 'nota' => 'Qui c\'è ' . $versioneDb . '. Serve MySQL 8.0.16 o MariaDB 10.4, o più recenti.'];
$voci[] = ['nome' => 'Connessione sicura (https)', 'ok' => Auth::inHttps(), 'indispensabile' => false,
    'nota' => 'Senza, le password viaggiano in chiaro. Il certificato si attiva dal pannello dell\'hosting; poi apri il sito con https://.'];
$limite = Archivio::maxByte();
$voci[] = ['nome' => 'File caricabili dal browser', 'ok' => $limite >= 8 * 1048576, 'indispensabile' => false,
    'nota' => 'Fino a ' . number_format($limite / 1048576, 0, ',', '.') . ' MB l\'uno. Si alza dal pannello, con upload_max_filesize e post_max_size.'];

// File che nessuno deve poter aprire: li prova il browser, che vede il sito da fuori.
Configurazione::cartellaDati('controllo');
file_put_contents(GIC_ROOT . '/dati/controllo/prova.txt', "GIC-PHP: se leggi questa riga dal browser, la cartella dati/ non è protetta.\n");
$protetti = ['dati/controllo/prova.txt' => 'Documenti, foto e backup (dati/)', 'database/001_installazione.sql' => 'Struttura del database (database/)',
             'docs/ANALISI.md' => 'Documentazione tecnica (docs/)', 'config.php.dist' => 'Copie della configurazione'];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=configurazione">Configurazione</a></nav>
<h1 class="h3 mb-3">Controllo del server</h1>
<div class="card card-body mb-4" style="max-width: 52rem">
  <h2 class="h5">Che cosa offre il server</h2>
  <table class="table table-sm align-middle mb-0" data-gic="requisiti">
    <thead><tr><th scope="col">Voce</th><th scope="col">Esito</th><th scope="col">Nota</th></tr></thead>
    <tbody>
    <?php foreach ($voci as $v): ?>
      <tr><td><?= $e($v['nome']) ?></td>
        <td><?= $v['ok'] ? '<span class="badge text-bg-success">a posto</span>' : ($v['indispensabile'] ? '<span class="badge text-bg-danger">manca</span>' : '<span class="badge text-bg-warning">da sistemare</span>') ?></td>
        <td class="small"><?= $e($v['nota']) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</div>
<div class="card card-body mb-4" style="max-width: 52rem">
  <h2 class="h5">File che da fuori non si devono aprire</h2>
  <p class="small text-body-secondary mb-2">Il controllo lo fa adesso il tuo browser, chiedendo i file come farebbe un estraneo.</p>
  <table class="table table-sm align-middle mb-2">
    <tbody>
    <?php foreach ($protetti as $url => $nome): ?>
      <tr><td><?= $e($nome) ?></td><td class="text-end"><span class="badge text-bg-light border" data-protetto="<?= $e($url) ?>">non verificato</span></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  <p class="alert alert-danger small mb-0" id="aperti" hidden>Qualche file è leggibile da chiunque: il server non applica i file <code>.htaccess</code>.
    Non caricare dati veri finché non è risolto, e chiedi all'assistenza dell'hosting di attivarli (su Apache: <code>AllowOverride All</code>).</p>
</div>
<script src="assets/js/controllo.js?v=<?= $e(GIC_VERSIONE) ?>" defer></script>
