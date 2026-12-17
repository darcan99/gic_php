<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/allievo.php
 *  Descrizione ..: La scheda di un allievo esterno: dati, corsi seguiti con
 *                  esito, documenti (certificati, liberatorie, consensi).
 *                  L'admin lo trasforma in socio (R-SCU-8) o lo elimina.
 *  Versione .....: 0.20.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$a = Scuola::allievo($id);
if ($a === null) {
    throw new AuthEccezione('Allievo non trovato, o non è in un tuo corso.');
}
$admin = Permessi::isAdmin();
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        switch ($_POST['azione'] ?? '') {
            case 'socio':
                $socio = Scuola::trasformaInSocio($id);
                Auth::messaggio('successo', 'L\'allievo ora è socio: completa la scheda e il tesseramento.');
                header('Location: index.php?p=socio&id=' . $socio);
                exit;
            case 'elimina':
                Scuola::eliminaAllievo($id);
                Auth::messaggio('successo', 'Allievo eliminato.');
                header('Location: index.php?p=allievi');
                exit;
        }
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}
$corsi = Db::righe('SELECT i.id_iscritto, i.esito, i.ritirato_il, c.id_corso, c.titolo, c.anno, c.id_direttore FROM corsi_iscritti i JOIN corsi c ON c.id_corso = i.id_corso
                     WHERE i.id_allievo = ? OR (i.id_socio IS NOT NULL AND i.id_socio = ?) ORDER BY c.data_inizio DESC', [$id, $a['id_socio'] ?? 0]);
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$puoModificare = Scuola::puoModificareAllievo($id);
$dati = [
    'Nato/a' => trim(Csv::data($a['data_nascita']) . ($a['luogo_nascita'] !== null ? ' a ' . $a['luogo_nascita'] : '')),
    'Codice fiscale' => $a['codice_fiscale'], 'Email' => $a['email'], 'Telefono' => $a['telefono'],
    'Indirizzo' => trim(implode(' ', array_filter([$a['indirizzo'], $a['cap'], $a['comune'], $a['provincia'] !== null ? '(' . $a['provincia'] . ')' : null]))),
    'Genitore' => trim(($a['genitore'] ?? '') . ($a['genitore_telefono'] !== null ? ' · ' . $a['genitore_telefono'] : '')),
    'Note' => $a['note'],
];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=allievi">Allievi</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <h1 class="h3 mb-0"><?= $e($a['cognome'] . ' ' . $a['nome']) ?>
    <?php if ($a['id_socio'] !== null): ?><a class="badge text-bg-success fs-6 text-decoration-none" href="index.php?p=socio&amp;id=<?= (int) $a['id_socio'] ?>" data-gic="diventato-socio">socio <?= $e($a['codice_socio']) ?></a><?php endif; ?></h1>
  <div class="d-flex gap-2">
    <?php if ($puoModificare): ?><a class="btn btn-outline-primary" href="index.php?p=allievo-modulo&amp;id=<?= $e($id) ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a><?php endif; ?>
    <?php if ($admin && $a['id_socio'] === null): ?>
    <form method="post"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="socio">
      <button class="btn btn-outline-success" type="submit" data-gic="trasforma"><i class="bi bi-person-check" aria-hidden="true"></i> Fai socio</button></form>
    <?php endif; ?>
  </div>
</div>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>

<div class="row g-4">
  <div class="col-lg-7">
    <dl class="row small mb-4">
      <?php foreach ($dati as $k => $v): if ($v === null || $v === '') { continue; } ?>
      <dt class="col-sm-4"><?= $e($k) ?></dt><dd class="col-sm-8"><?= nl2br($e($v)) ?></dd>
      <?php endforeach; ?>
    </dl>
    <h2 class="h5">Corsi</h2>
    <?php if ($corsi === []): ?><p class="small text-body-secondary">Non ancora iscritto a un corso.</p><?php else: ?>
    <ul class="list-group mb-4" data-gic="corsi-allievo">
      <?php foreach ($corsi as $c): ?>
      <li class="list-group-item d-flex justify-content-between"><a href="index.php?p=iscritto&amp;id=<?= $e($c['id_iscritto']) ?>"><?= $e($c['titolo'] . ' ' . $c['anno']) ?></a>
        <span class="small"><?= $c['esito'] !== null ? $e(Scuola::ESITI[$c['esito']]) : 'in corso' ?></span></li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div>
  <div class="col-lg-5">
    <?php $dcTipo = 'allievo'; $dcId = $id; $dcPuoCaricare = $puoModificare; require GIC_ROOT . '/app/view/documenti-collegati.php'; ?>
  </div>
</div>

<?php if ($admin && $corsi === []): ?>
<details class="mb-4"><summary class="btn btn-outline-danger btn-sm">Elimina allievo</summary>
  <form method="post" class="card card-body mt-2" style="max-width: 24rem"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="elimina">
    <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button></form></details>
<?php endif; ?>
