<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/socio.php
 *  Descrizione ..: Scheda del socio: dati, contatti, anni di attività,
 *                  progetti e storico di attività e uscite. Come
 *                  SchedaSocio + PeriodiAttivita dell'originale.
 *
 *                  Chi vede cosa lo decide Soci::riservati() (policy 40/41,
 *                  F-05); chi modifica cosa lo decidono i metodi di Soci.
 *                  La pagina mostra i pulsanti, ma un POST costruito a mano
 *                  trova lo stesso controllo.
 *
 *                  Niente finestre modali: i piccoli moduli si aprono con
 *                  <details>, che funziona senza JavaScript e con la CSP
 *                  che vieta gli script nella pagina.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.6.0  2026-12-16  D.Candela  Progetti, attività e uscite portano alle loro schede.
 *  0.13.0 2026-12-17  D.Candela  Cariche sociali del socio.
 *  0.15.0 2026-12-17  D.Candela  Codice socio, foto, dati anagrafici completi, iscrizioni a SSI, CAI e altri enti.
 *  0.18.0 2026-12-17  D.Candela  Pulsante «Tesserino» per l'admin e per il socio stesso.
 *  0.19.0 2026-12-17  D.Candela  Riquadro «Documenti» collegati al socio (archivio).
 *  0.25.0 2026-12-23  D.Candela  Frecce al socio precedente e successivo; CSV di attività e uscite.
 *  0.28.0 2026-12-23  D.Candela  Tipologia di socio.
 *  0.37.0 2026-12-28  D.Candela  Contatto di emergenza.
 *  0.39.0 2026-12-28  D.Candela  Certificato medico; stampa della scheda.
 *  0.40.0 2026-12-28  D.Candela  Periodi di attività con la data precisa, dove si sa.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : 0;
$qui = 'index.php?p=socio&id=' . $id;
$errore = '';
$proponiNonAttivo = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $azione = is_string($_POST['azione'] ?? null) ? $_POST['azione'] : '';
    $testo = static fn(string $c): string => is_string($_POST[$c] ?? null) ? $_POST[$c] : '';
    $idPeriodo = ctype_digit($testo('id_periodo')) ? (int) $testo('id_periodo') : null;
    try {
        switch ($azione) {
            case 'riservati':
                $dati = ['forza_cf' => $testo('forza_cf')];
                foreach (Soci::CAMPI_RISERVATI as $c) {
                    $dati[$c] = $testo($c);
                }
                Soci::salvaRiservati($id, $dati);
                Auth::messaggio('successo', 'Dati riservati salvati.');
                break;
            case 'foto':
                Soci::caricaFoto($id, is_array($_FILES['foto'] ?? null) ? $_FILES['foto'] : []);
                Auth::messaggio('successo', 'Foto salvata.');
                break;
            case 'togli-foto':
                Soci::togliFoto($id);
                Auth::messaggio('successo', 'Foto tolta.');
                break;
            case 'iscrizione':
                $idIscr = $testo('id_iscrizione');
                Tesseramenti::salvaIscrizione($idIscr !== '' ? $idIscr : null, ['id_socio' => $id, 'id_ente' => $testo('id_ente'), 'anno' => $testo('anno'),
                    'numero_tessera' => $testo('numero_tessera'), 'categoria' => $testo('categoria'), 'data_rinnovo' => $testo('data_rinnovo'), 'note' => $testo('note')]);
                Auth::messaggio('successo', 'Iscrizione salvata.');
                header('Location: ' . $qui . '#iscrizioni');
                exit;
            case 'elimina-iscrizione':
                $iscr = Tesseramenti::iscrizione($testo('id_iscrizione'));
                if ($iscr === null || (int) $iscr['id_socio'] !== $id) {
                    throw new RegolaEccezione('Iscrizione non trovata.');
                }
                Tesseramenti::eliminaIscrizione($iscr['id_iscrizione']);
                Auth::messaggio('successo', 'Iscrizione eliminata.');
                header('Location: ' . $qui . '#iscrizioni');
                exit;
            case 'periodo':
                Soci::salvaPeriodo($id, $idPeriodo, $testo('anno_inizio'), $testo('anno_fine'));
                Auth::messaggio('successo', 'Periodo salvato.');
                break;
            case 'elimina-periodo':
                Soci::eliminaPeriodo($id, (int) $idPeriodo);
                Auth::messaggio('successo', 'Periodo eliminato.');
                break;
            case 'non-attivo':
                Soci::segnaNonAttivo($id);
                Auth::messaggio('successo', 'Socio segnato come non attivo.');
                break;
            case 'elimina':
                Soci::elimina($id);
                Auth::messaggio('successo', 'Socio eliminato.');
                header('Location: index.php?p=soci');
                exit;
            default:
                throw new RegolaEccezione('Azione non riconosciuta.');
        }
        header('Location: ' . $qui);
        exit;
    } catch (RegolaEccezione $e) {
        $errore = $e->getMessage();
        $proponiNonAttivo = $azione === 'elimina' && str_contains($errore, 'non attivo');
    }
}

