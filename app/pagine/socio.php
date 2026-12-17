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
 *  Versione .....: 0.13.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.6.0  2026-12-16  D.Candela  Progetti, attività e uscite portano alle loro schede.
 *  0.13.0 2026-12-17  D.Candela  Cariche sociali del socio.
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
                Soci::salvaRiservati($id, ['email' => $testo('email'), 'numero_telefono' => $testo('numero_telefono'),
                                           'data_di_nascita' => $testo('data_di_nascita')]);
                Auth::messaggio('successo', 'Dati riservati salvati.');
                break;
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
$tutte = Soci::partecipazioni($id);

$anniStorico = array_values(array_unique(array_filter(array_map(static fn($p) => substr((string) $p['data'], 0, 4), $tutte))));
rsort($anniStorico);
$fAnno = is_string($_GET['anno'] ?? null) && in_array($_GET['anno'], $anniStorico, true) ? $_GET['anno'] : '';
$fOrigine = is_string($_GET['origine'] ?? null) && in_array($_GET['origine'], ['Attività', 'Uscita di progetto'], true) ? $_GET['origine'] : '';
$storico = array_filter($tutte, static fn($p) => ($fAnno === '' || str_starts_with((string) $p['data'], $fAnno))
                                             && ($fOrigine === '' || $p['origine'] === $fOrigine));
$nAttivita = count(array_filter($storico, static fn($p) => $p['origine'] === 'Attività'));

$aperto = array_filter($periodi, static fn($p) => $p['anno_fine'] === null) !== [];
$incoerente = (bool) $socio['attivo'] !== $aperto;
$e = static fn($v): string => Testo::esc($v === null ? null : (string) $v);
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=soci">Soci</a></nav>
<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
  <div>
    <h1 class="h3 mb-1"><?= $e($socio['label_socio']) ?></h1>
    <div class="d-flex flex-wrap gap-1">
      <?= $socio['attivo'] ? '<span class="badge text-bg-success">attivo</span>' : '<span class="badge text-bg-secondary">non attivo</span>' ?>
      <?php if ($socio['anno_di_associazione'] !== null): ?><span class="badge text-bg-light border">socio dal <?= (int) $socio['anno_di_associazione'] ?></span><?php endif; ?>
      <?php if ($admin && $socio['ruolo'] !== null): ?><span class="badge text-bg-light border">utenza: <?= $e(Utenti::RUOLI[$socio['ruolo']] ?? $socio['ruolo']) ?></span><?php endif; ?>
      <?php if ($admin && $socio['magazziniere_attivo'] !== null): ?><span class="badge text-bg-light border">magazziniere<?= $socio['magazziniere_attivo'] ? '' : ' (non attivo)' ?></span><?php endif; ?>
    </div>
  </div>
  <?php if ($admin): ?>
  <div class="d-flex flex-wrap gap-2">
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
        <span>Contatti</span>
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
          <?php if ($ris['livello'] === 'tutto'): ?>
          <dt class="col-5">Data di nascita</dt><dd class="col-7"><?= $e(Csv::data($ris['data_di_nascita'])) ?: '—' ?></dd>
          <?php endif; ?>
        </dl>
        <?php if ($mio && !$admin): ?>
        <details class="mt-3">
          <summary class="btn btn-sm btn-outline-primary">Modifica i miei dati</summary>
          <form method="post" action="<?= $e($qui) ?>" class="mt-2">
            <?= Auth::campoToken() ?>
            <input type="hidden" name="azione" value="riservati">
            <label class="form-label small" for="r-email">Email</label>
            <input class="form-control form-control-sm mb-2" type="email" id="r-email" name="email" value="<?= $e($ris['email']) ?>">
            <label class="form-label small" for="r-tel">Numero di telefono</label>
            <input class="form-control form-control-sm mb-2" type="tel" id="r-tel" name="numero_telefono" maxlength="40" value="<?= $e($ris['numero_telefono']) ?>">
            <label class="form-label small" for="r-nascita">Data di nascita</label>
            <input class="form-control form-control-sm mb-2" type="date" id="r-nascita" name="data_di_nascita" value="<?= $e($ris['data_di_nascita']) ?>">
            <button class="btn btn-sm btn-primary" type="submit">Salva</button>
          </form>
        </details>
        <?php endif; ?>
      <?php endif; ?>
      </div>
    </section>

    <section class="card" data-gic="periodi">
      <div class="card-header">Anni di attività</div>
      <div class="card-body">
      <?php if ($periodi === []): ?>
        <p class="text-body-secondary small">Nessun periodo registrato.</p>
      <?php else: ?>
        <ul class="list-unstyled mb-2">
        <?php foreach ($periodi as $p): $ip = (int) $p['id_periodo']; ?>
          <li class="gic-periodo d-flex flex-wrap align-items-center gap-2 py-1 border-bottom" data-periodo="<?= $ip ?>">
            <span class="fw-semibold"><?= (int) $p['anno_inizio'] ?> – <?= $p['anno_fine'] ?? 'in corso' ?></span>
            <?php if ($p['provvisorio']): ?><span class="badge text-bg-warning">da verificare</span><?php endif; ?>
            <?php if ($admin): ?>
            <details class="ms-auto">
              <summary class="btn btn-sm btn-link py-0" title="Modifica il periodo"><i class="bi bi-pencil" aria-hidden="true"></i><span class="visually-hidden">Modifica</span></summary>
              <form method="post" action="<?= $e($qui) ?>" class="d-flex flex-wrap gap-1 mt-1">
                <?= Auth::campoToken() ?>
                <input type="hidden" name="azione" value="periodo">
                <input type="hidden" name="id_periodo" value="<?= $ip ?>">
                <input class="form-control form-control-sm" style="width: 6rem" name="anno_inizio" inputmode="numeric" aria-label="Primo anno" value="<?= (int) $p['anno_inizio'] ?>">
                <input class="form-control form-control-sm" style="width: 6rem" name="anno_fine" inputmode="numeric" aria-label="Ultimo anno" placeholder="in corso" value="<?= $e($p['anno_fine']) ?>">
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
        <p class="small text-body-secondary mb-2">Gli anni tra un periodo e il successivo sono anni di inattività. I periodi si aggiornano da soli quando «Attivo» cambia; qui si correggono a mano.</p>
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
            <div class="col-6"><label class="form-label small" for="n-inizio">Primo anno</label>
              <input class="form-control form-control-sm" id="n-inizio" name="anno_inizio" inputmode="numeric" required value="<?= date('Y') ?>"></div>
            <div class="col-6"><label class="form-label small" for="n-fine">Ultimo anno</label>
              <input class="form-control form-control-sm" id="n-fine" name="anno_fine" inputmode="numeric" placeholder="vuoto = ancora attivo"></div>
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
      <p class="small text-body-secondary mb-1"><?= $nAttivita ?> attività, <?= count($storico) - $nAttivita ?> uscite di progetto</p>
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
