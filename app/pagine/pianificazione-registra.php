<?php
declare(strict_types=1);
/**
 * ============================================================================
 *  GIC-PHP — Gestionale per gruppi speleologici
 * ============================================================================
 *  File .........: app/pagine/pianificazione-registra.php
 *  Descrizione ..: «Registra come…»: la voce pianificata diventa
 *                  un'attività, un'uscita del progetto collegato oppure
 *                  un'uscita di un progetto nuovo o esistente. I campi
 *                  partono da quelli della voce e si correggono se è andata
 *                  diversamente. Alla conferma la voce si toglie e si apre la
 *                  scheda creata (lì si segna il materiale rimasto in giro).
 *  Versione .....: 0.28.0
 *  Sviluppatore .: Dario Candela <darcan99@gmail.com>
 *  Licenza ......: GNU AGPL v3.0 — vedi LICENSE
 * ----------------------------------------------------------------------------
 *  CRONOLOGIA
 *  0.9.0  2026-12-16  D.Candela  Prima stesura.
 *  0.28.0 2026-12-23  D.Candela  L'elenco del materiale passa alla scheda creata.
 * ============================================================================
 */
defined('GIC_ROOT') or exit;

$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$p = Pianificazione::scheda($id);
if ($p === null) {
    http_response_code(404);
    echo '<div class="alert alert-warning">Voce non trovata: forse è già stata registrata. <a href="index.php?p=pianificazione" class="alert-link">Torna alla pianificazione</a></div>';
    return;
}
$s = static fn(string $k): string => is_string($_POST[$k] ?? null) ? $_POST[$k] : '';
$d = [
    'data' => $p['data_inizio'] ?? date('Y-m-d'), 'tipo' => (string) $p['tipo'], 'topos' => (string) $p['topos'],
    'descrizione' => (string) $p['descrizione'], 'organizzatore' => (string) $p['organizzatore'],
    // L'altro materiale è testo libero: passa nelle note, o andrebbe perso.
    'note' => trim($p['note'] . ($p['materiale_extra'] !== null ? "\nAltro materiale previsto: " . $p['materiale_extra'] : '')), 'link_allegati' => (string) $p['link_allegati'],
];
$dest = $p['id_progetto'] !== null ? 'uscita' : 'attivita';
$trasf = ['modo' => 'nuovo', 'titolo' => (string) ($p['topos'] ?: $p['tipo']), 'tipo' => (string) $p['tipo'], 'progetto' => ''];
$partecipanti = Viste::partecipantiDa('pianificazione', $id);
$errore = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (array_keys($d) as $k) {
        $d[$k] = $s($k);
    }
    $dest = $s('dest');
    $trasf = ['modo' => $s('modo') === 'esistente' ? 'esistente' : 'nuovo', 'titolo' => $s('titolo'), 'tipo' => $s('tipo_progetto'), 'progetto' => $s('progetto')];
    $partecipanti = Partecipanti::daModulo($_POST);
    try {
        $esito = Pianificazione::registra($id, $dest, $d, $partecipanti, $trasf);
        Auth::messaggio('successo', $esito['messaggio']);
        header('Location: ' . $esito['url']);
        exit;
    } catch (RegolaEccezione $ex) {
        $errore = $ex->getMessage();
    }
}

$e = [Viste::class, 'esc'];
$c = static fn(string $k): string => Viste::esc($d[$k]);
$progetti = Progetti::perScelta();
$compilatore = (string) (Db::valore('SELECT label_socio FROM soci WHERE id_socio = ?', [Campi::compilatore() ?? 0]) ?: '');
$scelte = [
    'attivita'  => ['Attività singola', 'La voce diventa un\'attività.'],
    'uscita'    => ['Uscita nel progetto collegato', 'La voce diventa un\'uscita del progetto «' . (string) $p['label_progetto'] . '»; i partecipanti entrano nel progetto.'],
    'trasforma' => ['Uscita di progetto (scegli o crea il progetto)', 'La voce diventa un\'uscita di un progetto nuovo o esistente, da scegliere qui sotto.'],
];
if ($p['id_progetto'] === null) {
    unset($scelte['uscita']);
}
?>
<nav aria-label="Percorso" class="small mb-2"><a href="index.php?p=pianificazione">Pianificazione</a> ›
  <a href="index.php?p=pianificazione-scheda&amp;id=<?= $e(rawurlencode($id)) ?>"><?= $e($p['topos'] ?: ($p['descrizione'] ?: 'Voce')) ?></a></nav>
<h1 class="h3 mb-3">Registra come…</h1>

<?php if ($errore !== ''): ?>
<div class="alert alert-danger" role="alert" data-gic="errore"><?= $e($errore) ?></div>
<?php endif; ?>