$socio = Soci::scheda($id);
if ($socio === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Socio non trovato. <a href="index.php?p=soci" class="alert-link">Torna ai soci</a></div>';
    return;
}
$admin = Permessi::isAdmin();
$mio = Soci::eIlMio($id);
$ris = Soci::riservati($id);
$periodi = Soci::periodi($id);
$progetti = Soci::progetti($id);
$cariche = Organi::diSocio($id);
$iscrizioni = Tesseramenti::diSocio($id);
$enti = $admin ? Tesseramenti::enti() : [];
$foto = Soci::puoVedereFoto($id) ? Soci::urlFoto($id) : null;
$tutte = Soci::partecipazioni($id);

$anniStorico = array_values(array_unique(array_filter(array_map(static fn($p) => substr((string) $p['data'], 0, 4), $tutte))));
rsort($anniStorico);
$fAnno = is_string($_GET['anno'] ?? null) && in_array($_GET['anno'], $anniStorico, true) ? $_GET['anno'] : '';
$fOrigine = is_string($_GET['origine'] ?? null) && in_array($_GET['origine'], ['Attività', 'Uscita di progetto'], true) ? $_GET['origine'] : '';
$storico = Soci::storico($tutte, $fAnno, $fOrigine);
$vicini = Soci::vicini($id, (bool) $socio['attivo']);
$nAttivita = count(array_filter($storico, static fn($p) => $p['origine'] === 'Attività'));

