<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-modulo.php
 *  Descrizione ..: Nuova voce di pianificazione o modifica (?id=). Il
 *                  materiale da magazzino si scrive in righe: quelle già
 *                  scelte (con «togli») e tre righe vuote; per aggiungerne
 *                  altre c'è «Salva e aggiungi altro materiale», che salva e
 *                  riapre il modulo. Senza JavaScript.
 *  Versione .....: 0.37.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 *  0.36.0 2026-12-28  D.Candela  Orari, ritrovo, posti, chiusura delle iscrizioni e inviti in calendario.
 *  0.37.0 2026-12-28  D.Candela  Chi aspetta notizie e quando dà l'allarme.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

const GIC_RIGHE_VUOTE = 3;

$id = is_string($_GET['id'] ?? null) && $_GET['id'] !== '' ? $_GET['id'] : null;
$v = array_fill_keys(Pianificazione::CAMPI, '');
$v['stato'] = 'da_pianificare';
$v['tipo_coordinate'] = Pianificazione::TIPI_COORDINATE[0];
$partecipanti = ['soci' => [], 'ospiti' => []];
$righe = [];
$compilatore = (string) (Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [Campi::compilatore() ?? 0]) ?: '');
$errore = '';

if ($id !== null) {
    $p = Pianificazione::scheda($id);
    if ($p === null) {
        http_response_code(404);
        echo '<div class="alert alert-warning">Voce non trovata: forse è stata registrata o eliminata. <a href="index.php?p=pianificazione" class="alert-link">Torna alla pianificazione</a></div>';
        return;
    }
    foreach (Pianificazione::CAMPI as $k) {
        $v[$k] = (string) ($p[$k] ?? '');
    }
    $v['tipo_coordinate'] = $v['tipo_coordinate'] ?: Pianificazione::TIPI_COORDINATE[0];
    $v['ora_inizio'] = substr($v['ora_inizio'], 0, 5);
    $v['ora_fine'] = substr($v['ora_fine'], 0, 5);
    $partecipanti = Viste::partecipantiDa('pianificazione', $id);
    $righe = array_map(static fn(array $r): array => ['codice_articolo' => $r['codice_articolo'], 'quantita' => (string) $r['necessario']], Pianificazione::materiale($id));
    $compilatore = (string) ($p['label_socio'] ?? '');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (Pianificazione::CAMPI as $k) {
        $v[$k] = is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
    }
    $partecipanti = Partecipanti::daModulo($_POST);
    $righe = [];
    foreach ((array) ($_POST['righe'] ?? []) as $r) {
        if (is_array($r) && empty($r['togli']) && is_string($r['codice_articolo'] ?? null) && $r['codice_articolo'] !== '') {
            $righe[] = ['codice_articolo' => $r['codice_articolo'], 'quantita' => is_string($r['quantita'] ?? null) ? $r['quantita'] : ''];
        }
    }
    try {
        $prima = $id !== null ? Adesioni::foto($id) : null;
        $nuovo = Pianificazione::salva($id, $v, $partecipanti, $righe);
        $inviti = !empty($_POST['inviti']) ? Adesioni::avvisa($prima, Adesioni::foto($nuovo)) : '';
        Auth::messaggio('successo', trim(($id === null ? 'Voce aggiunta alla pianificazione.' : 'Voce salvata.') . ' ' . $inviti));
        header('Location: index.php?p=' . (($_POST['dopo'] ?? '') === 'altro' ? 'pianificazione-modulo' : 'pianificazione-scheda') . '&id=' . rawurlencode($nuovo)
            . (($_POST['dopo'] ?? '') === 'altro' ? '#materiale' : ''));
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$e = [Viste::class, 'esc'];
$c = static fn(string $k): string => Viste::esc($v[$k]);
$scelti = array_column($righe, 'codice_articolo');
$articoli = Pianificazione::articoliSceglibili($scelti);
$etichette = array_column($articoli, 'label_articolo', 'codice_articolo');
$inLoco = Pianificazione::inLoco($v['id_progetto'] !== '' ? $v['id_progetto'] : null);
$progetti = Pianificazione::progettiSceglibili($v['id_progetto'] !== '' ? $v['id_progetto'] : null);
$azione = 'index.php?p=pianificazione-modulo' . ($id !== null ? '&amp;id=' . $e(rawurlencode($id)) : '');
$annulla = $id !== null ? 'index.php?p=pianificazione-scheda&amp;id=' . $e(rawurlencode($id)) : 'index.php?p=pianificazione';
$opzioniArticoli = '';
foreach ($articoli as $a) {
    if (!in_array($a['codice_articolo'], $scelti, true)) {
        $opzioniArticoli .= '<option value="' . $e($a['codice_articolo']) . '">' . $e(trim((string) $a['label_articolo']) ?: $a['codice_articolo'])
            . ' · ' . $e($a['codice_articolo']) . ' (disp. ' . (int) $a['disponibilita'] . ')</option>';
    }
}
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=pianificazione">Pianificazione</a></nav>
<h1 class="h3 mb-3"><?= $id !== null ? 'Modifica voce' : 'Nuova voce di pianificazione' ?></h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<form method="post" action="<?= $azione ?>" class="card card-body" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <?php // Invio da tastiera = «Salva»: il primo pulsante del modulo è quello che parte. ?>
  <button type="submit" class="visually-hidden" tabindex="-1" aria-hidden="true">Salva</button>
  <div class="row g-3">
    <div class="col-sm-6"><label class="form-label" for="data_inizio">Data di inizio</label>
      <input class="form-control" type="date" id="data_inizio" name="data_inizio" value="<?= $c('data_inizio') ?>">
      <div class="form-text">Vuota = da definire.</div></div>
    <div class="col-sm-6"><label class="form-label" for="data_fine">Data di fine</label>
      <input class="form-control" type="date" id="data_fine" name="data_fine" value="<?= $c('data_fine') ?>">
      <div class="form-text">Solo se dura più giorni.</div></div>
    <div class="col-sm-6"><label class="form-label" for="stato">Stato</label>
      <select class="form-select" id="stato" name="stato">
        <?php foreach (Pianificazione::STATI as $k => $t): ?><option value="<?= $k ?>"<?= $k === $v['stato'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
      </select>
      <div class="form-text">Senza data è «da pianificare»; con una data diventa «programmata».</div></div>
    <div class="col-sm-6"><label class="form-label" for="priorita">Priorità</label>
      <select class="form-select" id="priorita" name="priorita"><option value="">—</option>
        <?php foreach (Pianificazione::PRIORITA as $k => $t): ?><option value="<?= $k ?>"<?= $k === $v['priorita'] ? ' selected' : '' ?>><?= $t ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-12"><label class="form-label" for="tipo">Tipo</label>
      <input class="form-control" id="tipo" name="tipo" list="tipi-pianificazione" maxlength="100" autocomplete="off" placeholder="Scegli o scrivi…" value="<?= $c('tipo') ?>">
      <datalist id="tipi-pianificazione"><?php foreach (Pianificazione::TIPI as $t): ?><option value="<?= $e($t) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-12"><label class="form-label" for="topos">Luogo</label>
      <input class="form-control" id="topos" name="topos" maxlength="255" value="<?= $c('topos') ?>">
      <div class="form-text">Nome della grotta, palestra o zona; dopo un trattino il Comune o la montagna. Serve il luogo o la descrizione.</div></div>
    <div class="col-6 col-sm-3"><label class="form-label" for="ora_inizio">Ora del ritrovo</label>
      <input class="form-control" type="time" id="ora_inizio" name="ora_inizio" value="<?= $c('ora_inizio') ?>"></div>
    <div class="col-6 col-sm-3"><label class="form-label" for="ora_fine">Rientro previsto</label>
      <input class="form-control" type="time" id="ora_fine" name="ora_fine" value="<?= $c('ora_fine') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="ritrovo">Luogo del ritrovo</label>
      <input class="form-control" id="ritrovo" name="ritrovo" maxlength="255" placeholder="Es. parcheggio del casello di Carsoli" value="<?= $c('ritrovo') ?>"></div>
    <div class="form-text mt-1">Con tutti e due gli orari l'appuntamento in calendario ha inizio e fine; altrimenti è di tutto il giorno.</div>
    <div class="col-12"><label class="form-label" for="descrizione">Descrizione</label>
      <textarea class="form-control" id="descrizione" name="descrizione" rows="2"><?= $c('descrizione') ?></textarea></div>
    <div class="col-sm-6"><?= Viste::persona('organizzatore', 'Organizzatore', $v['organizzatore']) ?></div>
    <div class="col-sm-6"><?= Viste::compilatore($compilatore) ?></div>
  </div>

  <div class="mt-3"><?= str_replace('>Partecipanti</legend>', '>Partecipanti previsti</legend>', Viste::partecipanti($partecipanti)) ?></div>
  <p class="form-text mt-0">I soci possono anche iscriversi da soli dalla scheda dell'uscita, quando ha una data.</p>
  <div class="row g-3 mb-3">
    <div class="col-6"><label class="form-label" for="posti_max">Posti</label>
      <input class="form-control" type="number" min="1" step="1" id="posti_max" name="posti_max" value="<?= $c('posti_max') ?>">
      <div class="form-text">Vuoto = senza limite. Contano anche gli ospiti.</div></div>
    <div class="col-6"><label class="form-label" for="iscrizioni_entro">Iscrizioni entro il</label>
      <input class="form-control" type="date" id="iscrizioni_entro" name="iscrizioni_entro" value="<?= $c('iscrizioni_entro') ?>">
      <div class="form-text">Vuota = fino al giorno dell'uscita.</div></div>
  </div>

  <div class="mb-3"><label class="form-label" for="id_progetto">Progetto collegato</label>
    <select class="form-select" id="id_progetto" name="id_progetto"><option value="">— nessuno —</option>
      <?php foreach ($progetti as $p): ?><option value="<?= $e($p['id_progetto']) ?>"<?= $p['id_progetto'] === $v['id_progetto'] ? ' selected' : '' ?>><?= $e($p['descrizione_progetto']) ?><?= $p['chiuso'] ? ' (chiuso)' : '' ?></option><?php endforeach; ?>
    </select>
    <div class="form-text">Facoltativo. Se scelto, il materiale già sul posto si legge dal progetto.</div></div>

  <fieldset id="materiale" class="border rounded p-3 mb-3">
    <legend class="form-label fs-6 float-none w-auto px-1 mb-1">Materiale da magazzino</legend>
    <p class="form-text mt-0">Serve solo come promemoria: il materiale non viene prenotato.</p>
    <table class="table table-sm align-middle mb-2" data-gic="righe-materiale">
      <thead><tr><th>Articolo</th><th style="width: 7rem">Quantità</th><th class="text-center" style="width: 4rem">Togli</th></tr></thead>
      <tbody>
      <?php foreach ($righe as $i => $r): $loco = $inLoco[$r['codice_articolo']] ?? 0; ?>
        <tr>
          <td><input type="hidden" name="righe[<?= $i ?>][codice_articolo]" value="<?= $e($r['codice_articolo']) ?>">
            <?= $e(trim((string) ($etichette[$r['codice_articolo']] ?? '')) ?: $r['codice_articolo']) ?> <span class="small text-body-secondary">· <?= $e($r['codice_articolo']) ?></span>
            <?php if ($v['id_progetto'] !== '' && ctype_digit($r['quantita'])): ?><div class="small text-body-secondary">già sul posto <?= $loco ?> · da portare <?= max((int) $r['quantita'] - $loco, 0) ?></div><?php endif; ?></td>
          <td><input class="form-control form-control-sm" type="number" min="1" step="1" name="righe[<?= $i ?>][quantita]" value="<?= $e($r['quantita']) ?>" aria-label="Quantità"></td>
          <td class="text-center"><input class="form-check-input" type="checkbox" name="righe[<?= $i ?>][togli]" value="1" aria-label="Togli la riga"></td>
        </tr>
      <?php endforeach; ?>
      <?php for ($j = 0; $j < GIC_RIGHE_VUOTE; $j++): $i = count($righe) + $j; ?>
        <tr>
          <td><select class="form-select form-select-sm" name="righe[<?= $i ?>][codice_articolo]" aria-label="Articolo da aggiungere"><option value="">Aggiungi un articolo…</option><?= $opzioniArticoli ?></select></td>
          <td><input class="form-control form-control-sm" type="number" min="1" step="1" name="righe[<?= $i ?>][quantita]" value="1" aria-label="Quantità"></td>
          <td></td>
        </tr>
      <?php endfor; ?>
      </tbody>
    </table>
    <button class="btn btn-outline-secondary btn-sm" type="submit" name="dopo" value="altro"><i class="bi bi-plus-lg" aria-hidden="true"></i> Salva e aggiungi altro materiale</button>
  </fieldset>

  <div class="mb-3"><label class="form-label" for="materiale_extra">Materiale non a magazzino</label>
    <textarea class="form-control" id="materiale_extra" name="materiale_extra" rows="2" placeholder="es. motosega (Francesco), 2 trapani di Luca"><?= $c('materiale_extra') ?></textarea>
    <div class="form-text">Testo libero: non crea articoli e non tocca la giacenza.</div></div>
  <div class="mb-3"><label class="form-label" for="perche_interessante">Perché è interessante</label>
    <textarea class="form-control" id="perche_interessante" name="perche_interessante" rows="2"><?= $c('perche_interessante') ?></textarea></div>
  <div class="mb-3"><label class="form-label" for="note">Note pratiche</label>
    <textarea class="form-control" id="note" name="note" rows="3"><?= $c('note') ?></textarea>
    <div class="form-text">Accesso, difficoltà, cose da decidere…</div></div>

  <div class="row g-3 mb-3">
    <div class="col-sm-6"><label class="form-label" for="numero_catasto">Numero di catasto</label>
      <input class="form-control" id="numero_catasto" name="numero_catasto" maxlength="50" value="<?= $c('numero_catasto') ?>"></div>
    <div class="col-sm-6"><label class="form-label" for="tipo_coordinate">Tipo di coordinate</label>
      <select class="form-select" id="tipo_coordinate" name="tipo_coordinate">
        <?php foreach (Pianificazione::TIPI_COORDINATE as $t): ?><option<?= $t === $v['tipo_coordinate'] ? ' selected' : '' ?>><?= $e($t) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-12"><label class="form-label" for="coordinate">Coordinate</label>
      <input class="form-control" id="coordinate" name="coordinate" maxlength="255" placeholder="es. 45.9123, 9.3456  oppure  530123 5078456" value="<?= $c('coordinate') ?>">
      <div class="form-text">Facoltative. Con gradi decimali o UTM la scheda mostra «Apri in mappa».</div></div>
    <div class="col-sm-6"><?= Viste::persona('segnalata_da', 'Segnalata da', $v['segnalata_da']) ?></div>
    <div class="col-sm-6"><label class="form-label" for="link_allegati">Link ad allegati</label>
      <input class="form-control" id="link_allegati" name="link_allegati" maxlength="2000" placeholder="https://…" value="<?= $c('link_allegati') ?>"></div>
  </div>

  <h2 class="h6">Sicurezza</h2>
  <div class="row g-3 mb-3">
    <div class="col-sm-7"><label class="form-label" for="referente">Chi aspetta vostre notizie</label>
      <input class="form-control" id="referente" name="referente" maxlength="255" placeholder="Nome e telefono di chi resta fuori" value="<?= $c('referente') ?>"></div>
    <div class="col-sm-5"><label class="form-label" for="allarme_ore">Allarme dopo (ore)</label>
      <input class="form-control" type="number" min="1" max="72" step="1" id="allarme_ore" name="allarme_ore" value="<?= $c('allarme_ore') ?>">
      <div class="form-text">Ore di ritardo sul rientro previsto.</div></div>
  </div>
  <?php if (Posta::attiva()): ?>
  <div class="form-check mb-3"><input class="form-check-input" type="checkbox" id="inviti" name="inviti" value="1"<?= $_SERVER['REQUEST_METHOD'] !== 'POST' || !empty($_POST['inviti']) ? ' checked' : '' ?>>
    <label class="form-check-label" for="inviti">Manda ai soci l'appuntamento per il calendario</label>
    <div class="form-text">Va a chi aggiungi e a chi togli. Se cambi giorno, orari, luogo o ritrovo va a tutti, aggiornato.</div></div>
  <?php endif; ?>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit">Salva</button>
    <a class="btn btn-link" href="<?= $annulla ?>">Annulla</a>
  </div>
</form>
