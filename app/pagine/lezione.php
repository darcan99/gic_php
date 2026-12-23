<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/lezione.php
 *  Descrizione ..: Una lezione o un'uscita del corso: dati (direttore e
 *                  admin) e presenze di allievi e istruttori (anche gli
 *                  istruttori del corso). Un'uscita si può collegare a
 *                  un'attività, che porta con sé il materiale movimentato.
 *  Versione .....: 0.34.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.34.0 2026-12-23  D.Candela  Pulsante che crea l'attività già compilata.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$lezione = $id !== null ? Scuola::lezione($id) : null;
$corso = Scuola::corso($lezione['id_corso'] ?? (is_string($_GET['corso'] ?? null) ? $_GET['corso'] : ''));
if ($corso === null || ($id !== null && $lezione === null) || !Scuola::puoSeguire($corso)) {
    throw new AuthEccezione('Lezione non trovata, o non segui questo corso.');
}
$gestisce = Scuola::puoGestire($corso);
if ($id === null) {
    Scuola::esigiGestione($corso);
}
$chiavi = ['tipo', 'data', 'ora', 'titolo', 'luogo', 'id_attivita', 'note'];
$campi = [];
foreach ($chiavi as $k) {
    $campi[$k] = $lezione !== null ? (string) ($lezione[$k] ?? '') : '';
}
$campi['ora'] = substr($campi['ora'], 0, 5);
$errore = '';
$torna = 'index.php?p=corso&id=' . rawurlencode($corso['id_corso']);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    try {
        if ($azione === 'presenze' && $id !== null) {
            Scuola::segnaPresenze($corso, $id, is_array($_POST['presenti'] ?? null) ? $_POST['presenti'] : [], is_array($_POST['istruttori'] ?? null) ? $_POST['istruttori'] : []);
            Auth::messaggio('successo', 'Presenze salvate.');
            header('Location: ' . $torna);
            exit;
        }
        if ($azione === 'elimina' && $id !== null) {
            Scuola::eliminaLezione($corso, $id);
            Auth::messaggio('successo', 'Lezione eliminata.');
            header('Location: ' . $torna);
            exit;
        }
        foreach ($chiavi as $k) {
            if (is_string($_POST[$k] ?? null)) {
                $campi[$k] = $_POST[$k];
            }
        }
        $nuovo = Scuola::salvaLezione($corso, $id, $campi);
        Auth::messaggio('successo', $id === null ? 'Lezione aggiunta al calendario.' : 'Lezione salvata.');
        header('Location: ' . ($id === null ? $torna : 'index.php?p=lezione&id=' . rawurlencode($nuovo)));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$iscritti = array_filter(Scuola::iscritti($corso), static fn($i) => $i['ritirato_il'] === null);
$staff = [];
if ($corso['id_direttore'] !== null) {
    $staff[(int) $corso['id_direttore']] = $corso['direttore'] . ' (direttore)';
}
foreach (Scuola::istruttori($corso['id_corso']) as $s) {
    $staff[(int) $s['id_socio']] = $s['label_socio'];
}
$attivitaGiorno = $campi['data'] !== '' ? Db::righe("SELECT id_attivita, tipo_attivita, topos_attivita FROM attivita WHERE data_attivita = ? OR id_attivita = ? ORDER BY topos_attivita", [$campi['data'], $campi['id_attivita']]) : [];
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=corsi">Corsi</a> › <a href="<?= $e($torna) ?>"><?= $e($corso['titolo']) ?></a></nav>
<h1 class="h3 mb-3"><?= $lezione === null ? 'Nuova lezione o uscita' : $e(Scuola::TIPI_LEZIONE[$lezione['tipo']] . ' del ' . Csv::data($lezione['data'])) ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<?php if ($lezione !== null): ?>
<form method="post" class="card card-body mb-4" style="max-width: 52rem" data-gic="presenze">
  <?= Auth::campoToken() ?><input type="hidden" name="azione" value="presenze">
  <h2 class="h5">Presenze <?= $lezione['presenze_segnate'] ? '<span class="badge text-bg-success">segnate</span>' : '<span class="badge text-bg-light border">da segnare</span>' ?></h2>
  <p class="small text-body-secondary mb-2">La frequenza di ogni allievo conta le lezioni con le presenze segnate.</p>
  <div class="row">
    <div class="col-md-7"><h3 class="h6">Allievi</h3>
      <?php if ($iscritti === []): ?><p class="small text-body-secondary">Nessun iscritto.</p><?php endif; ?>
      <?php foreach ($iscritti as $i): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="presenti[]" value="<?= $e($i['id_iscritto']) ?>" id="p-<?= $e($i['id_iscritto']) ?>"<?= in_array($i['id_iscritto'], $lezione['presenti'], true) ? ' checked' : '' ?>>
        <label class="form-check-label" for="p-<?= $e($i['id_iscritto']) ?>"><?= $e($i['nome']) ?></label></div>
      <?php endforeach; ?></div>
    <div class="col-md-5"><h3 class="h6">Istruttori</h3>
      <?php foreach ($staff as $s => $nome): ?>
      <div class="form-check"><input class="form-check-input" type="checkbox" name="istruttori[]" value="<?= $s ?>" id="i-<?= $s ?>"<?= in_array($s, $lezione['istruttori'], true) ? ' checked' : '' ?>>
        <label class="form-check-label" for="i-<?= $s ?>"><?= $e($nome) ?></label></div>
      <?php endforeach; ?></div>
  </div>
  <div class="mt-3"><button class="btn btn-primary" type="submit">Salva le presenze</button></div>
</form>
<?php endif; ?>

<?php if ($gestisce): ?>
<form method="post" class="card card-body mb-4" style="max-width: 52rem">
  <?= Auth::campoToken() ?><input type="hidden" name="azione" value="salva">
  <?php if ($lezione !== null): ?><h2 class="h5">Dati della lezione</h2><?php endif; ?>
  <div class="row g-3">
    <div class="col-md-4"><label class="form-label" for="tipo">Tipo</label>
      <select class="form-select" id="tipo" name="tipo" required><option value="">—</option>
        <?php foreach (Scuola::TIPI_LEZIONE as $k => $l): ?><option value="<?= $k ?>"<?= $k === $campi['tipo'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-4"><label class="form-label" for="data">Data</label><input class="form-control" type="date" id="data" name="data" required value="<?= $e($campi['data']) ?>"></div>
    <div class="col-6 col-md-4"><label class="form-label" for="ora">Ora</label><input class="form-control" type="time" id="ora" name="ora" value="<?= $e($campi['ora']) ?>"></div>
    <div class="col-md-7"><label class="form-label" for="titolo">Argomento o meta</label><input class="form-control" id="titolo" name="titolo" required maxlength="150" value="<?= $e($campi['titolo']) ?>" placeholder="Es. Geologia e carsismo; Grotta del Cervo"></div>
    <div class="col-md-5"><label class="form-label" for="luogo">Luogo</label><input class="form-control" id="luogo" name="luogo" maxlength="255" value="<?= $e($campi['luogo']) ?>"></div>
    <div class="col-md-7"><label class="form-label" for="attivita">Attività collegata <span class="text-body-secondary">(per il materiale)</span></label>
      <select class="form-select" id="attivita" name="id_attivita"><option value="">—</option>
        <?php foreach ($attivitaGiorno as $a): ?><option value="<?= $e($a['id_attivita']) ?>"<?= $a['id_attivita'] === $campi['id_attivita'] ? ' selected' : '' ?>><?= $e(trim($a['tipo_attivita'] . ' ' . $a['topos_attivita'])) ?></option><?php endforeach; ?></select>
      <?php if ($lezione !== null && $lezione['id_attivita'] !== null): ?><div class="form-text"><a href="index.php?p=attivita-scheda&amp;id=<?= $e(rawurlencode($lezione['id_attivita'])) ?>">Apri l'attività</a></div>
      <?php elseif ($lezione !== null): ?><a class="btn btn-outline-primary btn-sm mt-2" href="index.php?p=attivita-modulo&amp;lezione=<?= $e(rawurlencode($id)) ?>" data-gic="crea-attivita"><i class="bi bi-plus-lg" aria-hidden="true"></i> Crea l'attività da questa lezione</a>
      <?php else: ?><div class="form-text">Per crearne una nuova aggiungi prima la lezione: si compila da sé.</div><?php endif; ?></div>
    <div class="col-12"><label class="form-label" for="note">Note</label><textarea class="form-control" id="note" name="note" rows="2"><?= $e($campi['note']) ?></textarea></div>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit"><?= $lezione === null ? 'Aggiungi' : 'Salva' ?></button><a class="btn btn-link" href="<?= $e($torna) ?>">Torna al corso</a></div>
</form>
<?php if ($lezione !== null): ?>
<details class="mb-4"><summary class="btn btn-outline-danger btn-sm">Elimina lezione</summary>
  <form method="post" class="card card-body mt-2" style="max-width: 24rem"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="elimina">
    <p class="small mb-2">Si cancellano anche le presenze segnate.</p><button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button></form></details>
<?php endif; ?>
<?php endif; ?>