$aperto = array_filter($periodi, static fn($p) => $p['anno_fine'] === null) !== [];
$incoerente = (bool) $socio['attivo'] !== $aperto;
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <nav aria-label="Percorso" class="small"><a href="index.php?p=soci">Soci</a></nav>
  <?php if ($vicini !== [null, null]): ?>
  <div class="d-flex gap-2" data-gic="vicini">
    <?php if ($vicini[0] !== null): ?><a class="btn btn-sm btn-outline-secondary" rel="prev" href="index.php?p=socio&amp;id=<?= (int) $vicini[0]['id_socio'] ?>"><i class="bi bi-chevron-left" aria-hidden="true"></i><span class="visually-hidden">Precedente:</span> <?= $e($vicini[0]['label_socio']) ?></a><?php endif; ?>
    <?php if ($vicini[1] !== null): ?><a class="btn btn-sm btn-outline-secondary" rel="next" href="index.php?p=socio&amp;id=<?= (int) $vicini[1]['id_socio'] ?>"><span class="visually-hidden">Successivo:</span> <?= $e($vicini[1]['label_socio']) ?> <i class="bi bi-chevron-right" aria-hidden="true"></i></a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div class="d-flex gap-3 align-items-start">
    <?php if ($foto !== null): ?><img class="gic-foto-socio rounded border" src="<?= $e($foto) ?>" alt="Foto di <?= $e($socio['label_socio']) ?>" width="96"><?php endif; ?>
    <div>
    <h1 class="h3 mb-1"><?= $e($socio['label_socio']) ?></h1>
    <div class="d-flex flex-wrap gap-1">
      <?php if ($socio['codice_socio'] !== null): ?><span class="badge text-bg-primary" data-gic="codice-socio">n. <?= $e($socio['codice_socio']) ?></span><?php endif; ?>
      <?= $socio['attivo'] ? '<span class="badge text-bg-success">attivo</span>' : '<span class="badge text-bg-secondary">non attivo</span>' ?>
      <?php if ($socio['tipologia'] !== null): ?><span class="badge text-bg-light border" data-gic="tipologia"><?= $e(mb_strtolower($socio['tipologia'])) ?></span><?php endif; ?>
      <?php if ($socio['anno_di_associazione'] !== null): ?><span class="badge text-bg-light border">socio dal <?= Soci::quando($socio['data_associazione'], $socio['anno_di_associazione']) ?></span><?php endif; ?>
      <?php if ($admin && $socio['ruolo'] !== null): ?><span class="badge text-bg-light border">utenza: <?= $e(Utenti::RUOLI[$socio['ruolo']] ?? $socio['ruolo']) ?></span><?php endif; ?>
      <?php if ($admin && $socio['magazziniere_attivo'] !== null): ?><span class="badge text-bg-light border">magazziniere<?= $socio['magazziniere_attivo'] ? '' : ' (non attivo)' ?></span><?php endif; ?>
    </div>
    </div>
  </div>
  <?php if (Tesserini::puoStampare($id)): ?>
  <div class="d-flex flex-wrap gap-2">
    <?= Stampa::pulsante('socio-stampa', ['id' => $id], 'Scheda') ?>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=tesserino&amp;socio=<?= $id ?>" target="_blank" data-gic="tesserino"><i class="bi bi-person-vcard" aria-hidden="true"></i> Tesserino</a>
  <?php if ($admin): ?>
    <a class="btn btn-outline-primary btn-sm" href="index.php?p=socio-modulo&amp;id=<?= $id ?>"><i class="bi bi-pencil" aria-hidden="true"></i> Modifica</a>
    <?php if ($socio['ruolo'] === null): ?>
    <a class="btn btn-outline-secondary btn-sm" href="index.php?p=utenze#socio-<?= $id ?>"><i class="bi bi-person-gear" aria-hidden="true"></i> Crea utenza</a>
    <?php endif; ?>
    <?php if (!$mio): ?>
    <details class="text-start">
      <summary class="btn btn-outline-danger btn-sm">Elimina</summary>
      <form method="post" action="<?= $e($qui) ?>" class="card card-body mt-2 position-absolute end-0 me-3 shadow-sm" style="max-width: 22rem; z-index: 5">
        <?= Auth::campoToken() ?>
        <input type="hidden" name="azione" value="elimina">
        <p class="small mb-2">Eliminare <strong><?= $e($socio['label_socio']) ?></strong>? Spariscono anche i suoi periodi e dati riservati. Non si può annullare.</p>
        <button class="btn btn-danger btn-sm" type="submit">Elimina definitivamente</button>
      </form>
    </details>
    <?php endif; ?>
  <?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore">
  <?= $e($errore) ?>
  <?php if ($proponiNonAttivo && $socio['attivo']): ?>
  <form method="post" action="<?= $e($qui) ?>" class="mt-2">
    <?= Auth::campoToken() ?>
    <input type="hidden" name="azione" value="non-attivo">
    <button class="btn btn-sm btn-outline-dark" type="submit">Segna come non attivo</button>
  </form>
  <?php endif; ?>
</div>
<?php endif; ?>

