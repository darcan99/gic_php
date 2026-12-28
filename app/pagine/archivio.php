<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/archivio.php
 *  Descrizione ..: Archivio documenti: cartelle a sinistra, documenti a
 *                  destra, ricerca per testo, anno e collegamento. Tutti i
 *                  soci consultano ciò che è per i soci; gli admin
 *                  caricano, organizzano e scaricano tutto in ZIP.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 *  0.21.0 2026-12-17  D.Candela  Per gli admin, il collegamento alla copia su Google Drive.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$admin = Permessi::isAdmin();
$filtri = [
    'cartella' => isset($_GET['cartella']) && ctype_digit((string) $_GET['cartella']) ? (int) $_GET['cartella'] : 0,
    'anno'     => isset($_GET['anno']) && ctype_digit((string) $_GET['anno']) ? (string) $_GET['anno'] : '',
    'testo'    => is_string($_GET['testo'] ?? null) ? trim($_GET['testo']) : '',
    'rif'      => isset(Archivio::RIFERIMENTI[$_GET['rif'] ?? '']) ? (string) $_GET['rif'] : '',
];
$cartelle = Archivio::cartelle();
$documenti = Archivio::elenco($filtri);
$anni = Archivio::anni();
$scelta = array_values(array_filter($cartelle, static fn($c) => (int) $c['id_cartella'] === $filtri['cartella']))[0] ?? null;
$totale = array_sum(array_column($cartelle, 'n_documenti'));
$filtrato = $filtri['anno'] !== '' || $filtri['testo'] !== '' || $filtri['rif'] !== '';
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$url = static fn(array $extra): string => 'index.php?' . http_build_query(array_filter($extra + ['p' => 'archivio'] + $filtri, static fn($v) => $v !== '' && $v !== 0));
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
  <h1 class="h3 mb-0">Archivio documenti</h1>
  <div class="d-flex flex-wrap gap-2">
    <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'archivio'] + $filtri, 'Stampa l\'indice', 'btn btn-outline-secondary') ?>
    <?php if ($admin): ?>
    <a class="btn btn-outline-secondary" href="index.php?p=archivio-zip" data-gic="zip"><i class="bi bi-file-earmark-zip" aria-hidden="true"></i> Scarica tutto (ZIP)</a>
    <a class="btn btn-outline-secondary" href="index.php?p=archivio-cartelle"><i class="bi bi-folder-plus" aria-hidden="true"></i> Cartelle</a>
    <a class="btn btn-primary" href="index.php?p=documento-modulo<?= $scelta !== null ? '&amp;cartella=' . (int) $scelta['id_cartella'] : '' ?>"><i class="bi bi-upload" aria-hidden="true"></i> Carica documento</a>
    <?php elseif ((Auth::utente()['id_socio'] ?? null) !== null): ?>
    <a class="btn btn-outline-primary" href="index.php?p=documento-modulo"><i class="bi bi-upload" aria-hidden="true"></i> Carica un mio documento</a>
    <?php endif; ?>
  </div>
</div>
<?php if (!$admin): ?>
<p class="small text-body-secondary">Qui trovi i documenti del gruppo aperti ai soci e quelli collegati alla tua scheda (che vedono solo gli amministratori e te).</p>
<?php endif; ?>

