<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/soci.php
 *  Descrizione ..: Elenco dei soci con ricerca e filtri (stato, anno di
 *                  associazione), come la pagina Soci dell'originale.
 *
 *                  I filtri stanno nell'indirizzo (GET) e non in memoria:
 *                  l'elenco filtrato si può ricaricare, salvare nei
 *                  preferiti, ed esportare in CSV con gli stessi filtri.
 *                  Email, telefono e data di nascita si vedono e si cercano
 *                  solo da amministratore.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.15.0 2026-12-17  D.Candela  Codice socio nell'elenco; per gli admin codice fiscale e comune di residenza.
 *  0.18.0 2026-12-17  D.Candela  Pulsante «Tesserini» per stamparli tutti (admin).
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$filtri = [
    'testo' => is_string($_GET['testo'] ?? null) ? trim($_GET['testo']) : '',
    'stato' => is_string($_GET['stato'] ?? null) && isset(Soci::STATI[$_GET['stato']]) ? $_GET['stato'] : 'attivi',
    'anno'  => is_string($_GET['anno'] ?? null) && ctype_digit($_GET['anno']) ? $_GET['anno'] : '',
    'certificato' => Permessi::isAdmin() && is_string($_GET['certificato'] ?? null) && isset(Soci::CERTIFICATO[$_GET['certificato']]) ? $_GET['certificato'] : '',
];
$soci = Soci::elenco($filtri);
$anni = Soci::anni();
$admin = Permessi::isAdmin();
$filtrato = $filtri['testo'] !== '' || $filtri['anno'] !== '' || $filtri['stato'] !== 'attivi' || $filtri['certificato'] !== '';
$conCertificato = $admin && (!empty(Configurazione::gruppo()['certificato_richiesto']) || $filtri['certificato'] !== '');
$csv = 'index.php?' . http_build_query(['p' => 'soci-csv'] + array_filter($filtri, static fn($v) => $v !== ''));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Soci</h1>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= Testo::esc($csv) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'soci'] + $filtri, 'Stampa', 'btn btn-outline-secondary') ?>
    <?php if ($admin): ?>
    <?= Stampa::pulsante('soci-libro', [], 'Libro soci', 'btn btn-outline-secondary') ?>
    <a class="btn btn-outline-secondary" href="index.php?p=tesserino&amp;blocco=1" target="_blank"><i class="bi bi-person-vcard" aria-hidden="true"></i> Tesserini</a>
    <a class="btn btn-primary" href="index.php?p=socio-modulo"><i class="bi bi-person-plus" aria-hidden="true"></i> Nuovo socio</a>
    <?php endif; ?>
  </div>
</div>

<form method="get" action="index.php" class="row g-2 align-items-end mb-3" role="search">
  <input type="hidden" name="p" value="soci">
  <div class="<?= $admin ? 'col-md-3' : 'col-md-5' ?>">
    <label class="form-label small" for="testo">Cerca</label>
    <input class="form-control" type="search" id="testo" name="testo" value="<?= Testo::esc($filtri['testo']) ?>"
           placeholder="<?= $admin ? 'Nome, cognome, codice, email, telefono, codice fiscale' : 'Nome, cognome o codice' ?>">
  </div>
  <div class="col-6 col-md-2">
    <label class="form-label small" for="anno">Anno di associazione</label>
    <select class="form-select" id="anno" name="anno">
      <option value="">Tutti</option>
      <?php foreach ($anni as $a): ?>
      <option value="<?= $a ?>"<?= (string) $a === $filtri['anno'] ? ' selected' : '' ?>><?= $a ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <?php if ($admin): ?>
  <div class="col-6 col-md-2"><label class="form-label small" for="certificato">Certificato medico</label>
    <select class="form-select" id="certificato" name="certificato"><?php foreach (Soci::CERTIFICATO as $k => $t): ?><option value="<?= $k ?>"<?= $k === $filtri['certificato'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?></select></div>
  <?php endif; ?>
  <div class="col-6 col-md-3">
    <span class="form-label small d-block">Stato</span>
    <div class="btn-group w-100" role="group" aria-label="Stato">
      <?php foreach (Soci::STATI as $valore => $etichetta): ?>
      <input type="radio" class="btn-check" name="stato" id="stato-<?= $valore ?>" value="<?= $valore ?>"<?= $filtri['stato'] === $valore ? ' checked' : '' ?>>
      <label class="btn btn-outline-secondary btn-sm" for="stato-<?= $valore ?>"><?= $etichetta ?></label>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="col-md-2 d-flex gap-2">
    <button class="btn btn-secondary flex-grow-1" type="submit">Filtra</button>
    <?php if ($filtrato): ?><a class="btn btn-link" href="index.php?p=soci">Azzera</a><?php endif; ?>
  </div>
</form>

<p class="small text-body-secondary" data-gic="conteggio"><?= count($soci) ?> <?= count($soci) === 1 ? 'socio' : 'soci' ?></p>

<?php if ($soci === []): ?>
<div class="alert alert-light border">Nessun socio trovato<?= $filtrato ? ' con i filtri attivi' : '' ?>.</div>
<?php else: ?>
<div class="table-responsive">
<table class="table table-hover align-middle">
  <thead><tr>
    <th>N.</th><th>Socio</th><th>Anno di associazione</th><th>Attivo</th>
    <?php if ($admin): ?><th>Email</th><th>Telefono</th><th>Data di nascita</th><th>Codice fiscale</th><th>Comune</th><?= $conCertificato ? '<th>Certificato</th>' : '' ?><th>Utenza</th><?php endif; ?>
  </tr></thead>
  <tbody>
  <?php foreach ($soci as $s): ?>
    <tr data-socio="<?= (int) $s['id_socio'] ?>">
      <td class="text-body-secondary"><?= Testo::esc($s['codice_socio']) ?></td>
      <td><a href="index.php?p=socio&amp;id=<?= (int) $s['id_socio'] ?>"><?= Testo::esc($s['label_socio']) ?></a></td>
      <td><?= $s['anno_di_associazione'] ?? '<span class="text-body-secondary">—</span>' ?></td>
      <td><?= $s['attivo'] ? '<span class="badge text-bg-success">Sì</span>' : '<span class="badge text-bg-secondary">No</span>' ?></td>
      <?php if ($admin): ?>
      <td><?= Testo::esc($s['email']) ?></td>
      <td><?= Testo::esc($s['numero_telefono']) ?></td>
      <td><?= Testo::esc(Csv::data($s['data_di_nascita'])) ?></td>
      <td class="font-monospace small"><?= Testo::esc($s['codice_fiscale']) ?></td>
      <td><?= Testo::esc($s['comune']) ?><?= $s['provincia'] !== null ? ' (' . Testo::esc($s['provincia']) . ')' : '' ?></td>
      <?php if ($conCertificato): ?><td class="text-nowrap" data-gic="certificato"><?= $s['certificato'] === null ? '<span class="badge text-bg-warning">manca</span>' : ($s['certificato'] < date('Y-m-d') ? '<span class="badge text-bg-danger">scaduto</span> ' : '') . Csv::data($s['certificato']) ?></td><?php endif; ?>
      <td><?= $s['ruolo'] !== null ? Testo::esc(Utenti::RUOLI[$s['ruolo']] ?? $s['ruolo']) : '<span class="text-body-secondary">nessuna</span>' ?></td>
      <?php endif; ?>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<?php endif; ?>