<div class="row g-4">
  <div class="col-lg-5">
    <section class="card mb-4" data-gic="contatti">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span><?= $ris !== null && $ris['livello'] === 'tutto' ? 'Dati personali' : 'Contatti' ?></span>
        <?php if ($ris !== null && $ris['livello'] === 'tutto'): ?>
        <span class="small text-body-secondary"><i class="bi bi-lock" aria-hidden="true"></i> <?= $mio && !$admin ? 'visibili solo a te e agli admin' : 'visibili solo al socio e agli admin' ?></span>
        <?php endif; ?>
      </div>
      <div class="card-body">
      <?php if ($ris === null): ?>
        <p class="text-body-secondary small mb-0">I contatti dei soci li vedono solo gli amministratori.</p>
      <?php else: ?>
        <dl class="row mb-0 small">
          <dt class="col-5">Email</dt><dd class="col-7"><?= $ris['email'] !== null ? '<a href="mailto:' . $e($ris['email']) . '">' . $e($ris['email']) . '</a>' : '—' ?></dd>
          <dt class="col-5">Telefono</dt><dd class="col-7"><?= $e($ris['numero_telefono']) ?: '—' ?></dd>
          <?php if ($ris['livello'] === 'tutto'):
              $nascita = trim(Csv::data($ris['data_di_nascita']) . ($ris['luogo_nascita'] !== null ? ' a ' . $ris['luogo_nascita'] . ($ris['provincia_nascita'] !== null ? ' (' . $ris['provincia_nascita'] . ')' : '') : ''));
              $residenza = Soci::residenza($ris); ?>
          <dt class="col-5">Certificato medico</dt><dd class="col-7" data-gic="certificato"><?php $cm = $ris['certificato_scadenza']; $cmR = !empty(Configurazione::gruppo()['certificato_richiesto']);
              echo $cm === null ? ($cmR ? '<span class="badge text-bg-warning">manca</span>' : '—') : ($cm < date('Y-m-d') ? '<span class="badge text-bg-danger">scaduto il ' . Viste::data($cm) . '</span>' : 'fino al ' . Viste::data($cm)); ?></dd>
          <dt class="col-5">Emergenza</dt><dd class="col-7" data-gic="emergenza"><?= $e(trim($ris['emergenza_nome'] . ' ' . $ris['emergenza_telefono'])) ?: '—' ?></dd>
          <dt class="col-5">Nascita</dt><dd class="col-7"><?= $e($nascita) ?: '—' ?><?= $ris['sesso'] !== null ? ' <span class="text-body-secondary">· ' . $e($ris['sesso']) . '</span>' : '' ?></dd>
          <dt class="col-5">Codice fiscale</dt><dd class="col-7 font-monospace" data-gic="cf"><?= $e($ris['codice_fiscale']) ?: '—' ?>
            <?php if ((int) $ris['cf_forzato'] === 1): ?><span class="badge text-bg-warning" title="Non torna con i dati anagrafici o è provvisorio: accettato da un amministratore">accettato</span><?php endif; ?></dd>
          <dt class="col-5">Residenza</dt><dd class="col-7"><?= $e($residenza) ?: '—' ?></dd>
          <?php endif; ?>
        </dl>
        <?php if ($mio && !$admin): ?>
        <details class="mt-3">
          <summary class="btn btn-sm btn-outline-primary">Modifica i miei dati</summary>
          <form method="post" action="<?= $e($qui) ?>" class="mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="riservati">
            <?php $valori = array_map(static fn($v): string => (string) $v, $ris); $prefisso = 'r'; require GIC_ROOT . '/app/view/campi-riservati.php'; ?>
            <button class="btn btn-sm btn-primary mt-3" type="submit">Salva</button>
          </form>
        </details>
        <?php endif; ?>
        <?php if (Soci::puoVedereFoto($id)): ?>
        <details class="mt-3" data-gic="foto">
          <summary class="btn btn-sm btn-outline-secondary"><i class="bi bi-camera" aria-hidden="true"></i> <?= $foto !== null ? 'Cambia la foto' : 'Aggiungi una foto' ?></summary>
          <form method="post" action="<?= $e($qui) ?>" enctype="multipart/form-data" class="mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="foto">
            <input class="form-control form-control-sm mb-1" type="file" name="foto" accept="image/jpeg,image/png,image/webp" required aria-label="Foto">
            <div class="form-text mb-2">JPEG, PNG o WebP fino a 8 MB. Si riduce a 600×800 e si tolgono i metadati (posizione compresa). La vedono solo il socio e gli amministratori.</div>
            <button class="btn btn-sm btn-primary" type="submit">Carica</button>
          </form>
          <?php if ($foto !== null): ?>
          <form method="post" action="<?= $e($qui) ?>" class="mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="togli-foto">
            <button class="btn btn-sm btn-outline-danger" type="submit">Togli la foto</button>
          </form>
          <?php endif; ?>
        </details>
        <?php endif; ?>
      <?php endif; ?>
      </div>
    </section>

    <?php if ($admin || $mio): ?>
    <?php $dcTipo = 'socio'; $dcId = (string) $id; $dcPuoCaricare = true; require GIC_ROOT . '/app/view/documenti-collegati.php'; ?>
    <?php endif; ?>

    <?php if ($admin || $mio): ?>
    <section class="card mb-4" id="iscrizioni" data-gic="iscrizioni">
      <div class="card-header d-flex justify-content-between align-items-center">
        <span>Iscrizioni a SSI, CAI e altri enti</span>
        <?php if ($admin): ?><a class="small" href="index.php?p=tesseramenti">Tesseramenti</a><?php endif; ?>
      </div>
      <div class="card-body">
      <?php if ($iscrizioni === []): ?>
        <p class="text-body-secondary small mb-2">Nessuna iscrizione registrata.</p>
      <?php else: ?>
        <table class="table table-sm small mb-2">
          <thead><tr><th>Anno</th><th>Ente</th><th>Tessera</th><th>Rinnovo</th><?php if ($admin): ?><th></th><?php endif; ?></tr></thead>
          <tbody>
          <?php foreach ($iscrizioni as $is): ?>
            <tr><td><?= (int) $is['anno'] ?></td><td title="<?= $e($is['ente']) ?>"><?= $e($is['sigla']) ?><?= $is['categoria'] !== null ? ' <span class="text-body-secondary">' . $e($is['categoria']) . '</span>' : '' ?></td>
                <td><?= $e($is['numero_tessera']) ?></td><td><?= $e(Csv::data($is['data_rinnovo'])) ?></td>
                <?php if ($admin): ?>
                <td class="text-end">
                  <details>
                    <summary class="btn btn-sm btn-link py-0" title="Modifica"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></summary>
                    <form method="post" action="<?= $e($qui) ?>" class="row g-1 mt-1 text-start">
                      <?= Auth::campoToken() ?>
                      <input type="hidden" name="azione" value="iscrizione"><input type="hidden" name="id_iscrizione" value="<?= $e($is['id_iscrizione']) ?>">
                      <input type="hidden" name="id_ente" value="<?= (int) $is['id_ente'] ?>">
                      <div class="col-4"><input class="form-control form-control-sm" name="anno" inputmode="numeric" aria-label="Anno" value="<?= (int) $is['anno'] ?>"></div>
                      <div class="col-8"><input class="form-control form-control-sm" type="date" name="data_rinnovo" aria-label="Data di rinnovo" value="<?= $e($is['data_rinnovo']) ?>"></div>
                      <div class="col-6"><input class="form-control form-control-sm" name="numero_tessera" maxlength="50" placeholder="Tessera" aria-label="Numero di tessera" value="<?= $e($is['numero_tessera']) ?>"></div>
                      <div class="col-6"><input class="form-control form-control-sm" name="categoria" maxlength="50" placeholder="Categoria" aria-label="Categoria" value="<?= $e($is['categoria']) ?>"></div>
                      <div class="col-12"><input class="form-control form-control-sm" name="note" maxlength="255" placeholder="Note" aria-label="Note" value="<?= $e($is['note']) ?>"></div>
                      <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Salva</button></div>
                    </form>
                    <form method="post" action="<?= $e($qui) ?>" class="mt-1">
                      <?= Auth::campoToken() ?>
                      <input type="hidden" name="azione" value="elimina-iscrizione"><input type="hidden" name="id_iscrizione" value="<?= $e($is['id_iscrizione']) ?>">
                      <button class="btn btn-sm btn-outline-danger" type="submit">Elimina</button>
                    </form>
                  </details>
                </td>
                <?php endif; ?></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
      <?php if ($admin && array_filter($enti, static fn($x) => (int) $x['attivo'] === 1) !== []): ?>
        <details>
          <summary class="btn btn-sm btn-outline-primary"><i class="bi bi-plus" aria-hidden="true"></i> Registra un'iscrizione</summary>
          <form method="post" action="<?= $e($qui) ?>" class="row g-2 mt-1">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="iscrizione">
            <div class="col-6"><label class="form-label small" for="i-ente">Ente</label>
              <select class="form-select form-select-sm" id="i-ente" name="id_ente">
              <?php foreach ($enti as $en): if ((int) $en['attivo'] !== 1) { continue; } ?><option value="<?= (int) $en['id_ente'] ?>"><?= $e($en['sigla']) ?></option><?php endforeach; ?>
              </select></div>
            <div class="col-6"><label class="form-label small" for="i-anno">Anno</label>
              <input class="form-control form-control-sm" id="i-anno" name="anno" inputmode="numeric" value="<?= (int) date('Y') ?>"></div>
            <div class="col-6"><label class="form-label small" for="i-tessera">Numero di tessera</label>
              <input class="form-control form-control-sm" id="i-tessera" name="numero_tessera" maxlength="50" value="<?= $e($iscrizioni[0]['numero_tessera'] ?? '') ?>"></div>
            <div class="col-6"><label class="form-label small" for="i-cat">Categoria</label>
              <input class="form-control form-control-sm" id="i-cat" name="categoria" maxlength="50" placeholder="ordinario, giovane…" value="<?= $e($iscrizioni[0]['categoria'] ?? '') ?>"></div>
            <div class="col-6"><label class="form-label small" for="i-data">Data di rinnovo</label>
              <input class="form-control form-control-sm" type="date" id="i-data" name="data_rinnovo" value="<?= date('Y-m-d') ?>"></div>
            <div class="col-6"><label class="form-label small" for="i-note">Note</label>
              <input class="form-control form-control-sm" id="i-note" name="note" maxlength="255"></div>
            <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Registra</button></div>
          </form>
        </details>
      <?php endif; ?>
      </div>
    </section>
    <?php endif; ?>

    <section class="card" data-gic="periodi">
      <div class="card-header">Periodi di attività</div>
      <div class="card-body">
      <?php if ($periodi === []): ?>
        <p class="text-body-secondary small">Nessun periodo registrato.</p>
      <?php else: ?>
        <ul class="list-unstyled mb-2">
        <?php foreach ($periodi as $p): $ip = (int) $p['id_periodo']; ?>
          <li class="gic-periodo d-flex flex-wrap align-items-center gap-2 py-1 border-bottom" data-periodo="<?= $ip ?>">
            <span class="fw-semibold"><?= Soci::quando($p['data_inizio'], $p['anno_inizio']) ?> – <?= Soci::quando($p['data_fine'], $p['anno_fine']) ?: 'in corso' ?></span>
            <?php if ($p['provvisorio']): ?><span class="badge text-bg-warning">da verificare</span><?php endif; ?>
            <?php if ($admin): ?>
            <details class="ms-auto">
              <summary class="btn btn-sm btn-link py-0" title="Modifica il periodo"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></summary>
              <form method="post" action="<?= $e($qui) ?>" class="d-flex flex-wrap gap-1 mt-1">
                <?= Auth::campoToken() ?>
                <input type="hidden" name="azione" value="periodo">
                <input type="hidden" name="id_periodo" value="<?= $ip ?>">
                <input class="form-control form-control-sm" style="width: 7rem" name="anno_inizio" maxlength="10" aria-label="Dal" value="<?= Soci::quando($p['data_inizio'], $p['anno_inizio']) ?>">
                <input class="form-control form-control-sm" style="width: 7rem" name="anno_fine" maxlength="10" aria-label="Al" placeholder="in corso" value="<?= Soci::quando($p['data_fine'], $p['anno_fine']) ?>">
                <button class="btn btn-sm btn-primary" type="submit">Salva</button>
              </form>
              <form method="post" action="<?= $e($qui) ?>" class="mt-1">
                <?= Auth::campoToken() ?>
                <input type="hidden" name="azione" value="elimina-periodo">
                <input type="hidden" name="id_periodo" value="<?= $ip ?>">
                <button class="btn btn-sm btn-outline-danger" type="submit">Elimina il periodo</button>
              </form>
            </details>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
        </ul>
      <?php endif; ?>
        <p class="small text-body-secondary mb-2">Data precisa o, se non si sa, solo l'anno. I periodi si aggiornano da soli quando «Attivo» cambia; qui si correggono a mano.</p>
        <?php if ($incoerente): ?>
        <div class="alert alert-warning small py-2" data-gic="incoerente"><?= $socio['attivo']
            ? 'Il socio risulta attivo ma nessun periodo è «in corso».'
            : 'Il socio risulta non attivo ma un periodo è ancora «in corso».' ?></div>
        <?php endif; ?>
        <?php if ($admin): ?>
        <details>
          <summary class="btn btn-sm btn-outline-primary"><i class="bi bi-plus" aria-hidden="true"></i> Aggiungi periodo</summary>
          <form method="post" action="<?= $e($qui) ?>" class="row g-2 mt-1">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="periodo">
            <div class="col-6"><label class="form-label small" for="n-inizio">Dal</label>
              <input class="form-control form-control-sm" id="n-inizio" name="anno_inizio" maxlength="10" required value="<?= date('d/m/Y') ?>"></div>
            <div class="col-6"><label class="form-label small" for="n-fine">Al</label>
              <input class="form-control form-control-sm" id="n-fine" name="anno_fine" maxlength="10" placeholder="vuoto = ancora attivo"></div>
            <?php if ($socio['anno_di_associazione'] !== null): ?>
            <div class="col-12 form-text mt-0">Non prima dell'anno di associazione (<?= (int) $socio['anno_di_associazione'] ?>).</div>
            <?php endif; ?>
            <div class="col-12"><button class="btn btn-sm btn-primary" type="submit">Aggiungi</button></div>
          </form>
        </details>
        <?php endif; ?>
      </div>
    </section>
  </div>

  <div class="col-lg-7">
    <?php if ($cariche !== []): ?>
    <section class="mb-4" data-gic="cariche">
      <h2 class="h5">Cariche sociali</h2>
      <ul class="list-unstyled">
      <?php foreach ($cariche as $c): ?>
        <li><?= $e($c['ruolo']) ?> — <?= $e($c['organo']) ?>, dal <?= Viste::data($c['dal']) ?><?= $c['al'] ? ' al ' . Viste::data($c['al']) : ' <span class="badge text-bg-success">in carica</span>' ?></li>
      <?php endforeach; ?>
      </ul>
    </section>
    <?php endif; ?>

    <section class="mb-4" data-gic="progetti">
      <h2 class="h5">Progetti</h2>
      <?php if ($progetti === []): ?>
      <p class="text-body-secondary small">Nessun progetto.</p>
      <?php else: ?>
      <div class="table-responsive"><table class="table table-sm">
        <thead><tr><th>Progetto</th><th>Tipo</th><th>Anno</th><th>Ruolo</th><th>Stato</th></tr></thead>
        <tbody>
        <?php foreach ($progetti as $p): ?>
          <tr><td><a href="index.php?p=progetto&amp;id=<?= $e(rawurlencode((string) $p['id_progetto'])) ?>"><?= $e($p['descrizione_progetto'] ?: $p['label_progetto']) ?></a></td><td><?= $e($p['tipo_progetto']) ?></td>
              <td><?= $e($p['anno_progetto']) ?></td><td><?= $e($p['ruolo']) ?></td><td><?= $p['chiuso'] ? 'Chiuso' : 'Aperto' ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>

    <section data-gic="storico">
      <div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-2">
        <h2 class="h5 mb-0">Attività e uscite di progetto</h2>
        <?php if ($tutte !== []): ?>
        <form method="get" action="index.php" class="d-flex gap-1">
          <input type="hidden" name="p" value="socio"><input type="hidden" name="id" value="<?= $id ?>">
          <select class="form-select form-select-sm" name="anno" aria-label="Anno">
            <option value="">Tutti gli anni</option>
            <?php foreach ($anniStorico as $a): ?><option<?= $a === $fAnno ? ' selected' : '' ?>><?= $e($a) ?></option><?php endforeach; ?>
          </select>
          <select class="form-select form-select-sm" name="origine" aria-label="Voce">
            <option value="">Tutte le voci</option>
            <option value="Attività"<?= $fOrigine === 'Attività' ? ' selected' : '' ?>>Solo attività</option>
            <option value="Uscita di progetto"<?= $fOrigine === 'Uscita di progetto' ? ' selected' : '' ?>>Solo uscite di progetto</option>
          </select>
          <button class="btn btn-sm btn-secondary" type="submit">Filtra</button>
        </form>
        <?php endif; ?>
      </div>
      <?php if ($storico === []): ?>
      <p class="text-body-secondary small">Nessuna attività né uscita.</p>
      <?php else: ?>
      <div class="d-flex justify-content-between align-items-center mb-1">
        <p class="small text-body-secondary mb-0"><?= $nAttivita ?> attività, <?= count($storico) - $nAttivita ?> uscite di progetto</p>
        <a class="btn btn-sm btn-outline-secondary" data-gic="storico-csv" href="<?= $e('index.php?' . http_build_query(['p' => 'socio-csv', 'id' => $id] + array_filter(['anno' => $fAnno, 'origine' => $fOrigine]))) ?>"><i class="bi bi-filetype-csv" aria-hidden="true"></i> Esporta CSV</a>
      </div>
      <div class="table-responsive"><table class="table table-sm">
        <thead><tr><th>Data</th><th>Voce</th><th>Tipo</th><th>Luogo</th><th>Progetto</th><th>Ruolo</th></tr></thead>
        <tbody>
        <?php foreach ($storico as $p): ?>
          <tr><td class="text-nowrap"><a href="index.php?p=<?= $p['origine'] === 'Attività' ? 'attivita-scheda' : 'uscita' ?>&amp;id=<?= $e(rawurlencode((string) $p['id'])) ?>"><?= $e(Csv::data($p['data'])) ?></a></td><td><?= $e($p['origine']) ?></td><td><?= $e($p['tipo']) ?></td>
              <td><?= $e($p['luogo']) ?></td><td><?= $e($p['progetto']) ?></td><td><?= $e($p['ruolo']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>
  </div>
</div>