<form method="post" action="index.php?p=pianificazione-registra&amp;id=<?= $e(rawurlencode($id)) ?>" class="card card-body" style="max-width: 48rem">
  <?= Auth::campoToken() ?>
  <fieldset class="mb-3">
    <legend class="form-label fs-6">Registra come</legend>
    <?php foreach ($scelte as $k => [$t, $spiega]): ?>
    <div class="form-check mb-1"><input class="form-check-input" type="radio" name="dest" id="dest-<?= $k ?>" value="<?= $k ?>"<?= $k === $dest ? ' checked' : '' ?>>
      <label class="form-check-label" for="dest-<?= $k ?>"><strong><?= $t ?></strong> <span class="d-block small text-body-secondary"><?= $e($spiega) ?></span></label></div>
    <?php endforeach; ?>
    <div class="ms-4 mt-2 p-3 border rounded bg-body-tertiary" data-gic="trasforma">
      <p class="small mb-2">Solo per «Uscita di progetto (scegli o crea il progetto)»:</p>
      <div class="form-check"><input class="form-check-input" type="radio" name="modo" id="modo-nuovo" value="nuovo"<?= $trasf['modo'] === 'nuovo' ? ' checked' : '' ?>>
        <label class="form-check-label" for="modo-nuovo">In un progetto nuovo</label></div>
      <div class="ms-4 mb-2 row g-2">
        <div class="col-sm-7"><label class="form-label small" for="titolo">Titolo del nuovo progetto</label>
          <input class="form-control form-control-sm" id="titolo" name="titolo" value="<?= $e($trasf['titolo']) ?>"></div>
        <div class="col-sm-5"><label class="form-label small" for="tipo_progetto">Tipo di progetto</label>
          <input class="form-control form-control-sm" id="tipo_progetto" name="tipo_progetto" list="tipi-progetto" value="<?= $e($trasf['tipo']) ?>">
          <datalist id="tipi-progetto"><?php foreach (Progetti::TIPI as $t): ?><option value="<?= $e($t) ?>"><?php endforeach; ?></datalist></div>
      </div>
      <div class="form-check"><input class="form-check-input" type="radio" name="modo" id="modo-esistente" value="esistente"<?= $trasf['modo'] === 'esistente' ? ' checked' : '' ?><?= $progetti === [] ? ' disabled' : '' ?>>
        <label class="form-check-label" for="modo-esistente">In un progetto esistente</label></div>
      <div class="ms-4">
        <label class="visually-hidden" for="progetto">Progetto</label>
        <select class="form-select form-select-sm" id="progetto" name="progetto"><option value="">Scegli il progetto…</option>
          <?php foreach ([0 => 'Aperti', 1 => 'Chiusi'] as $chiuso => $gruppo): ?>
          <optgroup label="<?= $gruppo ?>">
            <?php foreach ($progetti as $pr): if ((int) $pr['chiuso'] !== $chiuso) { continue; } ?>
            <option value="<?= $e($pr['id_progetto']) ?>"<?= $pr['id_progetto'] === $trasf['progetto'] ? ' selected' : '' ?>><?= $e($pr['descrizione_progetto']) ?><?= $pr['anno_progetto'] ? ' (' . (int) $pr['anno_progetto'] . ')' : '' ?></option>
            <?php endforeach; ?>
          </optgroup>
          <?php endforeach; ?>
        </select>
      </div>
    </div>
  </fieldset>

  <p class="small">I dati della pianificazione sono già compilati: correggili se è andata diversamente. Alla conferma la voce pianificata viene sostituita
    da quella registrata e si apre la sua scheda, con l'elenco del materiale pronto per la consegna. Se annulli, non cambia nulla.</p>
  <?php if ($p['data_fine'] !== null && $p['data_fine'] !== $p['data_inizio']): ?>
  <p class="small text-body-secondary">L'uscita pianificata dura più giorni: qui registri un solo giorno (quello di inizio o il principale).</p>
  <?php endif; ?>

  <div class="row g-3">
    <div class="col-sm-4"><label class="form-label" for="data">Data</label><input class="form-control" type="date" id="data" name="data" required value="<?= $c('data') ?>"></div>
    <div class="col-sm-8"><label class="form-label" for="tipo">Tipo</label><input class="form-control" id="tipo" name="tipo" list="tipi-registra" maxlength="100" value="<?= $c('tipo') ?>">
      <datalist id="tipi-registra"><?php foreach (Pianificazione::TIPI as $t): ?><option value="<?= $e($t) ?>"><?php endforeach; ?></datalist></div>
    <div class="col-12"><label class="form-label" for="topos">Luogo</label><input class="form-control" id="topos" name="topos" maxlength="255" value="<?= $c('topos') ?>"></div>
    <div class="col-12"><label class="form-label" for="descrizione">Descrizione</label><textarea class="form-control" id="descrizione" name="descrizione" rows="3"><?= $c('descrizione') ?></textarea></div>
    <div class="col-sm-6"><?= Viste::compilatore($compilatore) ?></div>
    <div class="col-sm-6"><?= Viste::persona('organizzatore', 'Organizzatore', $d['organizzatore']) ?></div>
  </div>
  <div class="mt-3"><?= Viste::partecipanti($partecipanti) ?></div>
  <?= Viste::campiFinali($d) ?>
  <div class="d-flex gap-2">
    <button class="btn btn-primary" type="submit">Registra</button>
    <a class="btn btn-link" href="index.php?p=pianificazione-scheda&amp;id=<?= $e(rawurlencode($id)) ?>">Annulla</a>
  </div>
</form>
