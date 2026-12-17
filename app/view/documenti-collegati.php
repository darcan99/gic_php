<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/view/documenti-collegati.php
 *  Descrizione ..: Il riquadro «Documenti» di una scheda (socio, articolo,
 *                  riunione): i documenti collegati che chi guarda può
 *                  vedere e il pulsante per caricarne uno.
 *                  Prima di includerlo: $dcTipo, $dcId, $dcPuoCaricare.
 *  Versione .....: 0.19.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$dcDocumenti = Archivio::collegati($dcTipo, $dcId);
if ($dcDocumenti !== [] || $dcPuoCaricare):
?>
<section class="card mb-4" data-gic="documenti-collegati">
  <div class="card-header d-flex justify-content-between align-items-center">
    <span><i class="bi bi-archive" aria-hidden="true"></i> Documenti <span class="badge text-bg-light border"><?= count($dcDocumenti) ?></span></span>
    <?php if ($dcPuoCaricare): ?>
    <a class="btn btn-sm btn-outline-primary" href="<?= Testo::esc('index.php?' . http_build_query(['p' => 'documento-modulo', 'rif_tipo' => $dcTipo, 'rif_id' => $dcId])) ?>"><i class="bi bi-upload" aria-hidden="true"></i> Aggiungi</a>
    <?php endif; ?>
  </div>
  <?php if ($dcDocumenti === []): ?>
  <div class="card-body small text-body-secondary">Nessun documento<?= $dcTipo === 'socio' ? '. Qui vanno certificato medico, autocertificazioni, attestati: li vedono solo gli amministratori e il socio.' : '.' ?></div>
  <?php else: ?>
  <ul class="list-group list-group-flush small">
    <?php foreach ($dcDocumenti as $dcD): ?>
    <li class="list-group-item d-flex justify-content-between align-items-center gap-2" data-documento="<?= Testo::esc($dcD['id_documento']) ?>">
      <span><i class="bi <?= Archivio::icona($dcD['file_percorso']) ?> text-body-secondary" aria-hidden="true"></i>
        <?php if ($dcD['file_percorso'] !== null): ?><a href="index.php?p=documento-file&amp;id=<?= Testo::esc($dcD['id_documento']) ?>" target="_blank" rel="noopener"><?= Testo::esc($dcD['titolo']) ?></a><?php else: ?><?= Testo::esc($dcD['titolo']) ?><?php endif; ?>
        <?php if ($dcD['collegamento'] !== null): ?><a href="<?= Testo::esc($dcD['collegamento']) ?>" target="_blank" rel="noopener noreferrer" title="Collegamento esterno"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span class="visually-hidden">Collegamento esterno</span></a><?php endif; ?>
        <span class="text-body-secondary"><?= Testo::esc($dcD['cartella']) ?> · <?= $dcD['data_documento'] !== null ? Testo::esc(Csv::data($dcD['data_documento'])) : (int) $dcD['anno'] ?></span></span>
      <?php if (Archivio::puoModificare($dcD)): ?><a class="btn btn-sm btn-link py-0" href="index.php?p=documento-modulo&amp;id=<?= Testo::esc($dcD['id_documento']) ?>" title="Modifica"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></a><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
</section>
<?php endif; ?>