<div class="row g-4">
  <nav class="col-lg-3" aria-label="Cartelle">
    <div class="list-group small" data-gic="cartelle">
      <a class="list-group-item list-group-item-action d-flex justify-content-between<?= $scelta === null ? ' active' : '' ?>" href="<?= $e($url(['cartella' => 0])) ?>"<?= $scelta === null ? ' aria-current="true"' : '' ?>>
        <span><i class="bi bi-archive" aria-hidden="true"></i> Tutte le cartelle</span><span class="badge text-bg-light border"><?= (int) $totale ?></span></a>
      <?php foreach ($cartelle as $c): $qui = (int) $c['id_cartella'] === $filtri['cartella']; ?>
      <a class="list-group-item list-group-item-action d-flex justify-content-between<?= $qui ? ' active' : '' ?>" href="<?= $e($url(['cartella' => (int) $c['id_cartella']])) ?>"<?= $qui ? ' aria-current="true"' : '' ?> data-cartella="<?= $e($c['codice']) ?>">
        <span><i class="bi bi-folder<?= $qui ? '2-open' : '' ?>" aria-hidden="true"></i> <?= $e($c['nome']) ?><?= $admin && $c['riservata'] ? ' <i class="bi bi-lock" title="Riservata: i documenti nuovi nascono per i soli admin" aria-hidden="true"></i>' : '' ?></span>
        <span class="badge text-bg-light border"><?= (int) $c['n_documenti'] ?></span></a>
      <?php endforeach; ?>
    </div>
  </nav>

  <div class="col-lg-9">
    <form method="get" action="index.php" class="row g-2 align-items-end mb-3" role="search">
      <input type="hidden" name="p" value="archivio">
      <?php if ($filtri['cartella'] > 0): ?><input type="hidden" name="cartella" value="<?= $filtri['cartella'] ?>"><?php endif; ?>
      <div class="col-md-5"><label class="form-label small" for="testo">Cerca</label>
        <input class="form-control" type="search" id="testo" name="testo" value="<?= $e($filtri['testo']) ?>" placeholder="Titolo, descrizione o nome del file"></div>
      <div class="col-6 col-md-2"><label class="form-label small" for="anno">Anno</label>
        <select class="form-select" id="anno" name="anno"><option value="">Tutti</option>
          <?php foreach ($anni as $a): ?><option<?= (string) $a === $filtri['anno'] ? ' selected' : '' ?>><?= $a ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-6 col-md-3"><label class="form-label small" for="rif">Collegati a</label>
        <select class="form-select" id="rif" name="rif"><option value="">Qualunque</option>
          <?php foreach (Archivio::RIFERIMENTI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $filtri['rif'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
        </select></div>
      <div class="col-md-2 d-flex gap-2"><button class="btn btn-secondary flex-grow-1" type="submit">Filtra</button></div>
    </form>

    <h2 class="h5"><?= $e($scelta['nome'] ?? 'Tutte le cartelle') ?> <small class="text-body-secondary" data-gic="conteggio"><?= count($documenti) ?> documenti</small>
      <?php if ($filtrato): ?><a class="btn btn-sm btn-link" href="<?= $e('index.php?p=archivio' . ($filtri['cartella'] > 0 ? '&cartella=' . $filtri['cartella'] : '')) ?>">Azzera filtri</a><?php endif; ?></h2>

    <?php if ($documenti === []): ?>
    <div class="alert alert-light border">Nessun documento<?= $filtrato ? ' con questi filtri' : ' in questa cartella' ?>.</div>
    <?php else: ?>
    <div class="table-responsive">
    <table class="table table-hover align-middle">
      <thead><tr><th>Documento</th><?php if ($scelta === null): ?><th>Cartella</th><?php endif; ?><th>Anno</th><th>Collegato a</th><th class="text-end">Peso</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($documenti as $d):
          $rif = $d['rif_tipo'] !== null ? Archivio::nomeRiferimento($d['rif_tipo'], $d['rif_id']) : null; ?>
        <tr data-documento="<?= $e($d['id_documento']) ?>">
          <td>
            <i class="bi <?= Archivio::icona($d['file_percorso']) ?> text-body-secondary" aria-hidden="true"></i>
            <?php if ($d['file_percorso'] !== null): ?>
            <a href="index.php?p=documento-file&amp;id=<?= $e($d['id_documento']) ?>" target="_blank" rel="noopener"><?= $e($d['titolo']) ?></a>
            <?php else: ?><?= $e($d['titolo']) ?><?php endif; ?>
            <?php if ($d['collegamento'] !== null): ?><a class="small ms-1" href="<?= $e($d['collegamento']) ?>" target="_blank" rel="noopener noreferrer" title="Collegamento esterno"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden">Collegamento esterno</span></a><?php endif; ?>
            <?php if ($admin && $d['visibilita'] === 'admin'): ?><span class="badge text-bg-secondary" data-gic="riservato">solo admin</span><?php endif; ?>
            <?php if ($d['data_documento'] !== null): ?><span class="small text-body-secondary ms-1"><?= $e(Csv::data($d['data_documento'])) ?></span><?php endif; ?>
            <?php if ($d['descrizione'] !== null): ?><div class="small text-body-secondary"><?= Viste::tronca($d['descrizione'], 140) ?></div><?php endif; ?>
            <?php if ($admin && $d['file_percorso'] !== null): ?><div class="small font-monospace text-body-tertiary" title="Dove sta il file sul server">archivio/<?= $e($d['file_percorso']) ?></div><?php endif; ?>
          </td>
          <?php if ($scelta === null): ?><td class="small"><?= $e($d['cartella']) ?></td><?php endif; ?>
          <td><?= (int) $d['anno'] ?></td>
          <td class="small"><?php if ($d['rif_tipo'] !== null): ?><?= $rif !== null ? '<a href="' . $e(Archivio::urlRiferimento($d['rif_tipo'], $d['rif_id'])) . '">' . $e($rif) . '</a>' : '<span class="text-body-secondary">' . $e(Archivio::RIFERIMENTI[$d['rif_tipo']]) . ' non più presente</span>' ?><?php endif; ?></td>
          <td class="text-end small text-nowrap"><?= $e(Archivio::peso($d['dimensione'] === null ? null : (int) $d['dimensione'])) ?></td>
          <td class="text-end text-nowrap">
            <?php if ($admin && ($suDrive = Drive::link($d['id_documento'])) !== null): ?><a class="btn btn-sm btn-link" href="<?= $e($suDrive) ?>" target="_blank" rel="noopener" title="La copia su Google Drive" data-gic="su-drive"><i class="bi bi-google" aria-hidden="true"></i><span class="visually-hidden">Su Drive</span></a><?php endif; ?>
            <?php if ($d['file_percorso'] !== null): ?><a class="btn btn-sm btn-link" href="index.php?p=documento-file&amp;id=<?= $e($d['id_documento']) ?>&amp;scarica=1" title="Scarica"><i class="bi bi-download" aria-hidden="true"></i><span class="visually-hidden">Scarica</span></a><?php endif; ?>
            <?php if (Archivio::puoModificare($d)): ?><a class="btn btn-sm btn-link" href="index.php?p=documento-modulo&amp;id=<?= $e($d['id_documento']) ?>" title="Modifica"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></a><?php endif; ?>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <?php endif; ?>
  </div>
</div>
