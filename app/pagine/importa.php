<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/importa.php
 *  Descrizione ..: Importazione di una copia di sicurezza (dell'originale su
 *                  Supabase o di GIC-PHP), solo admin, in tre passi:
 *                  1. si carica il file, che viene controllato e messo in
 *                     attesa in dati/importazioni/;
 *                  2. si vede l'anteprima: righe nel file e righe attuali per
 *                     tabella, colonne ignorate, avvisi;
 *                  3. si conferma con una casella esplicita; prima di
 *                     sostituire si crea una copia di sicurezza dei dati
 *                     attuali, scaricabile da Configurazione.
 *  Versione .....: 0.7.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.7.0  2026-12-16  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

Permessi::esigiAdmin();
$nome = is_string($_GET['file'] ?? null) ? $_GET['file'] : '';
$errore = '';
$esito = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    try {
        if ($azione === 'carica') {
            $file = $_FILES['copia'] ?? null;
            if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
                throw new RegolaEccezione(match ($file['error'] ?? UPLOAD_ERR_NO_FILE) {
                    UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'Il file supera il limite di caricamento del server (upload_max_filesize di PHP).',
                    UPLOAD_ERR_NO_FILE => 'Scegli il file della copia di sicurezza.',
                    default => 'Caricamento del file non riuscito: riprova.',
                });
            }
            $nome = Importazione::accogli((string) $file['tmp_name'], (int) $file['size']);
            header('Location: index.php?p=importa&file=' . rawurlencode($nome));
            exit;
        }
        if ($azione === 'scarta') {
            Importazione::scarta($nome);
            Auth::messaggio('info', 'Importazione annullata: i dati non sono cambiati.');
            header('Location: index.php?p=importa');
            exit;
        }
        if ($azione === 'importa') {
            if (($_POST['capito'] ?? '') !== '1') {
                throw new RegolaEccezione('Spunta la casella per confermare che i dati attuali verranno sostituiti.');
            }
            $esito = Importazione::importa(Importazione::inAttesa($nome));
            Importazione::scarta($nome);
            $nome = '';
        } elseif ($azione !== '') {
            throw new RegolaEccezione('Azione non riconosciuta.');
        }
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$anteprima = null;
if ($nome !== '' && $esito === null) {
    try {
        $anteprima = Importazione::anteprima(Importazione::inAttesa($nome));
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
        $nome = '';
    }
}
$e = [Viste::class, 'esc'];
$limite = ini_get('upload_max_filesize');
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=configurazione#backup">Configurazione</a></nav>
<h1 class="h3 mb-3">Importa una copia di sicurezza</h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<?php if ($esito !== null): ?>
<div class="alert alert-success" data-gic="esito">
  <p class="mb-2"><strong>Importazione completata.</strong> I dati di prima sono nella copia di sicurezza n. <?= (int) $esito['backup'] ?>,
    scaricabile da <a class="alert-link" href="index.php?p=configurazione#backup">Configurazione</a>.</p>
  <ul class="mb-0 small">
    <?php foreach ($esito['righe'] as $t => $n): if ($n > 0): ?><li><?= $e($t) ?>: <?= $n ?></li><?php endif; endforeach; ?>
  </ul>
</div>
<?php if ($esito['avvisi'] !== []): ?>
<div class="alert alert-warning" data-gic="avvisi"><p class="mb-1">Da controllare:</p>
  <ul class="mb-0 small"><?php foreach ($esito['avvisi'] as $a): ?><li><?= $e($a) ?></li><?php endforeach; ?></ul></div>
<?php endif; ?>
<p>Le utenze non sono cambiate. Se nel file c'erano soci nuovi, collega gli account dalla pagina <a href="index.php?p=utenze">Utenze</a>.</p>

<?php elseif ($anteprima !== null): ?>
<div class="card card-body mb-3" data-gic="anteprima">
  <p class="mb-2">File di <strong><?= $e($anteprima['origine']) ?></strong>, versione <?= $e($anteprima['versione']) ?>, creato il <?= $e($anteprima['creato']) ?>.</p>
  <div class="table-responsive"><table class="table table-sm mb-2" style="max-width: 36rem">
    <thead><tr><th>Tabella</th><th class="text-end">Righe nel file</th><th class="text-end">Righe attuali (verranno sostituite)</th></tr></thead>
    <tbody>
    <?php foreach ($anteprima['tabelle'] as $r): ?>
      <tr data-tabella="<?= $e($r['tabella']) ?>"><td><?= $e($r['tabella']) ?></td><td class="text-end"><?= $r['nel_file'] ?></td><td class="text-end"><?= $r['attuali'] ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php if ($anteprima['ignorate'] !== []): ?>
  <details class="small mb-2"><summary>Colonne del file che GIC-PHP non usa e lascia fuori</summary>
    <ul class="mb-0"><?php foreach ($anteprima['ignorate'] as $t => $c): ?><li><?= $e($t) ?>: <?= $e(implode(', ', $c)) ?></li><?php endforeach; ?></ul></details>
  <?php endif; ?>
  <?php foreach ($anteprima['avvisi'] as $a): ?><div class="alert alert-warning small py-2"><?= $e($a) ?></div><?php endforeach; ?>
  <p class="small text-body-secondary">Si copiano anche nome del gruppo, colori, visibilità dei soci e livelli dei permessi. Non cambiano le utenze né i loghi.</p>
  <form method="post" action="index.php?p=importa&amp;file=<?= $e(rawurlencode($nome)) ?>" class="border border-danger rounded p-3">
    <?= Auth::campoToken() ?>
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="capito" value="1" id="capito" required>
      <label class="form-check-label" for="capito">Ho capito: <strong>i dati attuali verranno sostituiti</strong> da quelli del file. Prima si crea una copia di sicurezza di quelli attuali.</label></div>
    <div class="d-flex gap-2">
      <button class="btn btn-danger" type="submit" name="azione" value="importa">Importa e sostituisci</button>
      <button class="btn btn-link" type="submit" name="azione" value="scarta" formnovalidate>Annulla</button>
    </div>
  </form>
</div>

<?php else: ?>
<div class="card card-body" style="max-width: 40rem">
  <p>Carica il file <code>backup_….json</code> scaricato da <em>Configurazione → Copie di sicurezza</em>, di GIC-PHP oppure di Gestionale Speleo su Supabase.
    Prima di cambiare qualcosa vedrai cosa contiene.</p>
  <form method="post" action="index.php?p=importa" enctype="multipart/form-data">
    <?= Auth::campoToken() ?>
    <label class="form-label" for="copia">File della copia di sicurezza</label>
    <input class="form-control mb-1" type="file" id="copia" name="copia" accept=".json,application/json" required>
    <div class="form-text mb-3">Limite del server per i file caricati: <?= $e($limite) ?>.</div>
    <button class="btn btn-primary" type="submit" name="azione" value="carica">Carica e controlla</button>
  </form>
</div>
<?php endif; ?>
