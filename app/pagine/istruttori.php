<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/istruttori.php
 *  Descrizione ..: Il registro delle qualifiche degli istruttori: titolo,
 *                  ente, data e scadenza, con l'avviso per quelle scadute
 *                  o in scadenza entro 90 giorni (R-SCU-10). Lo leggono
 *                  tutti i soci; lo aggiorna l'admin.
 *  Versione .....: 0.39.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.39.0 2026-12-28  D.Candela  Pulsante «Stampa».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$admin = Permessi::isAdmin();
$chiavi = ['id_socio', 'id_ente', 'titolo', 'conseguita', 'scadenza', 'note'];
$modifica = $admin && is_string($_GET['modifica'] ?? null) ? $_GET['modifica'] : null;
$campi = array_fill_keys($chiavi, '');
if ($modifica !== null) {
    $q = Db::riga('SELECT * FROM scuola_qualifiche WHERE id_qualifica = ?', [$modifica]);
    if ($q === null) {
        $modifica = null;
    } else {
        foreach ($chiavi as $k) {
            $campi[$k] = (string) ($q[$k] ?? '');
        }
    }
}
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Permessi::esigiAdmin();
    try {
        if (($_POST['azione'] ?? '') === 'elimina' && is_string($_POST['id'] ?? null)) {
            Scuola::eliminaQualifica($_POST['id']);
            Auth::messaggio('successo', 'Qualifica eliminata.');
        } else {
            foreach ($chiavi as $k) {
                if (is_string($_POST[$k] ?? null)) {
                    $campi[$k] = $_POST[$k];
                }
            }
            Scuola::salvaQualifica($modifica, $campi);
            Auth::messaggio('successo', 'Qualifica salvata.');
        }
        header('Location: index.php?p=istruttori');
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$qualifiche = Scuola::qualifiche();
$perSocio = [];
foreach ($qualifiche as $q) {
    $perSocio[(int) $q['id_socio']][] = $q;
}
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$segno = ['scaduta' => '<span class="badge text-bg-danger" data-gic="scaduta">scaduta</span>', 'in-scadenza' => '<span class="badge text-bg-warning" data-gic="in-scadenza">in scadenza</span>', 'valida' => ''];
$daRinnovare = count(array_filter($qualifiche, static fn($q) => $q['stato'] !== 'valida' && $q['attivo']));
?>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0">Istruttori e qualifiche</h1>
  <?= Stampa::pulsante('elenco-stampa', ['cosa' => 'istruttori']) ?>
</div>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($daRinnovare > 0): ?><div class="alert alert-warning" data-gic="avviso-qualifiche"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> <?= $daRinnovare ?> qualifiche di soci attivi sono scadute o scadono entro <?= Scuola::GIORNI_AVVISO_QUALIFICA ?> giorni.</div><?php endif; ?>

<?php if ($perSocio === []): ?>
<div class="alert alert-light border" data-gic="nessuna-qualifica">Nessuna qualifica registrata.</div>
<?php else: ?>
<div class="table-responsive"><table class="table align-middle">
  <thead><tr><th>Socio</th><th>Qualifica</th><th>Ente</th><th>Conseguita</th><th>Scadenza</th><?php if ($admin): ?><th></th><?php endif; ?></tr></thead>
  <tbody>
  <?php foreach ($perSocio as $righe): foreach ($righe as $n => $q): ?>
    <tr data-qualifica="<?= $e($q['id_qualifica']) ?>"<?= !$q['attivo'] ? ' class="text-body-secondary"' : '' ?>>
      <?php if ($n === 0): ?><td rowspan="<?= count($righe) ?>"><?= $admin ? '<a href="index.php?p=socio&amp;id=' . (int) $q['id_socio'] . '">' . $e($q['label_socio']) . '</a>' : $e($q['label_socio']) ?></td><?php endif; ?>
      <td><?= $e($q['titolo']) ?><?= $q['note'] !== null ? '<div class="small text-body-secondary">' . $e($q['note']) . '</div>' : '' ?></td>
      <td class="small"><?= $e($q['ente']) ?></td>
      <td class="small"><?= $e(Csv::data($q['conseguita'])) ?></td>
      <td class="small"><?= $e(Csv::data($q['scadenza'])) ?> <?= $segno[$q['stato']] ?></td>
      <?php if ($admin): ?><td class="text-end text-nowrap"><a class="btn btn-sm btn-link" href="index.php?p=istruttori&amp;modifica=<?= $e($q['id_qualifica']) ?>">Modifica</a>
        <form method="post" class="d-inline"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="elimina"><input type="hidden" name="id" value="<?= $e($q['id_qualifica']) ?>">
          <button class="btn btn-sm btn-link text-danger" type="submit">Elimina</button></form></td><?php endif; ?>
    </tr>
  <?php endforeach; endforeach; ?>
  </tbody></table></div>
<?php endif; ?>

<?php if ($admin): ?>
<form method="post" action="index.php?p=istruttori<?= $modifica !== null ? '&amp;modifica=' . $e($modifica) : '' ?>" class="card card-body mb-4" style="max-width: 56rem" id="qualifica">
  <?= Auth::campoToken() ?>
  <h2 class="h5"><?= $modifica !== null ? 'Modifica qualifica' : 'Nuova qualifica' ?></h2>
  <div class="row g-3">
    <div class="col-md-5"><label class="form-label" for="q-socio">Socio</label><select class="form-select" id="q-socio" name="id_socio" required><option value="">—</option>
      <?php foreach (Scuola::soci() as $s): ?><option value="<?= (int) $s['id_socio'] ?>"<?= (string) $s['id_socio'] === $campi['id_socio'] ? ' selected' : '' ?>><?= $e($s['label_socio']) ?></option><?php endforeach; ?></select></div>
    <div class="col-md-5"><label class="form-label" for="q-titolo">Qualifica</label><input class="form-control" id="q-titolo" name="titolo" required maxlength="100" list="titoli" value="<?= $e($campi['titolo']) ?>">
      <datalist id="titoli"><?php foreach (['IS — Istruttore di speleologia', 'INS — Istruttore nazionale di speleologia', 'AI — Aiuto istruttore', 'IT — Istruttore di tecnica', 'Istruttore di torrentismo', 'Operatore di soccorso speleologico'] as $t): ?><option value="<?= $e($t) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-md-2"><label class="form-label" for="q-ente">Ente</label><select class="form-select" id="q-ente" name="id_ente"><option value="">—</option>
      <?php foreach (Tesseramenti::enti() as $x): ?><option value="<?= (int) $x['id_ente'] ?>"<?= (string) $x['id_ente'] === $campi['id_ente'] ? ' selected' : '' ?>><?= $e($x['sigla']) ?></option><?php endforeach; ?></select></div>
    <div class="col-6 col-md-3"><label class="form-label" for="q-da">Conseguita il</label><input class="form-control" type="date" id="q-da" name="conseguita" value="<?= $e($campi['conseguita']) ?>"></div>
    <div class="col-6 col-md-3"><label class="form-label" for="q-a">Scade il</label><input class="form-control" type="date" id="q-a" name="scadenza" value="<?= $e($campi['scadenza']) ?>"></div>
    <div class="col-md-6"><label class="form-label" for="q-note">Note</label><input class="form-control" id="q-note" name="note" maxlength="255" value="<?= $e($campi['note']) ?>"></div>
  </div>
  <div class="d-flex gap-2 mt-3"><button class="btn btn-primary" type="submit">Salva</button><?php if ($modifica !== null): ?><a class="btn btn-link" href="index.php?p=istruttori">Annulla</a><?php endif; ?></div>
</form>
<?php endif; ?>
