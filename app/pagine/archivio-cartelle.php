<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/archivio-cartelle.php
 *  Descrizione ..: Le cartelle dell'archivio (solo admin, R-ARCH-1): nome,
 *                  ordine e se i documenti nuovi nascono riservati. Il
 *                  codice è il nome della cartella sul server e non cambia.
 *  Versione .....: 0.19.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.19.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = static fn(string $c): string => is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
    try {
        if ($t('azione') === 'elimina') {
            Archivio::eliminaCartella((int) $t('id_cartella'));
            Auth::messaggio('successo', 'Cartella eliminata.');
        } else {
            Archivio::salvaCartella(ctype_digit($t('id_cartella')) ? (int) $t('id_cartella') : null, $t('codice'), $t('nome'),
                $t('riservata') === '1', ctype_digit($t('posizione')) ? (int) $t('posizione') : 0);
            Auth::messaggio('successo', 'Cartella salvata.');
        }
        header('Location: index.php?p=archivio-cartelle');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$cartelle = Archivio::cartelle();
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=archivio">Archivio</a></nav>
<h1 class="h3 mb-1">Cartelle dell'archivio</h1>
<p class="small text-body-secondary">Sul server ogni cartella è <code>dati/archivio/&lt;codice&gt;/&lt;anno&gt;/</code>. Il nome si cambia quando vuoi; il codice no, così i file restano dove sono.</p>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<div class="table-responsive" style="max-width: 56rem">
<table class="table align-middle">
  <thead><tr><th>Ordine</th><th>Nome</th><th>Codice</th><th>Riservata</th><th class="text-center">Documenti</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($cartelle as $c): $f = 'c' . (int) $c['id_cartella']; ?>
    <tr data-cartella="<?= $e($c['codice']) ?>">
      <td colspan="4">
        <form method="post" class="row g-2 align-items-center" id="<?= $f ?>">
          <?= Auth::campoToken() ?><input type="hidden" name="id_cartella" value="<?= (int) $c['id_cartella'] ?>">
          <div class="col-2"><input class="form-control form-control-sm" name="posizione" inputmode="numeric" value="<?= (int) $c['posizione'] ?>" aria-label="Ordine"></div>
          <div class="col-5"><input class="form-control form-control-sm" name="nome" maxlength="80" required value="<?= $e($c['nome']) ?>" aria-label="Nome"></div>
          <div class="col-3 font-monospace small"><?= $e($c['codice']) ?></div>
          <div class="col-2"><input class="form-check-input" type="checkbox" name="riservata" value="1"<?= $c['riservata'] ? ' checked' : '' ?> aria-label="Riservata"></div>
        </form>
      </td>
      <td class="text-center"><?= (int) $c['n_documenti'] ?></td>
      <td class="text-end text-nowrap">
        <button class="btn btn-sm btn-outline-primary" type="submit" form="<?= $f ?>">Salva</button>
        <?php if ((int) $c['n_documenti'] === 0): ?>
        <form method="post" class="d-inline"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="elimina"><input type="hidden" name="id_cartella" value="<?= (int) $c['id_cartella'] ?>">
          <button class="btn btn-sm btn-link text-danger" type="submit" title="Elimina"><i class="bi bi-trash" aria-hidden="true"></i><span class="visually-hidden">Elimina</span></button></form>
        <?php endif; ?>
      </td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div>
<p class="small text-body-secondary">«Riservata»: i documenti caricati nella cartella nascono visibili solo agli admin (si può cambiare documento per documento).</p>

<h2 class="h5 mt-4">Nuova cartella</h2>
<form method="post" class="row g-2 align-items-end" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <div class="col-md-5"><label class="form-label small" for="nome">Nome</label><input class="form-control" id="nome" name="nome" maxlength="80" required placeholder="Es. Scuola di speleologia"></div>
  <div class="col-md-4"><label class="form-label small" for="codice">Codice</label><input class="form-control font-monospace" id="codice" name="codice" maxlength="30" placeholder="dal nome"></div>
  <div class="col-md-2 form-check ms-2 mb-2"><input class="form-check-input" type="checkbox" id="riservata" name="riservata" value="1"><label class="form-check-label small" for="riservata">Riservata</label></div>
  <div class="col-12"><button class="btn btn-primary" type="submit">Aggiungi</button></div>
</form>
