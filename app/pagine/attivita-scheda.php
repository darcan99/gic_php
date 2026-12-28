<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/attivita-scheda.php
 *  Descrizione ..: Scheda di un'attività: dati, partecipanti, materiale,
 *                  frecce verso la precedente e la successiva, e le azioni
 *                  Clona, Modifica, Elimina, Trasforma in uscita di
 *                  progetto (R-TRAS-1).
 *
 *                  La scelta del progetto esistente è un elenco con i
 *                  gruppi «Aperti» e «Chiusi» al posto del filtro a tre
 *                  bottoni dell'originale.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.6.0  2026-12-16  D.Candela  Prima stesura.
 *  0.23.0 2026-12-23  D.Candela  Modifica, Trasforma ed Elimina solo a chi può (R-REL-1).
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$qui = 'index.php?p=attivita-scheda&id=' . rawurlencode($id);
$errore = '';
$post = static fn(string $k): string => is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($post('azione')) {
            case 'elimina':
                Attivita::elimina($id);
                Auth::messaggio('successo', 'Attività eliminata.');
                header('Location: index.php?p=attivita');
                exit;
            case 'trasforma':
                $progetto = $post('verso') === 'esistente' ? $post('id_progetto') : null;
                if ($progetto === '') {
                    throw new RegolaEccezione('Scegli il progetto in cui spostare l\'attività.');
                }
                $idProgetto = Attivita::trasformaInUscita($id, $progetto, $post('titolo'), $post('tipo_progetto'));
                Auth::messaggio('successo', 'Attività trasformata in uscita di progetto.');
                header('Location: index.php?p=progetto&id=' . rawurlencode($idProgetto));
                exit;
        }
        throw new RegolaEccezione('Azione non riconosciuta.');
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$a = Attivita::scheda($id);
if ($a === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Attività non trovata (forse è stata eliminata o trasformata in uscita). <a href="index.php?p=attivita" class="alert-link">Torna alle attività</a></div>';
    return;
}
$movimenti = Attivita::contaMovimenti($id);
$puoModificare = Permessi::puoModificareRelazione($a['id_socio']);
$progetti = Progetti::perScelta();
$e = [Viste::class, 'esc'];
$c = $e(rawurlencode($id));
$titoloProposto = $a['topos_attivita'] ?: ($a['tipo_attivita'] ?: '');
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=attivita">Attività</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
  <div>
    <h1 class="h3 mb-0"><?= $e($a['label_attivita']) ?></h1>
    <p class="small text-body-secondary mb-0">Compilata il <?= Viste::data($a['data_compilazione']) ?> da <?= $e($a['label_socio'] ?? '—') ?></p>
  </div>
  <?= Viste::frecce(Attivita::vicine($id), 'index.php?p=attivita-scheda&id=', 'id_attivita', 'data_attivita') ?>
</div>

