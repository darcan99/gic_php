<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/corso.php
 *  Descrizione ..: La scheda del corso: dati, istruttori, calendario delle
 *                  lezioni e uscite, iscritti con requisiti, frequenza,
 *                  quota ed esito, documenti. Gli iscritti li vedono solo
 *                  admin, direttore e istruttori (R-SCU-1); il socio
 *                  iscritto vede la propria iscrizione.
 *  Versione .....: 0.34.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.20.0 2026-12-17  D.Candela  Prima stesura.
 *  0.24.0 2026-12-23  D.Candela  Il tesoriere vede gli iscritti con le quote (R-TES-5).
 *  0.32.0 2026-12-23  D.Candela  Pulsante «Esiti di fine corso».
 *  0.34.0 2026-12-23  D.Candela  Per palestre e uscite, collegamento «Crea l'attività».
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$corso = Scuola::corso($id);
if ($corso === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Corso non trovato. <a href="index.php?p=corsi" class="alert-link">Torna ai corsi</a></div>';
    return;
}
$qui = 'index.php?p=corso&id=' . rawurlencode($id);
$errore = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $t = static fn(string $c): string => is_string($_POST[$c] ?? null) ? trim($_POST[$c]) : '';
    try {
        switch ($t('azione')) {
            case 'istruttore':
                Scuola::aggiungiIstruttore($corso, (int) $t('id_socio'), $t('ruolo'));
                Auth::messaggio('successo', 'Istruttore aggiunto.');
                break;
            case 'togli-istruttore':
                Scuola::togliIstruttore($corso, (int) $t('id_socio'));
                Auth::messaggio('successo', 'Istruttore tolto dal corso.');
                break;
            case 'iscrivi':
                $tipo = $t('tipo') === 'socio' ? 'socio' : 'allievo';
                $nuovo = Scuola::iscrivi($corso, $tipo, $tipo === 'socio' ? $t('id_socio') : $t('id_allievo'));
                Auth::messaggio('successo', 'Iscrizione registrata: completa requisiti e quota.');
                header('Location: index.php?p=iscritto&id=' . rawurlencode($nuovo));
                exit;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: ' . $qui);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$gestisce = Scuola::puoGestire($corso);
$segue = Scuola::puoSeguire($corso);
$istruttori = Scuola::istruttori($id);
$lezioni = Scuola::lezioni($id);
$iscritti = Scuola::iscritti($corso);
$mia = $segue ? null : Scuola::miaIscrizione($id);
$attivi = array_filter($iscritti, static fn($i) => $i['ritirato_il'] === null);
$idonei = array_filter($iscritti, static fn($i) => $i['esito'] === 'idoneo');
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
$colore = ['preparazione' => 'text-bg-light border', 'iscrizioni' => 'text-bg-success', 'in-corso' => 'text-bg-primary', 'concluso' => 'text-bg-secondary', 'annullato' => 'text-bg-danger'];
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=corsi">Corsi</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1"><?= $e($corso['titolo']) ?> <span class="badge fs-6 <?= $colore[$corso['stato']] ?>" data-gic="stato"><?= $e(Scuola::STATI[$corso['stato']]) ?></span></h1>
    <p class="text-body-secondary mb-0"><?= $e(implode(' · ', array_filter([$corso['livello'], $corso['ente'] !== null ? 'con ' . $corso['ente'] : null,
        'dal ' . Csv::data($corso['data_inizio']) . ($corso['data_fine'] !== null ? ' al ' . Csv::data($corso['data_fine']) : ''), $corso['luogo']]))) ?></p>
    <p class="small mb-0">Direttore: <strong data-gic="direttore"><?= $e($corso['direttore'] ?? 'da nominare') ?></strong>
      <?= $corso['quota'] !== null ? ' · quota € ' . Contabilita::euro($corso['quota']) : '' ?>
      · iscritti <?= count($attivi) ?><?= $corso['posti'] !== null ? ' su ' . (int) $corso['posti'] . ' posti' : '' ?>
      · frequenza minima <?= (int) $corso['presenze_minime'] ?>%</p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <?php if ($segue): ?><a class="btn btn-outline-secondary btn-sm" href="index.php?p=corso-registro&amp;id=<?= $e($id) ?>" target="_blank"><i class="bi bi-printer" aria-hidden="true"></i> Registro presenze</a><?php endif; ?>
    <?php if ($gestisce && $attivi !== []): ?><a class="btn btn-<?= $corso['data_fine'] !== null && $corso['data_fine'] < date('Y-m-d') && array_filter($attivi, static fn($i) => $i['esito'] === null) !== [] ? '' : 'outline-' ?>primary btn-sm" href="index.php?p=corso-esiti&amp;id=<?= $e(rawurlencode($id)) ?>" data-gic="esiti"><i class="bi bi-list-check" aria-hidden="true"></i> Esiti di fine corso</a><?php endif; ?>
    <?php if ($gestisce && $idonei !== []): ?><a class="btn btn-outline-secondary btn-sm" href="index.php?p=attestato&amp;corso=<?= $e($id) ?>" target="_blank" data-gic="attestati"><i class="bi bi-award" aria-hidden="true"></i> Attestati (<?= count($idonei) ?>)</a><?php endif; ?>
    <?php if ($gestisce): ?><a class="btn btn-outline-primary btn-sm" href="index.php?p=corso-modulo&amp;id=<?= $e($id) ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a><?php endif; ?>
  </div>
</div>
<?php if ($errore !== ''): ?><div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div><?php endif; ?>
<?php if ($corso['descrizione'] !== null): ?><div class="mb-3 small"><?= nl2br($e($corso['descrizione'])) ?></div><?php endif; ?>

<?php if ($mia !== null): ?>
<div class="alert alert-info" data-gic="mia-iscrizione">Sei iscritto a questo corso. Presenze <?= (int) $mia['presenze'] ?> su <?= (int) $mia['svolte'] ?> lezioni svolte<?= $mia['esito'] !== null ? ' · esito: <strong>' . $e(Scuola::ESITI[$mia['esito']]) . '</strong>' : '' ?>.
  <?php if ($mia['mancanti'] !== []): ?><br>Da consegnare: <?= $e(implode(', ', $mia['mancanti'])) ?>.<?php endif; ?></div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-8">
    <section class="mb-4" data-gic="calendario">
      <div class="d-flex justify-content-between align-items-center"><h2 class="h5">Calendario</h2>
        <?php if ($gestisce): ?><a class="btn btn-sm btn-outline-primary" href="index.php?p=lezione&amp;corso=<?= $e($id) ?>"><i class="bi bi-plus-lg" aria-hidden="true"></i> Lezione o uscita</a><?php endif; ?></div>
      <?php if ($lezioni === []): ?><p class="small text-body-secondary">Nessuna lezione in calendario.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm align-middle">
        <thead><tr><th>Data</th><th>Tipo</th><th>Argomento o meta</th><th>Istruttori</th><?php if ($segue): ?><th class="text-center">Presenti</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($lezioni as $l): ?>
          <tr data-lezione="<?= $e($l['id_lezione']) ?>">
            <td class="text-nowrap small"><?= $e(Csv::data($l['data'])) ?><?= $l['ora'] !== null ? ' ' . substr((string) $l['ora'], 0, 5) : '' ?></td>
            <td class="small"><?= $e(Scuola::TIPI_LEZIONE[$l['tipo']]) ?></td>
            <td><?= $segue ? '<a href="index.php?p=lezione&amp;id=' . $e($l['id_lezione']) . '">' . $e($l['titolo']) . '</a>' : $e($l['titolo']) ?>
              <?php if ($l['luogo'] !== null || $l['id_attivita'] !== null): ?><div class="small text-body-secondary"><?= $e($l['luogo']) ?><?= $l['id_attivita'] !== null ? ' · <a href="index.php?p=attivita-scheda&amp;id=' . $e($l['id_attivita']) . '">attività</a>' : '' ?></div><?php endif; ?></td>
            <td class="small"><?= $e($l['istruttori']) ?><?php if ($gestisce && $l['id_attivita'] === null && in_array($l['tipo'], ['palestra', 'grotta'], true)): ?><div><a href="index.php?p=attivita-modulo&amp;lezione=<?= $e(rawurlencode($l['id_lezione'])) ?>">Crea l'attività</a></div><?php endif; ?></td>
            <?php if ($segue): ?><td class="text-center"><?= $l['presenze_segnate'] ? (int) $l['presenti'] . '/' . count($iscritti) : '<span class="text-body-secondary">—</span>' ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </section>

    <?php if ($segue || Permessi::isContabile()): ?>
    <section class="mb-4" data-gic="iscritti">
      <h2 class="h5">Iscritti <span class="badge text-bg-light border"><?= count($attivi) ?></span></h2>
      <?php if ($iscritti === []): ?><p class="small text-body-secondary">Nessun iscritto.</p><?php else: ?>
      <div class="table-responsive"><table class="table table-sm table-hover align-middle">
        <thead><tr><th>Nome</th><?php if ($segue): ?><th>Requisiti</th><th class="text-center">Frequenza</th><?php endif; ?><th class="text-end">Quota</th><?php if ($segue): ?><th>Esito</th><?php endif; ?></tr></thead>
        <tbody>
        <?php foreach ($iscritti as $i): ?>
          <tr data-iscritto="<?= $e($i['id_iscritto']) ?>"<?= $i['ritirato_il'] !== null ? ' class="text-body-secondary"' : '' ?>>
            <td><a href="index.php?p=iscritto&amp;id=<?= $e($i['id_iscritto']) ?>"><?= $e($i['nome']) ?></a>
              <?= $i['id_socio'] !== null ? ' <span class="badge text-bg-light border">socio</span>' : '' ?><?= $i['minore'] ? ' <span class="badge text-bg-warning">minore</span>' : '' ?><?= $i['ritirato_il'] !== null ? ' <span class="badge text-bg-secondary">ritirato</span>' : '' ?></td>
            <?php if ($segue): ?><td class="small"><?= $i['mancanti'] === [] ? '<span class="text-success" data-gic="requisiti-ok"><i class="bi bi-check-circle" aria-hidden="true"></i> completi</span>'
                : '<span class="text-danger" data-gic="requisiti-mancanti" title="' . $e(implode(', ', $i['mancanti'])) . '"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i> mancano ' . count($i['mancanti']) . '</span>' ?></td>
            <td class="text-center small"><?php if ($i['frequenza'] === null): ?>—<?php else: ?><span class="<?= $i['frequenza'] < (int) $corso['presenze_minime'] ? 'text-danger' : '' ?>"><?= $i['frequenza'] ?>%</span><?php endif; ?></td><?php endif; ?>
            <td class="text-end small text-nowrap"><?php if ($i['quota'] === null): ?>—<?php elseif ($i['da_pagare'] > 0): ?><span class="text-danger">da pagare € <?= Contabilita::euro($i['da_pagare']) ?></span><?php else: ?><span class="text-success">pagata</span><?php endif; ?></td>
            <?php if ($segue): ?><td class="small"><?= $i['esito'] !== null ? $e(Scuola::ESITI[$i['esito']]) : '' ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>

      <?php if ($gestisce && !in_array($corso['stato'], ['concluso', 'annullato'], true)): ?>
      <details class="card card-body mt-2">
        <summary class="fw-semibold">Iscrivi</summary>
        <div class="row g-3 mt-1">
          <form method="post" class="col-md-6"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="iscrivi"><input type="hidden" name="tipo" value="socio">
            <label class="form-label small" for="iscr-socio">Un socio</label>
            <div class="input-group"><select class="form-select" id="iscr-socio" name="id_socio" required><option value="">—</option>
              <?php foreach (Scuola::soci() as $s): ?><option value="<?= (int) $s['id_socio'] ?>"><?= $e($s['label_socio']) ?></option><?php endforeach; ?></select>
              <button class="btn btn-primary" type="submit">Iscrivi</button></div></form>
          <form method="post" class="col-md-6"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="iscrivi"><input type="hidden" name="tipo" value="allievo">
            <label class="form-label small" for="iscr-allievo">Un allievo già registrato</label>
            <div class="input-group"><select class="form-select" id="iscr-allievo" name="id_allievo" required><option value="">—</option>
              <?php foreach (Scuola::allievi() as $a): ?><option value="<?= $e($a['id_allievo']) ?>"><?= $e($a['cognome'] . ' ' . $a['nome']) ?><?= $a['data_nascita'] !== null ? ' (' . substr((string) $a['data_nascita'], 0, 4) . ')' : '' ?></option><?php endforeach; ?></select>
              <button class="btn btn-primary" type="submit">Iscrivi</button></div></form>
          <div class="col-12"><a class="btn btn-outline-primary btn-sm" href="index.php?p=allievo-modulo&amp;corso=<?= $e($id) ?>"><i class="bi bi-person-plus" aria-hidden="true"></i> Nuovo allievo, iscritto a questo corso</a></div>
        </div>
      </details>
      <?php endif; ?>
    </section>
    <?php endif; ?>
  </div>

  <div class="col-lg-4">
    <section class="card mb-4" data-gic="istruttori">
      <div class="card-header">Istruttori</div>
      <ul class="list-group list-group-flush small">
        <li class="list-group-item"><strong><?= $e($corso['direttore'] ?? 'da nominare') ?></strong> <span class="text-body-secondary">direttore</span></li>
        <?php foreach ($istruttori as $s): ?>
        <li class="list-group-item d-flex justify-content-between align-items-center" data-istruttore="<?= (int) $s['id_socio'] ?>">
          <span><?= $e($s['label_socio']) ?> <span class="text-body-secondary"><?= $e(strtolower(Scuola::RUOLI[$s['ruolo']])) ?></span>
            <?php if ($s['qualifiche'] !== null): ?><br><span class="text-body-secondary"><?= $e($s['qualifiche']) ?></span><?php endif; ?></span>
          <?php if ($gestisce): ?><form method="post"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="togli-istruttore"><input type="hidden" name="id_socio" value="<?= (int) $s['id_socio'] ?>">
            <button class="btn btn-sm btn-link text-danger p-0" type="submit" title="Togli"><i class="bi bi-x-lg" aria-hidden="true"></i><span class="visually-hidden">Togli</span></button></form><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php if ($gestisce): ?>
      <form method="post" class="card-body border-top"><?= Auth::campoToken() ?><input type="hidden" name="azione" value="istruttore">
        <div class="input-group input-group-sm">
          <select class="form-select" name="id_socio" aria-label="Socio" required><option value="">Aggiungi…</option>
            <?php foreach (Scuola::soci() as $s): ?><option value="<?= (int) $s['id_socio'] ?>"><?= $e($s['label_socio']) ?></option><?php endforeach; ?></select>
          <select class="form-select" name="ruolo" aria-label="Ruolo"><?php foreach (Scuola::RUOLI as $k => $l): ?><option value="<?= $k ?>"<?= $k === 'istruttore' ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select>
          <button class="btn btn-outline-primary" type="submit">Aggiungi</button></div></form>
      <?php endif; ?>
    </section>
    <?php $dcTipo = 'corso'; $dcId = $id; $dcPuoCaricare = $gestisce; require GIC_ROOT . '/app/view/documenti-collegati.php'; ?>
  </div>
</div>
