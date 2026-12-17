<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/allievo-modulo.php
 *  Descrizione ..: Registra o modifica un allievo esterno (R-SCU-4). Con
 *                  ?corso= lo iscrive subito a quel corso.
 *  Versione .....: 0.20.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$a = $id !== null ? Scuola::allievo($id) : null;
if ($id !== null && ($a === null || !Scuola::puoModificareAllievo($id))) {
    throw new AuthEccezione('Allievo non trovato o non modificabile da te.');
}
$corso = $id === null && is_string($_GET['corso'] ?? null) ? Scuola::corso($_GET['corso']) : null;
if ($corso !== null) {
    Scuola::esigiGestione($corso);
} elseif ($id === null && !Permessi::isAdmin() && !Scuola::eDirettore()) {
    throw new AuthEccezione('Gli allievi li registrano gli amministratori e i direttori dei corsi.');
}
$campi = [];
foreach (Scuola::CAMPI_ALLIEVO as $k) {
    $campi[$k] = $a !== null ? (string) ($a[$k] ?? '') : '';
}
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (Scuola::CAMPI_ALLIEVO as $k) {
        if (is_string($_POST[$k] ?? null)) {
            $campi[$k] = $_POST[$k];
        }
    }
    try {
        $nuovo = Db::transazione(static function () use ($id, $campi, $corso): array {
            $nuovo = Scuola::salvaAllievo($id, $campi);
            return [$nuovo, $corso !== null ? Scuola::iscrivi($corso, 'allievo', $nuovo) : null];
        });
        if ($nuovo[1] !== null) {
            Auth::messaggio('successo', 'Allievo registrato e iscritto al corso: completa requisiti e quota.');
            header('Location: index.php?p=iscritto&id=' . rawurlencode($nuovo[1]));
        } else {
            Auth::messaggio('successo', 'Allievo salvato.');
            header('Location: index.php?p=allievo&id=' . rawurlencode($nuovo[0]));
        }
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$campo = static function (string $k, string $etichetta, string $classe, string $extra = '') use ($campi, $e): string {
    return '<div class="' . $classe . '"><label class="form-label" for="' . $k . '">' . $etichetta . '</label><input class="form-control" id="' . $k . '" name="' . $k . '" value="' . $e($campi[$k]) . '"' . $extra . '></div>';
};
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=allievi">Allievi</a><?php if ($corso !== null): ?> · per il <a href="index.php?p=corso&amp;id=<?= $e($corso['id_corso']) ?>"><?= $e($corso['titolo']) ?></a><?php endif; ?></nav>
<h1 class="h3 mb-3"><?= $a === null ? 'Nuovo allievo' : 'Modifica ' . $e($a['cognome'] . ' ' . $a['nome']) ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<form method="post" class="card card-body mb-4" style="max-width: 56rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <?= $campo('nome', 'Nome', 'col-md-5', ' required maxlength="100"') ?>
    <?= $campo('cognome', 'Cognome', 'col-md-5', ' required maxlength="100"') ?>
    <div class="col-md-2"><label class="form-label" for="sesso">Sesso</label><select class="form-select" id="sesso" name="sesso"><option value="">—</option>
      <?php foreach (['M', 'F'] as $s): ?><option<?= $campi['sesso'] === $s ? ' selected' : '' ?>><?= $s ?></option><?php endforeach; ?></select></div>
    <?= $campo('data_nascita', 'Data di nascita', 'col-6 col-md-3', ' type="date"') ?>
    <?= $campo('luogo_nascita', 'Luogo di nascita', 'col-6 col-md-4', ' maxlength="100"') ?>
    <?= $campo('codice_fiscale', 'Codice fiscale', 'col-md-5', ' maxlength="16" autocapitalize="characters"') ?>
    <?= $campo('email', 'Email', 'col-md-6', ' type="email" maxlength="255"') ?>
    <?= $campo('telefono', 'Telefono', 'col-md-6', ' maxlength="50"') ?>
    <?= $campo('indirizzo', 'Indirizzo', 'col-md-6', ' maxlength="255"') ?>
    <?= $campo('cap', 'CAP', 'col-4 col-md-2', ' maxlength="10"') ?>
    <?= $campo('comune', 'Comune', 'col-8 col-md-3', ' maxlength="100"') ?>
    <?= $campo('provincia', 'Prov.', 'col-4 col-md-1', ' maxlength="2"') ?>
    <?= $campo('genitore', 'Genitore o tutore <span class="text-body-secondary">(per i minori)</span>', 'col-md-7', ' maxlength="200"') ?>
    <?= $campo('genitore_telefono', 'Telefono del genitore', 'col-md-5', ' maxlength="50"') ?>
    <div class="col-12"><label class="form-label" for="note">Note <span class="text-body-secondary">(allergie, esperienze, contatto di emergenza…)</span></label><textarea class="form-control" id="note" name="note" rows="3"><?= $e($campi['note']) ?></textarea></div>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit"><?= $corso !== null ? 'Salva e iscrivi' : 'Salva' ?></button>
    <a class="btn btn-link" href="<?= $a !== null ? 'index.php?p=allievo&amp;id=' . $e($id) : ($corso !== null ? 'index.php?p=corso&amp;id=' . $e($corso['id_corso']) : 'index.php?p=allievi') ?>">Annulla</a></div>
</form>
