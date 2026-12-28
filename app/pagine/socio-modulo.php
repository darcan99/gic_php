<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/socio-modulo.php
 *  Descrizione ..: Nuovo socio o modifica, solo admin: dati anagrafici,
 *                  stato e dati riservati in un solo modulo, come il
 *                  «Modifica socio» dell'originale.
 *
 *                  Dopo un nuovo socio si propone di creargli l'utenza,
 *                  come faceva l'originale; la si crea dalla pagina Utenze.
 *  Versione .....: 0.40.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.3.0  2026-12-16  D.Candela  Prima stesura.
 *  0.15.0 2026-12-17  D.Candela  Codice socio, nascita, codice fiscale, residenza.
 *  0.28.0 2026-12-23  D.Candela  Tipologia di socio.
 *  0.33.0 2026-12-23  D.Candela  Accesso creato insieme al socio; anno di associazione già compilato.
 *  0.37.0 2026-12-28  D.Candela  Contatto di emergenza.
 *  0.40.0 2026-12-28  D.Candela  Data di ammissione e di cessazione, o solo l'anno.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = isset($_GET['id']) && ctype_digit((string) $_GET['id']) ? (int) $_GET['id'] : null;
$campi = ['codice_socio' => '', 'nome' => '', 'cognome' => '', 'anno_di_associazione' => '', 'attivo' => '1', 'cessato_il' => '', 'id_tipologia' => '', 'forza_cf' => '']
       + array_fill_keys(Soci::CAMPI_RISERVATI, '');
$errore = '';

if ($id !== null) {
    $socio = Soci::scheda($id);
    if ($socio === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Socio non trovato. <a href="index.php?p=soci" class="alert-link">Torna ai soci</a></div>';
        return;
    }
    $ris = Soci::riservati($id) ?? [];
    foreach ($campi as $c => $v) {
        $campi[$c] = (string) ($socio[$c] ?? $ris[$c] ?? '');
    }
    $campi['forza_cf'] = '';
    $campi['anno_di_associazione'] = Soci::quando($socio['data_associazione'], $socio['anno_di_associazione']);
    if (!$socio['attivo']) {
        $ultimo = array_slice(Soci::periodi($id), -1)[0] ?? null;
        $campi['cessato_il'] = Soci::quando($ultimo['data_fine'] ?? null, $ultimo['anno_fine'] ?? null);
    }
} else {
    $campi['codice_socio'] = Soci::prossimoCodice();
    $campi['id_tipologia'] = (string) Associazione::tipologiaDiSerie();
    $campi['anno_di_associazione'] = date('d/m/Y');
    $campi += ['accesso' => '', 'ruolo' => 'utente'];
}
$creato = null;   // socio con accesso appena creati: la password si mostra qui, una volta sola

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($campi) as $c) {
        $campi[$c] = is_string($_POST[$c] ?? null) ? $_POST[$c] : '';
    }
    try {
        $era = $id === null ? null : (bool) $socio['attivo'];
        if ($id === null && $campi['accesso'] === '1') {
            $creato = Utenti::creaConSocio($campi, $campi['ruolo']);
        } else {
            $nuovo = Soci::salva($id, $campi);
        }
        if ($creato !== null) {
            // Niente rinvio: la password temporanea non si scrive da nessuna parte.
        } elseif ($id === null) {
            Auth::messaggio('successo', 'Socio creato. Se deve entrare nel gestionale, creagli l\'utenza dalla pagina Utenze.');
        } else {
            Auth::messaggio('successo', 'Socio salvato.');
            if ($era && empty($campi['attivo']) && Db::valore('SELECT 1 FROM magazzinieri WHERE id_socio = ?', [$id])) {
                Auth::messaggio('avviso', 'Il socio era anche magazziniere: il suo profilo da magazziniere è stato disattivato.');
            }
        }
        if ($creato === null) {
            header('Location: index.php?p=socio&id=' . $nuovo);
            exit;
        }
    } catch (RegolaEccezione $e) {
        $errore = $e->getMessage();
    }
}

$v = static fn(string $c): string => Testo::esc($campi[$c]);
if ($creato !== null): ?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=soci">Soci</a></nav>
<h1 class="h3 mb-3">Socio e accesso creati</h1>
<div class="alert alert-success" style="max-width: 44rem" data-gic="password-temporanea">
  <p class="mb-1"><strong><?= Testo::esc(trim($campi['cognome']) . ', ' . trim($campi['nome'])) ?></strong> entra con <strong><?= Testo::esc(trim($campi['email'])) ?></strong> e questa password temporanea:</p>
  <p class="gic-password-temporanea mb-1"><?= Testo::esc($creato['password']) ?></p>
  <p class="mb-0 small">Comunicala al socio adesso: non verrà più mostrata. Al primo accesso dovrà sceglierne una sua.</p>
</div>
<a class="btn btn-primary" href="index.php?p=socio&amp;id=<?= (int) $creato['id_socio'] ?>">Apri la scheda</a>
<a class="btn btn-link" href="index.php?p=socio-modulo">Un altro socio</a>
<?php return; endif; ?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=soci">Soci</a>
  <?php if ($id !== null): ?> › <a href="index.php?p=socio&amp;id=<?= $id ?>"><?= Testo::esc($socio['label_socio']) ?></a><?php endif; ?></nav>
