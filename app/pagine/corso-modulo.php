<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/corso-modulo.php
 *  Descrizione ..: Crea (admin) o modifica (admin o direttore) un corso;
 *                  elimina un corso senza iscritti (admin). R-SCU-3.
 *  Versione .....: 0.20.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$admin = Permessi::isAdmin();
$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$corso = $id !== null ? Scuola::corso($id) : null;
if ($id !== null && $corso === null) {
    throw new AuthEccezione('Corso non trovato.');
}
$corso !== null ? Scuola::esigiGestione($corso) : Permessi::esigiAdmin();
$chiavi = ['titolo', 'livello', 'id_ente', 'data_inizio', 'data_fine', 'luogo', 'id_direttore', 'quota', 'posti', 'presenze_minime', 'stato', 'descrizione'];
$campi = [];
foreach ($chiavi as $k) {
    $campi[$k] = $corso !== null ? (string) ($corso[$k] ?? '') : '';
}
if ($corso === null) {
    $campi['presenze_minime'] = '75';
    $campi['stato'] = 'preparazione';
}
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($chiavi as $k) {
        if (is_string($_POST[$k] ?? null)) {
            $campi[$k] = $_POST[$k];
        }
    }
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && $id !== null) {
            Scuola::eliminaCorso($id);
            Auth::messaggio('successo', 'Corso eliminato.');
            header('Location: index.php?p=corsi');
            exit;
        }
        $nuovo = Scuola::salvaCorso($id, $campi);
        Auth::messaggio('successo', $id === null ? 'Corso creato. Ora aggiungi istruttori, lezioni e iscritti.' : 'Corso salvato.');
        header('Location: index.php?p=corso&id=' . rawurlencode($nuovo));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=corsi">Corsi</a><?php if ($corso !== null): ?> › <a href="index.php?p=corso&amp;id=<?= $e($id) ?>"><?= $e($corso['titolo']) ?></a><?php endif; ?></nav>
<h1 class="h3 mb-3"><?= $corso === null ? 'Nuovo corso' : 'Modifica corso' ?></h1>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<form method="post" class="card card-body mb-4" style="max-width: 56rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <div class="col-md-8"><label class="form-label" for="titolo">Titolo</label>
      <input class="form-control" id="titolo" name="titolo" required maxlength="150" value="<?= $e($campi['titolo']) ?>" placeholder="Es. 32° Corso di introduzione alla speleologia"></div>
    <div class="col-md-4"><label class="form-label" for="stato">Stato</label>
      <select class="form-select" id="stato" name="stato"><?php foreach (Scuola::STATI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $campi['stato'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
    <div class="col-md-6"><label class="form-label" for="livello">Livello</label>
      <input class="form-control" id="livello" name="livello" list="livelli" maxlength="80" value="<?= $e($campi['livello']) ?>">
      <datalist id="livelli"><?php foreach (Scuola::LIVELLI as $l): ?><option value="<?= $e($l) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-md-3"><label class="form-label" for="ente">Sotto l'egida di</label>
      <select class="form-select" id="ente" name="id_ente"><option value="">—</option>
        <?php foreach (Tesseramenti::enti() as $x): ?><option value="<?= (int) $x['id_ente'] ?>"<?= (string) $x['id_ente'] === $campi['id_ente'] ? ' selected' : '' ?>><?= $e($x['sigla']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-3"><label class="form-label" for="direttore">Direttore</label>
      <?php if ($admin): ?>
      <select class="form-select" id="direttore" name="id_direttore"><option value="">—</option>
        <?php foreach (Scuola::soci() as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= (string) $s['id_socio'] === $campi['id_direttore'] ? ' selected' : '' ?>><?= $e($s['label_socio']) ?></option><?php endforeach; ?></select>
      <?php else: ?><p class="form-control-plaintext"><?= $e($corso['direttore'] ?? '—') ?></p><?php endif; ?></div>
    <div class="col-6 col-md-3"><label class="form-label" for="inizio">Inizio</label><input class="form-control" type="date" id="inizio" name="data_inizio" required value="<?= $e($campi['data_inizio']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="fine">Fine</label><input class="form-control" type="date" id="fine" name="data_fine" value="<?= $e($campi['data_fine']) ?>"></div>
    <div class="col-md-6"><label class="form-label" for="luogo">Sede delle lezioni</label><input class="form-control" id="luogo" name="luogo" maxlength="255" value="<?= $e($campi['luogo']) ?>"></div>
    <div class="col-4 col-md-3"><label class="form-label" for="quota">Quota (€)</label><input class="form-control" id="quota" name="quota" inputmode="decimal" value="<?= $e($campi['quota']) ?>"></div>
    <div class="col-4 col-md-3"><label class="form-label" for="posti">Posti</label><input class="form-control" id="posti" name="posti" inputmode="numeric" value="<?= $e($campi['posti']) ?>" placeholder="nessun limite"></div>
    <div class="col-4 col-md-3"><label class="form-label" for="minime">Frequenza minima %</label><input class="form-control" id="minime" name="presenze_minime" inputmode="numeric" value="<?= $e($campi['presenze_minime']) ?>"></div>
    <div class="col-12"><label class="form-label" for="descrizione">Programma e note</label><textarea class="form-control" id="descrizione" name="descrizione" rows="4"><?= $e($campi['descrizione']) ?></textarea></div>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $corso !== null ? 'index.php?p=corso&amp;id=' . $e($id) : 'index.php?p=corsi' ?>">Annulla</a></div>
</form>

<?php if ($corso !== null && $admin): ?>
<details class="mb-4">
  <summary class="btn btn-outline-danger btn-sm">Elimina corso</summary>
  <form method="post" class="card card-body mt-2" style="max-width: 28rem"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="elimina">
    <p class="small mb-2">Si elimina solo un corso senza iscritti né documenti; altrimenti segnalo «Annullato».</p>
    <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button></form>
</details>
<?php endif; ?>