<div class="d-flex flex-wrap align-items-start gap-2 mb-3">
  <?php if ($puoModificare): ?><a class="btn btn-outline-primary btn-sm" href="index.php?p=attivita-modulo&amp;id=<?= $c ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a><?php endif; ?>
  <a class="btn btn-outline-secondary btn-sm" href="index.php?p=attivita-modulo&amp;clona=<?= $c ?>"><i class="bi bi-copy" aria-hidden="true"></i> Clona</a>
  <?= Stampa::pulsante('scheda-stampa', ['id' => $id]) ?>
  <?php if ($puoModificare): ?>
  <details class="text-start">
    <summary class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-right-square" aria-hidden="true"></i> Trasforma in uscita di progetto</summary>
    <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 34rem; z-index: 5" data-gic="trasforma">
      <?= Auth::campoToken() ?>
      <input type="hidden" name="azione" value="trasforma">
      <p class="small mb-2"><strong>Cosa succede:</strong> l'attività diventa un'uscita del progetto scelto, con gli stessi dati e partecipanti;
        i partecipanti si aggiungono a quelli del progetto e il materiale<?= $movimenti > 0 ? " ($movimenti movimenti)" : '' ?> passa al progetto.
        L'attività sparisce dall'elenco delle attività.</p>
      <div class="form-check"><input class="form-check-input" type="radio" name="verso" id="verso-nuovo" value="nuovo" checked>
        <label class="form-check-label" for="verso-nuovo">In un progetto nuovo</label></div>
      <div class="ms-4 mb-2 row g-2">
        <div class="col-sm-7"><label class="form-label small" for="titolo">Titolo del progetto</label>
          <input class="form-control form-control-sm" id="titolo" name="titolo" value="<?= $e($titoloProposto) ?>"></div>
        <div class="col-sm-5"><label class="form-label small" for="tipo_progetto">Tipo</label>
          <select class="form-select form-select-sm" id="tipo_progetto" name="tipo_progetto"><option value="">—</option>
            <?php foreach (Progetti::TIPI as $t): ?><option><?= $e($t) ?></option><?php endforeach; ?></select></div>
      </div>
      <div class="form-check"><input class="form-check-input" type="radio" name="verso" id="verso-esistente" value="esistente"<?= $progetti === [] ? ' disabled' : '' ?>>
        <label class="form-check-label" for="verso-esistente">In un progetto esistente</label></div>
      <div class="ms-4 mb-3">
        <label class="visually-hidden" for="id_progetto">Progetto</label>
        <select class="form-select form-select-sm" id="id_progetto" name="id_progetto"><option value="">Scegli il progetto…</option>
          <?php foreach ([0 => 'Aperti', 1 => 'Chiusi'] as $chiuso => $gruppo): ?>
          <optgroup label="<?= $gruppo ?>">
            <?php foreach ($progetti as $p): if ((int) $p['chiuso'] !== $chiuso) { continue; } ?>
            <option value="<?= $e($p['id_progetto']) ?>"><?= $e($p['descrizione_progetto']) ?><?= $p['anno_progetto'] ? ' (' . (int) $p['anno_progetto'] . ')' : '' ?></option>
            <?php endforeach; ?>
          </optgroup>
          <?php endforeach; ?>
        </select>
      </div>
      <button class="btn btn-primary btn-sm" type="submit">Trasforma</button>
    </form>
  </details>
  <details class="text-start">
    <summary class="btn btn-outline-danger btn-sm"><i class="bi bi-trash" aria-hidden="true"></i> Elimina</summary>
    <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 shadow-sm position-absolute" style="max-width: 24rem; z-index: 5">
      <?= Auth::campoToken() ?>
      <input type="hidden" name="azione" value="elimina">
      <p class="small mb-2">Eliminare questa attività?<?= $movimenti > 0 ? " Verranno eliminati anche i suoi <strong>$movimenti movimenti di materiale</strong>." : '' ?> Non si può annullare.</p>
      <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
    </form>
  </details>
  <?php endif; ?>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<dl class="row mb-0" style="max-width: 56rem">
  <dt class="col-sm-3">Data</dt><dd class="col-sm-9"><?= Viste::data($a['data_attivita']) ?></dd>
  <dt class="col-sm-3">Tipo</dt><dd class="col-sm-9"><?= $e($a['tipo_attivita']) ?: '—' ?></dd>
  <dt class="col-sm-3">Luogo</dt><dd class="col-sm-9"><?= $e($a['topos_attivita']) ?: '—' ?></dd>
  <dt class="col-sm-3">Descrizione</dt><dd class="col-sm-9"><?= nl2br($e($a['descrizione_attivita'])) ?: '—' ?></dd>
  <dt class="col-sm-3">Organizzatore</dt><dd class="col-sm-9"><?= $e($a['organizzatore']) ?: '—' ?></dd>
  <dt class="col-sm-3">Partecipanti</dt><dd class="col-sm-9" data-gic="partecipanti"><?= Viste::elencoPartecipanti('attivita', $id) ?></dd>
  <dt class="col-sm-3">Allegati</dt><dd class="col-sm-9"><?= Viste::allegati($a['link_allegati']) ?></dd>
  <dt class="col-sm-3">Note</dt><dd class="col-sm-9"><?= nl2br($e($a['note'])) ?: '—' ?></dd>
</dl>

<?= Viste::materiale('attivita', $id) ?>