<h1 class="h3 mb-3"><?= $id === null ? 'Nuovo socio' : 'Modifica socio' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= Testo::esc($errore) ?></div>
<?php endif; ?>

<form method="post" action="index.php?p=socio-modulo<?= $id !== null ? '&amp;id=' . $id : '' ?>" class="card card-body" style="max-width: 44rem">
  <?= Auth::campoToken() ?>
  <div class="row g-3">
    <div class="col-sm-4"><label class="form-label" for="codice_socio">Codice socio</label>
      <input class="form-control" id="codice_socio" name="codice_socio" maxlength="20" value="<?= $v('codice_socio') ?>">
      <?php if ($id === null && $campi['codice_socio'] !== ''): ?><div class="form-text">Proposto il successivo.</div><?php endif; ?></div>
    <div class="col-sm-4"><label class="form-label" for="nome">Nome <span class="text-danger">*</span></label>
      <input class="form-control" id="nome" name="nome" required maxlength="100" value="<?= $v('nome') ?>"></div>
    <div class="col-sm-4"><label class="form-label" for="cognome">Cognome <span class="text-danger">*</span></label>
      <input class="form-control" id="cognome" name="cognome" required maxlength="100" value="<?= $v('cognome') ?>"></div>
    <div class="col-sm-3"><label class="form-label" for="id_tipologia">Tipologia</label>
      <select class="form-select" id="id_tipologia" name="id_tipologia">
        <?php foreach (Associazione::tipologie() as $t): ?><option value="<?= (int) $t['id_tipologia'] ?>"<?= (string) $t['id_tipologia'] === $campi['id_tipologia'] ? ' selected' : '' ?>><?= Testo::esc($t['nome']) ?></option><?php endforeach; ?>
      </select><div class="form-text">Decide la quota annuale.</div></div>
    <div class="col-sm-3"><label class="form-label" for="anno">Associato dal</label>
      <input class="form-control" id="anno" name="anno_di_associazione" maxlength="10" placeholder="12/03/2015"
             value="<?= $v('anno_di_associazione') ?>"><div class="form-text">Se il giorno non si sa, basta l'anno.</div></div>
    <div class="<?= $id === null ? 'col-sm-6' : 'col-sm-3' ?>">
      <span class="form-label d-block">Attivo</span>
      <div class="btn-group" role="group" aria-label="Attivo">
        <input type="radio" class="btn-check" name="attivo" id="attivo-si" value="1"<?= $campi['attivo'] !== '' && $campi['attivo'] !== '0' ? ' checked' : '' ?>>
        <label class="btn btn-outline-success" for="attivo-si">Sì</label>
        <input type="radio" class="btn-check" name="attivo" id="attivo-no" value="0"<?= $campi['attivo'] === '' || $campi['attivo'] === '0' ? ' checked' : '' ?>>
        <label class="btn btn-outline-secondary" for="attivo-no">No</label>
      </div>
      <?php if ($id === null): ?>
      <div class="form-text">Senza data o anno di associazione il socio viene creato non attivo e senza periodo di attività.</div>
      <?php else: ?>
      <div class="form-text">Apre o chiude da sé il periodo di attività.</div>
      <?php endif; ?>
    </div>
    <?php if ($id !== null): ?>
    <div class="col-sm-3"><label class="form-label" for="cessato">Cessato il</label>
      <input class="form-control" id="cessato" name="cessato_il" maxlength="10" placeholder="12/03/2015" value="<?= $v('cessato_il') ?>">
      <div class="form-text">Solo con «Attivo» su No. Vuoto = oggi.</div></div>
    <?php endif; ?>
  </div>
  <hr>
  <p class="small text-body-secondary mb-2"><i class="bi bi-lock" aria-hidden="true"></i> Dati riservati: li vedono solo il socio e gli amministratori, salvo dove è scritto.</p>
  <?php $valori = $campi; $prefisso = 'm'; require GIC_ROOT . '/app/view/campi-riservati.php'; ?>
  <?php if ($id === null): ?>
  <hr>
  <div class="row g-2 align-items-center" data-gic="accesso">
    <div class="col-sm-8"><div class="form-check"><input class="form-check-input" type="checkbox" id="accesso" name="accesso" value="1"<?= $campi['accesso'] === '1' ? ' checked' : '' ?>>
      <label class="form-check-label" for="accesso">Crea anche l'accesso al gestionale</label></div>
      <div class="form-text">Entra con l'email scritta qui sopra; dopo il salvataggio vedi la password temporanea da dargli.</div></div>
    <div class="col-sm-4"><label class="form-label small" for="ruolo">Accesso come</label>
      <select class="form-select form-select-sm" id="ruolo" name="ruolo"><?php foreach (Utenti::RUOLI as $k => $l): ?><option value="<?= $k ?>"<?= $k === $campi['ruolo'] ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></div>
  </div>
  <?php endif; ?>
  <div class="d-flex gap-2 mt-4">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $id === null ? 'index.php?p=soci' : 'index.php?p=socio&amp;id=' . $id ?>">Annulla</a>
  </div>
</form>
